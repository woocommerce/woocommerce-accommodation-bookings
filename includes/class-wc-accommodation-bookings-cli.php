<?php
/**
 * WP-CLI commands for accommodation settings.
 *
 * @package WooCommerceAccommodationBookings
 */

defined( 'ABSPATH' ) || exit;

/**
 * Audit stay configuration and apply reviewed minimum stays.
 *
 * @version x.x.x
 */
class WC_Accommodation_Bookings_CLI {
	private const PRODUCTS_PER_PAGE = 25;
	private const RATE_LIMIT        = 100;

	/**
	 * Register accommodation commands.
	 *
	 * @since 1.5.0
	 * @return void
	 */
	public static function register() {
		WP_CLI::add_command( // @phpstan-ignore class.notFound (WP-CLI only.)
			'wc accommodation-bookings audit',
			array( self::class, 'audit' ),
			array(
				'shortdesc' => 'Audit accommodation stay limits, resources, rates, and check-in and check-out times.',
				'longdesc'  => 'Prints one JSON object per product. Use --product-id for one product. Without a product ID, use --page to continue through batches of 25. Checks up to 100 rate rows and reports the first earlier row with an overlapping range of the same type and a different nightly cost. Bookings uses the first matching active rate.',
				'synopsis'  => '[--product-id=<id>] [--page=<page>]',
			)
		);
		WP_CLI::add_command( // @phpstan-ignore class.notFound (WP-CLI only.)
			'wc accommodation-bookings minimum-stay',
			array( self::class, 'minimum_stay' ),
			array(
				'shortdesc' => 'Preview or apply minimum stays for up to 25 selected properties.',
				'longdesc'  => 'Set --user and pass a JSON list of product_id, arrival (YYYY-MM-DD), min_nights and optional resource_id and persons. To approve, add the returned version to each input row and repeat with --apply. Each line is a separate JSON outcome. Any failure exits with status 1. Apply as the same user. A stale approval exits 1 without writing that row. Preview again after a save, omitting --apply. Preview ignores old versions.',
				'synopsis'  => '--changes=<json> [--apply]',
			)
		);
	}

	/**
	 * Print an outcome for each selected property, including partial failures.
	 *
	 * @since x.x.x
	 * @param string[]                  $args Positional arguments.
	 * @param array<string,string|bool> $options Named options.
	 * @return void
	 */
	public static function minimum_stay( $args, $options ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- WP-CLI callback signature.
		$json    = trim( (string) $options['changes'] );
		$changes = json_decode( $json, true );
		if ( ! is_array( $changes ) || '[' !== substr( $json, 0, 1 ) ) {
			WP_CLI::error( '--changes must be a JSON list.' ); // @phpstan-ignore class.notFound (WP-CLI only.)
			return;
		}
		$apply = $options['apply'] ?? false;
		if ( true !== $apply && false !== $apply ) {
			WP_CLI::error( '--apply does not take a value.' ); // @phpstan-ignore class.notFound (WP-CLI only.)
			return;
		}
		$rows = self::review_stays( $changes, $apply );
		if ( is_wp_error( $rows ) ) {
			WP_CLI::error( $rows->get_error_message() ); // @phpstan-ignore class.notFound (WP-CLI only.)
			return;
		}
		$failed = false;
		foreach ( $rows as $row ) {
			WP_CLI::line( (string) wp_json_encode( $row ) ); // @phpstan-ignore class.notFound (WP-CLI only.)
			$failed = $failed || isset( $row['error'] );
		}
		if ( $failed ) {
			WP_CLI::halt( 1 ); // @phpstan-ignore class.notFound (WP-CLI only.)
		}
	}

	/**
	 * Check selection before writing, then use each ability's permission, schema and approval checks.
	 *
	 * @internal
	 * @since x.x.x
	 * @param mixed $changes Explicit JSON list of properties.
	 * @param bool  $apply Apply reviewed changes.
	 * @return Generator<int,array<string,mixed>>|WP_Error
	 */
	public static function review_stays( $changes, $apply ) {
		if ( ! get_current_user_id() ) {
			return new WP_Error( 'stay_user', 'Set --user to a property editor.' );
		}
		$invalid = new WP_Error( 'stay_selection', 'Select between 1 and 25 unique property IDs.' );
		if ( ! is_array( $changes ) || ! $changes || count( $changes ) > self::PRODUCTS_PER_PAGE ) {
			return $invalid;
		}
		$ids = array();
		foreach ( $changes as $change ) {
			$id = $change['product_id'] ?? null;
			if ( ! is_int( $id ) || $id < 1 || isset( $ids[ $id ] ) ) {
				return $invalid;
			}
			$ids[ $id ] = true;
		}
		$ability = wp_get_ability( 'woocommerce-accommodation-bookings/' . ( $apply ? 'apply' : 'preview' ) . '-minimum-stay' );
		if ( ! $ability ) {
			return new WP_Error( 'stay_unavailable', 'Minimum stay reviews are unavailable.' );
		}
		return self::outcomes( $changes, $ability, $apply );
	}

	/**
	 * Emit completed rows before running the next property's filters.
	 *
	 * @param array<int,array<string,mixed>> $changes Prechecked selection.
	 * @param WP_Ability                     $ability Preview or apply.
	 * @param bool                           $apply Apply reviewed changes.
	 * @return Generator<int,array<string,mixed>>
	 */
	private static function outcomes( $changes, $ability, $apply ) {
		$interrupted = 'Review interrupted. Check the saved minimum before retrying.';
		foreach ( $changes as $change ) {
			$row = array( 'product_id' => $change['product_id'] );
			if ( ! $apply ) {
				unset( $change['version'] );
			}
			try {
				$result = $ability->execute( $change );
				if ( is_wp_error( $result ) ) {
					// Keep CLI row statuses stable when the ability prefixes its errors.
					$row['status'] = preg_replace( '/^woocommerce_accommodation_stay_/', 'stay_', (string) $result->get_error_code() );
					$row['error']  = $result->get_error_message();
					if ( 'ability_invalid_permissions' === $row['status'] && ! get_post( $change['product_id'] ) ) {
						// Capability checks deny a missing post. Report the ID instead.
						$row['status'] = 'stay_ineligible';
						$row['error']  = 'Choose an available accommodation product.';
					} elseif ( $apply && in_array( $row['status'], array( 'ability_callback_exception', 'ability_invalid_output' ), true ) ) {
						// These can follow a successful save.
						$row['status'] = 'stay_interrupted';
						$row['error']  = $interrupted;
					}
					if ( ! $apply && 'stay_filtered' === $row['status'] ) {
						$room = wc_get_product( $change['product_id'] );
						if ( $room instanceof WC_Product_Accommodation_Booking ) {
							$row['result'] = array(
								'saved'     => (int) $room->get_min_duration( 'edit' ),
								'effective' => (int) $room->get_min_duration(),
								'proposed'  => $change['min_nights'],
								'source'    => 'filter',
								'read_only' => true,
							);
						}
					}
				} elseif ( ! is_array( $result ) || ( $result['product_id'] ?? null ) !== $change['product_id'] || ( $apply ? ! is_bool( $result['changed'] ?? null ) : ! is_string( $result['version'] ?? null ) ) ) {
					// A filter can replace the result. Do not report another room's or an incomplete outcome.
					$row['status'] = $apply ? 'stay_interrupted' : 'ability_invalid_output';
					$row['error']  = $apply ? $interrupted : 'The preview is incomplete. Preview again.';
				} else {
					$row['status'] = $apply ? ( $result['changed'] ? 'applied' : 'unchanged' ) : 'preview';
					$row['result'] = $result;
				}
			} catch ( Throwable $exception ) {
				// An extension may throw even after the property was saved.
				$row['status'] = 'stay_interrupted';
				$row['error']  = $interrupted;
			}
			yield $row;
		}
	}

	/**
	 * Audit one product or one bounded page of accommodation products.
	 *
	 * @since 1.5.0
	 * @param string[]             $args       Positional arguments.
	 * @param array<string,string> $assoc_args Named options.
	 * @return void
	 */
	public static function audit( $args, $assoc_args ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- WP-CLI callback signature.
		$positive = array( 'options' => array( 'min_range' => 1 ) );
		if ( isset( $assoc_args['product-id'] ) ) {
			$id      = filter_var( $assoc_args['product-id'], FILTER_VALIDATE_INT, $positive );
			$product = $id ? wc_get_product( $id ) : null;
			if ( ! $product instanceof WC_Product_Accommodation_Booking ) {
				WP_CLI::error( 'Provide the ID of an existing accommodation product.' ); // @phpstan-ignore class.notFound (WP-CLI only.)
				return;
			}
			$products = array( $product );
		} else {
			$page = filter_var(
				$assoc_args['page'] ?? 1,
				FILTER_VALIDATE_INT,
				array(
					'options' => array(
						'min_range' => 1,
						'max_range' => 1000000,
					),
				)
			);
			if ( false === $page ) {
				WP_CLI::error( 'Provide a page number from 1 to 1000000.' ); // @phpstan-ignore class.notFound (WP-CLI only.)
				return;
			}
			$products = wc_get_products(
				array(
					'type'    => 'accommodation-booking',
					'status'  => array( 'publish', 'private', 'draft', 'pending', 'future' ),
					'limit'   => self::PRODUCTS_PER_PAGE,
					'page'    => $page,
					'orderby' => 'ID',
					'order'   => 'ASC',
				)
			);
			if ( ! is_array( $products ) ) {
				WP_CLI::error( 'The accommodation product query did not return a product list.' ); // @phpstan-ignore class.notFound (WP-CLI only.)
				return;
			}
		}
		foreach ( self::inspect( $products ) as $report ) {
			WP_CLI::line( (string) wp_json_encode( $report ) ); // @phpstan-ignore class.notFound (WP-CLI only.)
		}
	}

	/**
	 * Report effective settings and saved configuration findings.
	 *
	 * @internal
	 * @since 1.5.0
	 * @param array<mixed> $products Products in this audit page.
	 * @return Generator<int, array<string, mixed>>
	 */
	public static function inspect( $products ) {
		$rooms                = array_filter(
			$products,
			static function ( $product ) {
				return $product instanceof WC_Product_Accommodation_Booking;
			}
		);
		$resource_product_ids = array();
		foreach ( $rooms as $room ) {
			if ( $room->has_resources() ) {
				$resource_product_ids[] = $room->get_id();
			}
		}
		$links = self::resource_links( $resource_product_ids );
		foreach ( $rooms as $room ) {
			yield self::inspect_product( $room, null === $links ? null : ( $links[ $room->get_id() ] ?? array() ) );
		}
	}

	/**
	 * Read saved associations, including IDs the Bookings product getter drops if their posts are missing.
	 *
	 * @since 1.5.0
	 * @param list<int> $product_ids Rooms that use resources.
	 * @return array<int, array<int, bool>>|null Whether each saved resource link points to a resource post, or null on query failure.
	 */
	private static function resource_links( $product_ids ) {
		if ( ! $product_ids ) {
			return array();
		}
		global $wpdb;
		$placeholders = implode( ', ', array_fill( 0, count( $product_ids ), '%d' ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- The Bookings getter omits orphan IDs. Query the scoped relationship rows once with generated placeholders.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT link.product_id, link.resource_id, resource.post_type
				FROM {$wpdb->prefix}wc_booking_relationships AS link
				LEFT JOIN {$wpdb->posts} AS resource ON resource.ID = link.resource_id
				WHERE link.product_id IN ($placeholders)
				ORDER BY link.sort_order, link.ID",
				$product_ids
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		if ( $wpdb->last_error ) {
			return null;
		}
		$types = function_exists( 'wc_booking_get_product_resource_post_types' ) ? wc_booking_get_product_resource_post_types() : array( 'bookable_resource' );
		$links = array();
		foreach ( $rows as $row ) {
			$links[ (int) $row['product_id'] ][ (int) $row['resource_id'] ] = in_array( $row['post_type'], $types, true );
		}
		return $links;
	}

	/**
	 * Inspect one room using the batch's resource associations.
	 *
	 * @since 1.5.0
	 * @param WC_Product_Accommodation_Booking $product   Accommodation product.
	 * @param array<int, bool>|null            $resources Saved resource IDs and their validity, or null on query failure.
	 * @return array<string, mixed>
	 */
	private static function inspect_product( $product, $resources ) {
		$effective = $product->get_effective_stay_rules();
		$findings  = array();
		if ( $effective['min_nights'] < 1 || $effective['max_nights'] < $effective['min_nights'] ) {
			$findings[] = array( 'code' => 'invalid_stay_limits' );
		}
		foreach ( array( 'check_in', 'check_out' ) as $time ) {
			if ( ! preg_match( '/^(?:[01][0-9]|2[0-3]):[0-5][0-9](?::[0-5][0-9])?$/D', $effective[ $time ] ) ) {
				$findings[] = array(
					'code'  => 'invalid_time',
					'field' => $time,
				);
			}
		}
		if ( $product->has_resources() ) {
			if ( null === $resources ) {
				$findings[] = array( 'code' => 'resource_scan_failed' );
			} elseif ( ! $resources ) {
				$findings[] = array( 'code' => 'no_resources_configured' );
			}
			foreach ( $resources ?? array() as $id => $exists ) {
				if ( ! $exists ) {
					$findings[] = array(
						'code'        => 'missing_resource',
						'resource_id' => $id,
					);
				}
			}
		}

		return array(
			'product_id' => $product->get_id(),
			'effective'  => $effective,
			'findings'   => array_merge( $findings, self::rate_findings( $product ) ),
		);
	}

	/**
	 * Find overlapping ranges with different nightly rates before extras.
	 *
	 * @since 1.5.0
	 * @param WC_Product_Accommodation_Booking $product Accommodation product.
	 * @return list<array<string, mixed>>
	 */
	private static function rate_findings( $product ) {
		$pricing  = $product->get_pricing( 'edit' );
		$base     = (float) $product->get_block_cost( 'edit' );
		$findings = array();
		$seen     = array();
		$periods  = array(
			'months' => 12,
			'weeks'  => 52,
			'days'   => 7,
		);
		foreach ( array_slice( array_values( $pricing ), 0, self::RATE_LIMIT ) as $index => $rate ) {
			$type = $rate['type'] ?? '';
			$from = $rate['from'] ?? null;
			$to   = $rate['to'] ?? null;
			if ( ! is_string( $type ) || ( empty( $rate['cost'] ) && empty( $rate['base_cost'] ) ) ) {
				continue;
			}
			$range = array();
			if ( 'custom' === $type && is_string( $from ) && is_string( $to ) ) {
				$from = strtotime( $from );
				$to   = strtotime( $to );
				if ( false === $from || false === $to || $from > $to ) {
					continue;
				}
			} elseif ( isset( $periods[ $type ] ) && is_numeric( $from ) && is_numeric( $to ) && min( $from, $to ) >= 1 && max( $from, $to ) <= $periods[ $type ] ) {
				// Use Bookings' effective recurring range, including ranges that cross the boundary.
				$rule      = $rate + array(
					'cost'          => 0,
					'base_cost'     => 0,
					'modifier'      => '+',
					'base_modifier' => '+',
				);
				$processed = WC_Product_Booking_Rule_Manager::process_cost_rules( array( $index => $rule ) );
				$range     = $processed[1][1] ?? array();
			} else {
				continue;
			}
			$cost = WC_Accommodation_Booking_REST_And_Admin::get_rate_nightly_cost( $rate, $base );
			if ( ! is_numeric( $cost ) ) {
				continue;
			}
			$cost = wc_format_decimal( $cost, wc_get_price_decimals() );
			foreach ( $seen[ $type ] ?? array() as $row => $previous ) {
				$overlap = 'custom' === $type ? $from <= $previous['to'] && $to >= $previous['from'] : (bool) array_intersect_key( $range, $previous['range'] );
				if ( $overlap && $cost !== $previous['cost'] ) {
					$findings[] = array(
						'code'      => 'overlapping_rates',
						'rate_rows' => array( $row, $index + 1 ),
					);
					break;
				}
			}
			$seen[ $type ][ $index + 1 ] = array(
				'from'  => $from,
				'to'    => $to,
				'range' => $range,
				'cost'  => $cost,
			);
		}
		if ( count( $pricing ) > self::RATE_LIMIT ) {
			$findings[] = array( 'code' => 'rate_scan_limit_reached' );
		}
		return $findings;
	}
}

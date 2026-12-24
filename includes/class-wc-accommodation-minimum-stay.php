<?php
/**
 * Review a single minimum-night policy against the Bookings checkout path.
 *
 * @package WooCommerce\AccommodationBookings
 */

defined( 'ABSPATH' ) || exit;

/**
 * Shared minimum-stay review for property editors.
 *
 * @version x.x.x
 */
class WC_Accommodation_Minimum_Stay implements \Automattic\WooCommerce\Abilities\AbilityDefinition {
	protected const ACTION       = 'apply';
	private const PORTFOLIO_PAGE = 5;
	private const PORTFOLIO_DAYS = 7;

	/**
	 * Get the ability name.
	 *
	 * @since x.x.x
	 * @return string
	 */
	public static function get_name(): string {
		return 'woocommerce-accommodation-bookings/' . static::ACTION . '-minimum-stay';
	}

	/**
	 * Get the registration arguments. Reading and writing are separate operations.
	 *
	 * @since x.x.x
	 * @return array<string,mixed>
	 */
	public static function get_registration_args(): array {
		$positive = array(
			'type'    => 'integer',
			'minimum' => 1,
		);
		$schema   = array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'required'             => array( 'product_id', 'arrival', 'min_nights' ),
			'properties'           => array(
				'product_id'  => $positive,
				'min_nights'  => $positive,
				'resource_id' => $positive,
				'persons'     => array(
					'type'                 => 'object',
					'description'          => 'Guest counts by person type ID. Use 0 for an untyped group.',
					'additionalProperties' => $positive,
				),
				'arrival'     => array(
					'type'    => 'string',
					'pattern' => '^\d{4}-\d{2}-\d{2}$',
				),
			),
		);
		$output   = array(
			'product_id' => $positive,
			'rules'      => array( 'type' => 'object' ),
		);
		if ( 'preview-portfolio' === static::ACTION ) {
			return self::get_portfolio_args( $schema['properties'] );
		}
		$apply = 'apply' === static::ACTION;
		if ( $apply ) {
			$schema['properties']['version'] = array(
				'type'      => 'string',
				'minLength' => 1,
			);
			$schema['required'][]            = 'version';
		}
		return array(
			'label'               => $apply ? __( 'Apply a minimum stay', 'woocommerce-accommodation-bookings' ) : __( 'Preview a minimum stay', 'woocommerce-accommodation-bookings' ),
			'description'         => $apply ? 'After approval, submit the reviewed room, arrival, minimum nights, resource and preview version.' : 'Compare availability and prices around a proposed minimum stay without reserving the room.',
			'category'            => 'woocommerce',
			'input_schema'        => $schema,
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => $output + ( $apply ? array(
					'min_nights' => $positive,
					'changed'    => array( 'type' => 'boolean' ),
					'boundary'   => array( 'type' => 'object' ),
				) : array(
					'saved'         => array(
						'type'    => 'integer',
						'minimum' => 0,
					),
					'proposed'      => $positive,
					'source'        => array( 'type' => 'string' ),
					'catalog_price' => array( 'type' => 'object' ),
					'stays'         => array(
						'type'  => 'array',
						'items' => array( 'type' => 'object' ),
					),
					'version'       => array( 'type' => 'string' ),
				) ),
			),
			'permission_callback' => static function ( $input ) {
				return isset( $input['product_id'] ) && current_user_can( 'edit_post', (int) $input['product_id'] );
			},
			'execute_callback'    => static function ( $input ) use ( $apply ) {
				return self::review( $input, $apply );
			},
			'meta'                => array(
				'show_in_rest' => true,
				'mcp'          => array(
					'public' => true,
					'type'   => 'tool',
				),
				'annotations'  => array(
					'readonly'    => ! $apply,
					'destructive' => $apply,
					'idempotent'  => ! $apply,
				),
			),
		);
	}

	/**
	 * Get the arguments of a read-only preview of one minimum across listed properties and arrival dates.
	 *
	 * @since x.x.x
	 * @param array<string,mixed> $fields Input fields of the single-property preview.
	 * @return array<string,mixed>
	 */
	private static function get_portfolio_args( $fields ) {
		$stays = array(
			'type'  => 'array',
			'items' => array( 'type' => 'object' ),
		);
		$count = array( 'type' => 'integer' );
		return array(
			'label'               => __( 'Preview a minimum stay across properties', 'woocommerce-accommodation-bookings' ),
			'description'         => 'Preview one proposed minimum stay for each listed property and arrival date, five properties per page, without changing anything. Repeat with the same input and next_cursor for the next page. Totals count every page so far; present them as portfolio totals only when complete is true.',
			'category'            => 'woocommerce',
			'input_schema'        => array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'required'             => array( 'properties', 'from', 'to', 'min_nights' ),
				'properties'           => array(
					'properties' => array(
						'type'     => 'array',
						'minItems' => 1,
						'maxItems' => 100,
						'items'    => array(
							'type'                 => 'object',
							'additionalProperties' => false,
							'required'             => array( 'product_id' ),
							'properties'           => array_intersect_key( $fields, array_flip( array( 'product_id', 'resource_id', 'persons' ) ) ),
						),
					),
					'from'       => array( 'description' => 'First arrival date.' ) + $fields['arrival'],
					'to'         => array( 'description' => 'Last arrival date, at most six days after from.' ) + $fields['arrival'],
					'min_nights' => $fields['min_nights'],
					'cursor'     => array(
						'type'        => 'string',
						'description' => 'next_cursor from the previous page.',
					),
				),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'page'        => $count,
					'pages'       => $count,
					'properties'  => $count,
					'results'     => array(
						'type'  => 'array',
						'items' => array(
							'type'       => 'object',
							'properties' => array(
								'product_id'    => $count,
								'status'        => array(
									'type' => 'string',
									'enum' => array( 'affected', 'unchanged', 'unavailable' ),
								),
								'code'          => array(
									'type'        => 'string',
									'description' => 'Why the single-property preview refused this property.',
								),
								'lost'          => array( 'description' => 'Stays sellable now that the proposed minimum blocks.' ) + $stays,
								'gained'        => array( 'description' => 'Stays the saved minimum blocks that become sellable.' ) + $stays,
								'price_changes' => array( 'description' => 'Stays sellable before and after with a different quote.' ) + $stays,
								'unexplained'   => array( 'description' => 'Other sellability changes the minimum does not explain.' ) + $stays,
							),
						),
					),
					'totals'      => array(
						'type'        => 'object',
						'description' => 'Property counts from the first page through this one.',
					),
					'complete'    => array(
						'type'        => 'boolean',
						'description' => 'True on the last page when every property was previewed.',
					),
					'next_cursor' => array( 'type' => array( 'string', 'null' ) ),
				),
			),
			'permission_callback' => static function () {
				return current_user_can( 'edit_products' ); // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce product capability.
			},
			'execute_callback'    => static function ( $input ) {
				return self::portfolio( $input );
			},
			'meta'                => array(
				'show_in_rest' => true,
				'mcp'          => array(
					'public' => true,
					'type'   => 'tool',
				),
				'annotations'  => array(
					'readonly'    => true,
					'destructive' => false,
					'idempotent'  => true,
				),
			),
		);
	}

	/**
	 * Run the single-property preview for one page of a sorted scope, carrying signed totals between pages.
	 *
	 * @since x.x.x
	 * @param array<string,mixed> $input Properties, arrival range, proposed minimum and optional cursor.
	 * @return array<string,mixed>|WP_Error
	 */
	private static function portfolio( array $input ) {
		$utc  = new DateTimeZone( 'UTC' );
		$from = DateTimeImmutable::createFromFormat( '!Y-m-d', $input['from'], $utc );
		$to   = DateTimeImmutable::createFromFormat( '!Y-m-d', $input['to'], $utc );
		$days = $from && $to && $from->format( 'Y-m-d' ) === $input['from'] && $to->format( 'Y-m-d' ) === $input['to'] ? (int) $from->diff( $to )->format( '%r%a' ) + 1 : 0;
		if ( ! $from || $days < 1 || $days > self::PORTFOLIO_DAYS ) {
			return new WP_Error( 'woocommerce_accommodation_portfolio_invalid', 'Choose valid arrival dates: from on or before to, at most seven dates.', array( 'status' => 400 ) );
		}
		$rows  = array();
		$scope = array();
		foreach ( $input['properties'] as $row ) {
			$id = (int) $row['product_id'];
			if ( isset( $rows[ $id ] ) ) {
				return new WP_Error( 'woocommerce_accommodation_portfolio_invalid', 'List each property once.', array( 'status' => 400 ) );
			}
			$persons = array_map( 'intval', $row['persons'] ?? array() );
			ksort( $persons );
			$rows[ $id ]  = $row + array( 'min_nights' => (int) $input['min_nights'] );
			$scope[ $id ] = array( $id, (int) ( $row['resource_id'] ?? 0 ), $persons );
		}
		ksort( $rows );
		ksort( $scope );
		_prime_post_caches( array_keys( $rows ), false, false );
		foreach ( array_keys( $scope ) as $id ) {
			// Every product save moves the modified time, so an edited property between pages refuses the cursor. Sales and bookings do not.
			$scope[ $id ][] = get_post_status( $id );
			$scope[ $id ][] = get_post_field( 'post_modified_gmt', $id );
		}
		$preview = wp_get_ability( 'woocommerce-accommodation-bookings/preview-minimum-stay' );
		if ( ! $preview ) {
			return new WP_Error( 'woocommerce_accommodation_portfolio_unavailable', 'Minimum stay previews are unavailable.', array( 'status' => 503 ) );
		}
		// Bind cursors to this site, user and scope so a changed scope or edited totals is refused.
		$scope  = (string) wp_json_encode( array( get_current_blog_id(), get_current_user_id(), array_values( $scope ), $input['from'], $input['to'], (int) $input['min_nights'] ) );
		$totals = array(
			'affected'    => 0,
			'unchanged'   => 0,
			'unavailable' => 0,
			'unexplained' => 0,
		);
		$page   = 1;
		$pages  = (int) ceil( count( $rows ) / self::PORTFOLIO_PAGE );
		if ( isset( $input['cursor'] ) ) {
			$state = explode( '.', $input['cursor'] );
			$hash  = (string) array_pop( $state );
			if ( 5 !== count( $state ) || ! hash_equals( wp_hash( $scope . '|' . implode( '.', $state ) ), $hash ) ) {
				return new WP_Error( 'woocommerce_accommodation_portfolio_scope_changed', 'The cursor is for another scope. Start again without a cursor.', array( 'status' => 409 ) );
			}
			$page   = (int) array_shift( $state );
			$totals = array_combine( array_keys( $totals ), array_map( 'intval', $state ) );
		}
		$results = array();
		foreach ( array_slice( $rows, ( $page - 1 ) * self::PORTFOLIO_PAGE, self::PORTFOLIO_PAGE, true ) as $id => $row ) {
			$result = self::portfolio_row( $preview, $id, $row, $from, $days );
			++$totals[ $result['status'] ];
			$totals['unexplained'] += empty( $result['unexplained'] ) ? 0 : 1;
			$results[]              = $result;
		}
		$next = null;
		if ( $page < $pages ) {
			$state = implode( '.', array_merge( array( $page + 1 ), array_values( $totals ) ) );
			$next  = $state . '.' . wp_hash( $scope . '|' . $state );
		}
		return array(
			'page'        => $page,
			'pages'       => $pages,
			'properties'  => count( $rows ),
			'results'     => $results,
			'totals'      => $totals,
			'complete'    => null === $next && 0 === $totals['unavailable'],
			'next_cursor' => $next,
		);
	}

	/**
	 * Classify one property's stays around each arrival using the single-property preview and its access checks.
	 *
	 * @since x.x.x
	 * @param WP_Ability          $preview Single-property preview.
	 * @param int                 $id Property ID.
	 * @param array<string,mixed> $args Preview input without the arrival.
	 * @param DateTimeImmutable   $from First arrival.
	 * @param int                 $days Number of arrivals.
	 * @return array<string,mixed>
	 */
	private static function portfolio_row( $preview, $id, $args, $from, $days ) {
		$row = array(
			'product_id'    => $id,
			'status'        => 'unchanged',
			'lost'          => array(),
			'gained'        => array(),
			'price_changes' => array(),
			'unexplained'   => array(),
		);
		// The quote fields classification reads: sellable, and a numeric price when sellable.
		$side = static fn( $quote ) => is_array( $quote ) && is_bool( $quote['sellable'] ?? null ) && ( ! $quote['sellable'] || is_numeric( $quote['quote'] ?? null ) );
		for ( $day = 0; $day < $days; ++$day ) {
			$args['arrival'] = $from->modify( '+' . $day . ' days' )->format( 'Y-m-d' );
			try {
				$review = $preview->execute( $args );
			} catch ( Throwable $exception ) {
				$review = new WP_Error( 'ability_callback_exception', 'The preview did not complete.' );
			}
			// A filter can replace the preview. Count it only with both catalog prices and every sampled stay, so a partial result cannot read as unchanged.
			if ( ! is_wp_error( $review ) && ( ! is_array( $review ) || ( $review['product_id'] ?? null ) !== $id || ! is_array( $review['catalog_price'] ?? null ) || ! is_numeric( $review['catalog_price']['before'] ?? null ) || ! is_numeric( $review['catalog_price']['after'] ?? null ) || ! is_array( $review['stays'] ?? null ) || array_column( array_filter( $review['stays'], static fn( $stay ) => is_array( $stay ) && $side( $stay['before'] ?? null ) && $side( $stay['after'] ?? null ) ), 'nights' ) !== range( max( 1, $args['min_nights'] - 1 ), $args['min_nights'] + 1 ) ) ) {
				$review = new WP_Error( 'ability_invalid_output', 'The preview result is incomplete.' );
			}
			if ( is_wp_error( $review ) ) {
				return array(
					'product_id' => $id,
					'status'     => 'unavailable',
					'code'       => $review->get_error_code(),
					'message'    => $review->get_error_message(),
				);
			}
			$row['saved']         = $review['saved'];
			$row['source']        = $review['source'];
			$row['catalog_price'] = $review['catalog_price'];
			if ( $review['catalog_price']['before'] !== $review['catalog_price']['after'] ) {
				$row['status'] = 'affected';
			}
			foreach ( $review['stays'] as $stay ) {
				$before = $stay['before'];
				$after  = $stay['after'];
				if ( $before['sellable'] === $after['sellable'] && $before['quote'] === $after['quote'] ) {
					continue;
				}
				$entry = array_intersect_key( $stay, array_flip( array( 'arrival', 'departure', 'nights' ) ) );
				if ( $before['sellable'] && ! $after['sellable'] && $stay['nights'] < $args['min_nights'] ) {
					$row['lost'][] = $entry;
				} elseif ( ! $before['sellable'] && $after['sellable'] && $stay['nights'] >= $args['min_nights'] && $stay['nights'] < $review['saved'] ) {
					$row['gained'][] = $entry;
				} elseif ( $before['sellable'] && $after['sellable'] ) {
					$row['price_changes'][] = $entry + array(
						'before' => $before['quote'],
						'after'  => $after['quote'],
					);
				} else {
					$row['unexplained'][] = $entry + compact( 'before', 'after' );
				}
			}
		}
		if ( $row['lost'] || $row['gained'] || $row['price_changes'] || $row['unexplained'] ) {
			$row['status'] = 'affected';
		}
		return $row;
	}

	/**
	 * Recalculate all examples for the acting editor before changing a stored minimum.
	 *
	 * @since x.x.x
	 * @param array<string,mixed> $input Room, arrival, proposed minimum and optional resource and version.
	 * @param bool                $apply Whether to save an approved version.
	 * @return array<string,mixed>|WP_Error
	 */
	private static function review( array $input, $apply = false ) {
		require_once __DIR__ . '/class-wc-accommodation-booking-quote-ability.php';
		$id          = (int) $input['product_id'];
		$minimum     = (int) $input['min_nights'];
		$resource_id = (int) ( $input['resource_id'] ?? 0 );
		$arrival     = DateTimeImmutable::createFromFormat( '!Y-m-d', $input['arrival'], new DateTimeZone( 'UTC' ) );
		if ( ! current_user_can( 'edit_post', $id ) ) {
			return new WP_Error( 'woocommerce_accommodation_stay_forbidden', 'You cannot edit this property.', array( 'status' => 403 ) );
		}
		$product = wc_get_product( $id );
		if ( ! $product instanceof WC_Product_Accommodation_Booking || 'publish' !== $product->get_status( 'edit' ) || ! $product->is_purchasable() ) {
			return new WP_Error( 'woocommerce_accommodation_stay_ineligible', 'Choose an available accommodation product.', array( 'status' => 400 ) );
		}
		$rules = self::rules( $product );
		if ( ! $arrival || $arrival->format( 'Y-m-d' ) !== $input['arrival'] || $minimum < 1 || $minimum > $rules['max_nights'] || $minimum > (int) $product->get_max_duration( 'edit' ) ) {
			return new WP_Error( 'woocommerce_accommodation_stay_invalid', 'Choose a valid arrival and minimum within the maximum stay.', array( 'status' => 400 ) );
		}
		if ( ( $resource_id && ( ! $product->has_resources() || ! $product->is_resource_assignment_type( 'customer' ) || ! in_array( $resource_id, array_map( 'intval', $product->get_resource_ids() ), true ) || 'publish' !== get_post_status( $resource_id ) ) ) || ( ! $resource_id && $product->has_resources() && $product->is_resource_assignment_type( 'customer' ) ) ) {
			return new WP_Error( 'woocommerce_accommodation_stay_resource', 'Choose an assigned resource for this property.', array( 'status' => 400 ) );
		}
		$persons = array_map( 'intval', $input['persons'] ?? array() );
		if ( $product->has_persons() !== (bool) $persons ) {
			return new WP_Error( 'woocommerce_accommodation_stay_guests', 'Provide the applicable guest counts for this property.', array( 'status' => 400 ) );
		}
		ksort( $persons );
		$proposed = clone $product;
		$proposed->set_min_duration( $minimum );
		$saved = (int) $product->get_min_duration( 'edit' );
		if ( $rules['min_nights'] !== $saved || (int) $proposed->get_min_duration() !== $minimum ) {
			return new WP_Error( 'woocommerce_accommodation_stay_filtered', 'A filter controls this minimum stay.', array( 'status' => 409 ) );
		}
		$defaults = array(
			'check_in'  => $product->get_store_check_time( 'in' ),
			'check_out' => $product->get_store_check_time( 'out' ),
		);

		$compare = static function () use ( $minimum, $arrival, $product, $proposed, $resource_id, $persons ) {
			$stays = array();
			for ( $nights = max( 1, $minimum - 1 ); $nights <= $minimum + 1; ++$nights ) {
				$stays[] = array(
					'arrival'   => $arrival->format( 'Y-m-d' ),
					'departure' => $arrival->modify( '+' . $nights . ' days' )->format( 'Y-m-d' ),
					'nights'    => $nights,
					'before'    => self::quote( $product, $arrival, $nights, $resource_id, $persons ),
					'after'     => self::quote( $proposed, $arrival, $nights, $resource_id, $persons ),
				);
			}
			return $stays;
		};
		// Bookings 3.10 uses the standard checkout cache. Newer versions allow fresh availability reads.
		$fresh  = array( 'WC_Bookings_Cache', 'without_cache_reads' );
		$stays  = method_exists( 'WC_Bookings_Cache', 'without_cache_reads' ) && is_callable( $fresh ) ? $fresh( $compare ) : $compare();
		$review = array(
			'product_id'    => $id,
			'resource_id'   => $resource_id,
			'persons'       => $persons,
			'saved'         => $saved,
			'source'        => metadata_exists( 'post', $id, '_wc_booking_min_duration' ) ? 'product' : 'default',
			'proposed'      => $minimum,
			'rules'         => $rules,
			'currency'      => get_woocommerce_currency(),
			'catalog_price' => array(
				'before' => (float) WC_Bookings_Cost_Calculation::calculated_base_cost( $product ),
				'after'  => (float) WC_Bookings_Cost_Calculation::calculated_base_cost( $proposed ),
			),
			'stays'         => $stays,
		);
		$rates  = static function ( $room ) {
			return array(
				$room->get_pricing( 'edit' ),
				$room->get_resource_ids( 'edit' ),
				$room->get_resource_base_costs( 'edit' ),
				$room->get_resource_block_costs( 'edit' ),
				$room->get_block_cost( 'edit' ),
				$room->get_cost( 'edit' ),
			);
		};
		$policy = wp_json_encode( array( get_current_blog_id(), get_current_user_id(), $defaults, $review, $rates( $product ) ) );
		if ( false === $policy ) {
			return new WP_Error( 'woocommerce_accommodation_stay_invalid_policy', 'The stay policy could not be verified.', array( 'status' => 400 ) );
		}
		$review['version'] = wp_hash( $policy );
		if ( ! $apply ) {
			return $review;
		}
		$conflict = new WP_Error( 'woocommerce_accommodation_stay_conflict', 'The stay or its availability changed. Preview it again.', array( 'status' => 409 ) );
		if ( empty( $input['version'] ) || ! hash_equals( $review['version'], $input['version'] ) ) {
			return $conflict;
		}

		if ( $saved !== $minimum ) {
			// Read other requests' saved edits so the conflict check sees them and the save keeps them.
			clean_post_cache( $id );
			$current = new WC_Product_Accommodation_Booking( $id );
			if ( (int) $current->get_min_duration( 'edit' ) !== $saved || $minimum > (int) $current->get_max_duration( 'edit' ) || $rates( $current ) !== $rates( $product ) ) {
				return $conflict;
			}
			$current->set_min_duration( $minimum );
			$current->save();
			$product = wc_get_product( $id );
			if ( ! $product instanceof WC_Product_Accommodation_Booking || (int) $product->get_min_duration( 'edit' ) !== $minimum ) {
				return new WP_Error( 'woocommerce_accommodation_stay_save_failed', 'The minimum stay could not be saved.', array( 'status' => 500 ) );
			}
		}
		return array(
			'product_id' => $id,
			'min_nights' => $minimum,
			'changed'    => $saved !== $minimum,
			'rules'      => self::rules( $product ),
			'boundary'   => self::quote( $product, $arrival, $minimum, $resource_id, $persons ),
		);
	}

	/**
	 * Read effective stay rules with the check time sources the stay rules REST field reports.
	 *
	 * @param WC_Product_Accommodation_Booking $product Room.
	 * @return array{check_in: string, check_out: string, min_nights: int, max_nights: int, check_in_source: string, check_out_source: string}
	 */
	private static function rules( $product ) {
		$rules = $product->get_effective_stay_rules();
		foreach ( array( 'in', 'out' ) as $type ) {
			$key = 'check_' . $type;
			if ( 'store_time_with_product_filter' === $rules[ $key . '_source' ] ) {
				$rules[ $key . '_source' ] = $rules[ $key ] === $product->get_store_check_time( $type ) ? 'store_default' : 'product_filter';
			}
		}
		return $rules;
	}

	/**
	 * Use Bookings checkout's posted data, capacity check and cost without adding a hold.
	 *
	 * @param WC_Product_Accommodation_Booking $product Room to price.
	 * @param DateTimeImmutable                $arrival Arrival date.
	 * @param int                              $nights Number of nights.
	 * @param int                              $resource_id Requested resource.
	 * @param array<int,int>                   $persons Requested guest counts.
	 * @return array<string,mixed>
	 */
	private static function quote( $product, $arrival, $nights, $resource_id, $persons ) {
		$posted = array(
			'wc_bookings_field_start_date_year'  => $arrival->format( 'Y' ),
			'wc_bookings_field_start_date_month' => $arrival->format( 'm' ),
			'wc_bookings_field_start_date_day'   => $arrival->format( 'd' ),
			'wc_bookings_field_duration'         => $nights,
			'wc_bookings_field_resource'         => $resource_id,
		);
		foreach ( $persons as $person_id => $count ) {
			$posted[ $person_id ? 'wc_bookings_field_persons_' . $person_id : 'wc_bookings_field_persons' ] = $count;
		}
		$data      = wc_bookings_get_posted_data( $posted, $product );
		$departure = $arrival->modify( '+' . $nights . ' days' )->format( 'Y-m-d' );
		$matches   = WC_Accommodation_Booking_Quote_Ability::matches_stay( $data, $arrival->format( 'Y-m-d' ), $departure, $nights, $persons );
		$assigned  = $matches ? (int) ( $data['_resource_id'] ?? 0 ) : 0;
		$allowed   = $matches
			&& ( ! $resource_id || $resource_id === $assigned )
			&& ( ! $product->has_resources() || ( $assigned && 'publish' === get_post_status( $assigned ) ) )
			&& true === $product->is_bookable( $data );
		$cost      = true === $allowed ? WC_Bookings_Cost_Calculation::calculate_booking_cost( $data, $product ) : null;
		return array(
			'sellable'    => is_numeric( $cost ),
			'quote'       => is_numeric( $cost ) ? (float) $cost : null,
			'resource_id' => $assigned,
		);
	}
}

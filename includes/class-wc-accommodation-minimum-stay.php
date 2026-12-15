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
class WC_Accommodation_Minimum_Stay {

	/**
	 * Register separate read and write operations.
	 *
	 * @since x.x.x
	 * @return void
	 */
	public static function register() {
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
					'description'          => __( 'Guest counts by person type. Use 0 for an untyped group.', 'woocommerce-accommodation-bookings' ),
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
		foreach ( array( 'preview', 'apply' ) as $action ) {
			$apply = 'apply' === $action;
			if ( $apply ) {
				$schema['properties']['version'] = array(
					'type'      => 'string',
					'minLength' => 1,
				);
				$schema['required'][]            = 'version';
			}
			wp_register_ability(
				'woocommerce-accommodation-bookings/' . $action . '-minimum-stay',
				array(
					'label'               => $apply ? __( 'Apply a minimum stay', 'woocommerce-accommodation-bookings' ) : __( 'Preview a minimum stay', 'woocommerce-accommodation-bookings' ),
					'description'         => $apply ? __( 'After approval, submit the reviewed room, arrival, minimum nights, resource and preview version.', 'woocommerce-accommodation-bookings' ) : __( 'Compare availability and prices around a proposed minimum stay without reserving the room.', 'woocommerce-accommodation-bookings' ),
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
				)
			);
		}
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
			return new WP_Error( 'woocommerce_accommodation_stay_forbidden', __( 'You cannot edit this property.', 'woocommerce-accommodation-bookings' ), array( 'status' => 403 ) );
		}
		$product = wc_get_product( $id );
		if ( ! $product instanceof WC_Product_Accommodation_Booking || 'publish' !== $product->get_status( 'edit' ) || ! $product->is_purchasable() ) {
			return new WP_Error( 'woocommerce_accommodation_stay_ineligible', __( 'Choose an available accommodation product.', 'woocommerce-accommodation-bookings' ), array( 'status' => 400 ) );
		}
		$rules = $product->get_effective_stay_rules();
		if ( ! $arrival || $arrival->format( 'Y-m-d' ) !== $input['arrival'] || $minimum < 1 || $minimum > $rules['max_nights'] || $minimum > (int) $product->get_max_duration( 'edit' ) ) {
			return new WP_Error( 'woocommerce_accommodation_stay_invalid', __( 'Choose a valid arrival and minimum within the maximum stay.', 'woocommerce-accommodation-bookings' ), array( 'status' => 400 ) );
		}
		if ( ( $resource_id && ( ! $product->has_resources() || ! $product->is_resource_assignment_type( 'customer' ) || ! in_array( $resource_id, array_map( 'intval', $product->get_resource_ids() ), true ) || 'publish' !== get_post_status( $resource_id ) ) ) || ( ! $resource_id && $product->has_resources() && $product->is_resource_assignment_type( 'customer' ) ) ) {
			return new WP_Error( 'woocommerce_accommodation_stay_resource', __( 'Choose an assigned resource for this property.', 'woocommerce-accommodation-bookings' ), array( 'status' => 400 ) );
		}
		$persons = array_map( 'intval', $input['persons'] ?? array() );
		if ( $product->has_persons() && ! $persons && ! $product->has_person_types() ) {
			$persons = array( 0 => max( 1, (int) $product->get_min_persons() ) );
		}
		if ( $product->has_persons() !== (bool) $persons ) {
			return new WP_Error( 'woocommerce_accommodation_stay_guests', __( 'Provide the applicable guest counts for this property.', 'woocommerce-accommodation-bookings' ), array( 'status' => 400 ) );
		}
		ksort( $persons );
		$proposed = clone $product;
		$proposed->set_min_duration( $minimum );
		$saved = (int) $product->get_min_duration( 'edit' );
		if ( $rules['min_nights'] !== $saved || (int) $proposed->get_min_duration() !== $minimum ) {
			return new WP_Error( 'woocommerce_accommodation_stay_filtered', __( 'A filter controls this minimum stay.', 'woocommerce-accommodation-bookings' ), array( 'status' => 409 ) );
		}
		$defaults = array();
		foreach ( array( 'in', 'out' ) as $type ) {
			$key              = 'check_' . $type;
			$defaults[ $key ] = $product->get_store_check_time( $type );
			if ( 'store_time_with_product_filter' === $rules[ $key . '_source' ] ) {
				$rules[ $key . '_source' ] = $rules[ $key ] === $defaults[ $key ] ? 'store_default' : 'product_filter';
			}
		}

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
			return new WP_Error( 'woocommerce_accommodation_stay_invalid_policy', __( 'The stay policy could not be verified.', 'woocommerce-accommodation-bookings' ), array( 'status' => 400 ) );
		}
		if ( ! array_filter( array_column( array_column( $stays, 'before' ), 'sellable' ) ) && ! array_filter( array_column( array_column( $stays, 'after' ), 'sellable' ) ) ) {
			return new WP_Error( 'woocommerce_accommodation_stay_unavailable', __( 'Choose an arrival and guest selection with an available example stay.', 'woocommerce-accommodation-bookings' ), array( 'status' => 409 ) );
		}
		$review['version'] = wp_hash( $policy );
		if ( ! $apply ) {
			return $review;
		}
		$conflict = new WP_Error( 'woocommerce_accommodation_stay_conflict', __( 'The stay or its availability changed. Preview it again.', 'woocommerce-accommodation-bookings' ), array( 'status' => 409 ) );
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
				return new WP_Error( 'woocommerce_accommodation_stay_save_failed', __( 'The minimum stay could not be saved.', 'woocommerce-accommodation-bookings' ), array( 'status' => 500 ) );
			}
		}
		return array(
			'product_id' => $id,
			'min_nights' => $minimum,
			'changed'    => $saved !== $minimum,
			'rules'      => $product->get_effective_stay_rules(),
			'boundary'   => self::quote( $product, $arrival, $minimum, $resource_id, $persons ),
		);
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

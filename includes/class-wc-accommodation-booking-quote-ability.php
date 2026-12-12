<?php
/**
 * Explain the charges behind a storefront accommodation quote.
 *
 * @package WooCommerceAccommodationBookings
 */

defined( 'ABSPATH' ) || exit;

/**
 * Read-only accommodation stay quote.
 *
 * @since x.x.x
 * @version x.x.x
 */
class WC_Accommodation_Booking_Quote_Ability {

	/**
	 * Register a property-scoped quote.
	 *
	 * @since x.x.x
	 * @return void
	 */
	public static function register() {
		$id     = array(
			'type'    => 'integer',
			'minimum' => 1,
		);
		$date   = array(
			'type'    => 'string',
			'pattern' => '^\d{4}-\d{2}-\d{2}$',
		);
		$amount = array( 'type' => 'number' );
		wp_register_ability(
			'woocommerce-accommodation-bookings/explain-stay-quote',
			array(
				'label'               => __( 'Explain a stay quote', 'woocommerce-accommodation-bookings' ),
				'description'         => __( 'Check a stay and explain each night before checkout. Rates include the nightly resource charge. Rule numbers refer to the active Bookings pricing rules. Any unexplained difference is included in the quoted total.', 'woocommerce-accommodation-bookings' ),
				'category'            => 'woocommerce',
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'product_id'  => $id,
						'resource_id' => $id,
						'arrival'     => $date,
						'departure'   => $date,
					),
					'required'             => array( 'product_id', 'arrival', 'departure' ),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'arrival'                => $date,
						'departure'              => $date,
						'nights'                 => $id,
						'currency'               => array( 'type' => 'string' ),
						'base_cost'              => $amount,
						'total'                  => $amount,
						'unexplained_difference' => $amount,
						'charges'                => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => array(
									'date'            => $date,
									'rate'            => $amount,
									'resource_charge' => $amount,
									'rule'            => array( 'type' => array( 'integer', 'null' ) ),
								),
							),
						),
					),
				),
				'permission_callback' => static function ( $input ) {
					$product_id = is_array( $input ) ? ( $input['product_id'] ?? null ) : null;
					return is_numeric( $product_id ) && $product_id > 0 && current_user_can( 'edit_post', (int) $product_id );
				},
				'execute_callback'    => array( __CLASS__, 'execute' ),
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
			)
		);
	}

	/**
	 * Run storefront validation and pricing once for the full stay, including minimum stays.
	 *
	 * @since x.x.x
	 * @param array{product_id:int, arrival:string, departure:string, resource_id?:int} $input Ability input.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function execute( $input ) {
		$product = wc_get_product( $input['product_id'] );
		if ( ! $product instanceof WC_Product_Accommodation_Booking || 'publish' !== $product->get_status( 'edit' ) || ! $product->is_purchasable() ) {
			return new WP_Error( 'woocommerce_accommodation_product_not_found', __( 'Accommodation product not found.', 'woocommerce-accommodation-bookings' ), array( 'status' => 404 ) );
		}

		// Calendar dates encode local nights, irrespective of how many hours the clocks span.
		$arrival   = DateTimeImmutable::createFromFormat( '!Y-m-d', $input['arrival'], new DateTimeZone( 'UTC' ) );
		$departure = DateTimeImmutable::createFromFormat( '!Y-m-d', $input['departure'], new DateTimeZone( 'UTC' ) );
		if ( ! $arrival || ! $departure || $arrival->format( 'Y-m-d' ) !== $input['arrival'] || $departure->format( 'Y-m-d' ) !== $input['departure'] || $departure <= $arrival ) {
			return new WP_Error( 'woocommerce_accommodation_invalid_stay_dates', __( 'Provide valid arrival and departure dates in the store timezone.', 'woocommerce-accommodation-bookings' ), array( 'status' => 400 ) );
		}
		$nights = (int) $arrival->diff( $departure )->days;
		$rules  = $product->get_effective_stay_rules();
		if ( $nights < $rules['min_nights'] || $nights > $rules['max_nights'] ) {
			return new WP_Error( 'woocommerce_accommodation_invalid_length', __( 'The stay is outside the permitted number of nights.', 'woocommerce-accommodation-bookings' ), array( 'status' => 400 ) );
		}

		$resource_id = $input['resource_id'] ?? 0;
		$data        = wc_bookings_get_posted_data(
			array(
				'wc_bookings_field_start_date_year'  => $arrival->format( 'Y' ),
				'wc_bookings_field_start_date_month' => $arrival->format( 'm' ),
				'wc_bookings_field_start_date_day'   => $arrival->format( 'd' ),
				'wc_bookings_field_duration'         => $nights,
				'wc_bookings_field_resource'         => $resource_id,
			),
			$product
		);
		if ( ! self::matches_stay( $data, $input['arrival'], $input['departure'], $nights ) ) {
			return new WP_Error( 'woocommerce_accommodation_invalid_stay', __( 'The requested stay could not be verified.', 'woocommerce-accommodation-bookings' ), array( 'status' => 400 ) );
		}
		// Bookings chooses the room for properties with automatic assignment.
		$assigned = (int) ( $data['_resource_id'] ?? 0 );
		$resource = $assigned && $product->has_resources() ? $product->get_resource( $assigned ) : false;
		if ( ( $resource_id && $resource_id !== $assigned ) || ( $product->has_resources() && ( ! $resource || 'publish' !== get_post_status( $assigned ) ) ) ) {
			return new WP_Error( 'woocommerce_accommodation_invalid_resource', __( 'Choose an available resource assigned to this property.', 'woocommerce-accommodation-bookings' ), array( 'status' => 400 ) );
		}

		$total = WC_Bookings_Cost_Calculation::calculate_booking_cost( $data, $product );
		if ( is_wp_error( $total ) ) {
			return $total;
		}
		if ( ! self::valid_amount( $total ) ) {
			return new WP_Error( 'woocommerce_accommodation_invalid_quote', __( 'The stay price could not be calculated.', 'woocommerce-accommodation-bookings' ), array( 'status' => 503 ) );
		}

		$base      = max( 0.0, (float) $product->get_cost() ) + ( $resource ? $resource->get_base_cost() : 0 );
		$surcharge = $resource ? $resource->get_block_cost() : 0.0;
		$standard  = max( 0.0, (float) $product->get_block_cost() );
		$costs     = $product->get_costs();
		$charges   = array();
		for ( $day = $arrival; $day < $departure; $day = $day->modify( '+1 day' ) ) {
			$date    = wc_bookings_get_formatted_times( $day->format( 'U' ) );
			$rate    = $standard;
			$extra   = $surcharge;
			$applied = null;
			$keys    = array(
				'days'   => $date['day_of_week'],
				'weeks'  => $date['week'],
				'months' => $date['month'],
			);
			// Accommodation applies the first matching Rates row to each night.
			foreach ( $costs as $index => $cost ) {
				list( $type, $range ) = $cost;
				$rule                 = 'custom' === $type ? ( $range[ $date['year'] ][ $date['month'] ][ $date['day'] ] ?? null ) : ( $range[ $keys[ $type ] ?? '' ] ?? null );
				if ( ! isset( $rule['block'][0], $rule['block'][1] ) || ! self::valid_amount( $rule['block'][1] ) ) {
					continue;
				}
				list( $modifier, $value ) = $rule['block'];
				$rate                     = WC_Bookings_Cost_Calculation::apply_cost( $standard, $modifier, $value );
				if ( in_array( $modifier, array( 'times', 'divide' ), true ) && method_exists( 'WC_Bookings_Cost_Calculation', 'apply_cost_with_resource' ) ) {
					$extra = WC_Bookings_Cost_Calculation::apply_cost( $extra, $modifier, $value );
				}
				$applied = $index;
				break;
			}
			$charges[] = array(
				'date'            => $day->format( 'Y-m-d' ),
				'rate'            => $rate + $extra,
				'resource_charge' => $extra,
				'rule'            => $applied,
			);
		}

		return array(
			'arrival'                => $input['arrival'],
			'departure'              => $input['departure'],
			'nights'                 => $nights,
			'currency'               => get_woocommerce_currency(),
			'base_cost'              => $base,
			'charges'                => $charges,
			'total'                  => (float) $total,
			'unexplained_difference' => round( $total - $base - array_sum( array_column( $charges, 'rate' ) ), wc_get_price_decimals() ),
		);
	}

	/**
	 * Check the filtered booking form still describes the requested nights.
	 *
	 * @since x.x.x
	 * @param mixed  $data      Filtered booking form.
	 * @param string $arrival   Local arrival date.
	 * @param string $departure Local departure date.
	 * @param int    $nights    Number of nights.
	 * @return bool
	 */
	private static function matches_stay( $data, $arrival, $departure, $nights ) {
		return is_array( $data ) && isset( $data['_start_date'], $data['_end_date'], $data['_duration'], $data['_qty'] )
			&& is_int( $data['_start_date'] ) && gmdate( 'Y-m-d', $data['_start_date'] ) === $arrival
			&& is_int( $data['_end_date'] ) && gmdate( 'Y-m-d', $data['_end_date'] ) === $departure
			&& $nights === $data['_duration'] && is_numeric( $data['_qty'] ) && is_numeric( $data['_resource_id'] ?? 0 );
	}

	/**
	 * Check a filtered price or rate before doing arithmetic.
	 *
	 * @since x.x.x
	 * @param mixed $amount Filtered value.
	 * @return bool
	 */
	private static function valid_amount( $amount ) {
		return is_numeric( $amount ) && is_finite( (float) $amount );
	}
}

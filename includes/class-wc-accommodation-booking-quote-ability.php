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
 * @since 1.6.0
 * @version x.x.x
 */
class WC_Accommodation_Booking_Quote_Ability implements \Automattic\WooCommerce\Abilities\AbilityDefinition {

	/**
	 * Get the ability name.
	 *
	 * @since x.x.x
	 * @return string
	 */
	public static function get_name(): string {
		return 'woocommerce-accommodation-bookings/explain-stay-quote';
	}

	/**
	 * Get the registration arguments.
	 *
	 * @since x.x.x
	 * @return array<string,mixed>
	 */
	public static function get_registration_args(): array {
		$id     = array(
			'type'    => 'integer',
			'minimum' => 1,
		);
		$date   = array(
			'type'    => 'string',
			'pattern' => '^\d{4}-\d{2}-\d{2}$',
		);
		$amount = array( 'type' => 'number' );
		return array(
			'label'               => __( 'Explain a stay quote', 'woocommerce-accommodation-bookings' ),
			'description'         => 'Check a stay and explain each night before checkout. Rates include guest and resource charges. Rule references are zero-based positions in the saved rate_rules list. Total is the Bookings price before shop tax display, display_total is the storefront amount.',
			'category'            => 'woocommerce',
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'product_id'  => $id,
					'resource_id' => $id,
					'persons'     => array(
						'type'                 => 'object',
						'description'          => 'Guest counts by person type ID. Use 0 for an untyped group.',
						'additionalProperties' => $id,
					),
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
					'display_total'          => $amount,
					'price_floor_adjustment' => $amount,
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
		);
	}

	/**
	 * Former `wp_abilities_api_init` callback.
	 *
	 * @since 1.6.0
	 * @deprecated x.x.x WooCommerce registers the ability from its definition class.
	 * @return void
	 */
	public static function register() {
		wc_deprecated_function( __METHOD__, 'x.x.x' );
	}

	/**
	 * Run storefront validation and pricing once for the full stay, including minimum stays.
	 *
	 * @since 1.6.0
	 * @param array{product_id:int, arrival:string, departure:string, resource_id?:int, persons?:array<int,int>} $input Ability input.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function execute( $input ) {
		$product = wc_get_product( $input['product_id'] );
		if ( ! $product instanceof WC_Product_Accommodation_Booking || 'publish' !== $product->get_status( 'edit' ) || ! $product->is_purchasable() ) {
			return new WP_Error( 'woocommerce_accommodation_product_not_found', 'Accommodation product not found.', array( 'status' => 404 ) );
		}

		// Calendar dates encode local nights, irrespective of how many hours the clocks span.
		$arrival   = DateTimeImmutable::createFromFormat( '!Y-m-d', $input['arrival'], new DateTimeZone( 'UTC' ) );
		$departure = DateTimeImmutable::createFromFormat( '!Y-m-d', $input['departure'], new DateTimeZone( 'UTC' ) );
		if ( ! $arrival || ! $departure || $arrival->format( 'Y-m-d' ) !== $input['arrival'] || $departure->format( 'Y-m-d' ) !== $input['departure'] || $departure <= $arrival ) {
			return new WP_Error( 'woocommerce_accommodation_invalid_stay_dates', 'Provide valid arrival and departure dates in the store timezone.', array( 'status' => 400 ) );
		}
		$nights = (int) $arrival->diff( $departure )->days;
		$rules  = $product->get_effective_stay_rules();
		if ( $nights < $rules['min_nights'] || $nights > $rules['max_nights'] ) {
			return new WP_Error( 'woocommerce_accommodation_invalid_length', 'The stay is outside the permitted number of nights.', array( 'status' => 400 ) );
		}

		$resource_id = (int) ( $input['resource_id'] ?? 0 );
		$posted      = array(
			'wc_bookings_field_start_date_year'  => $arrival->format( 'Y' ),
			'wc_bookings_field_start_date_month' => $arrival->format( 'm' ),
			'wc_bookings_field_start_date_day'   => $arrival->format( 'd' ),
			'wc_bookings_field_duration'         => $nights,
			'wc_bookings_field_resource'         => $resource_id,
		);
		$persons     = array_map( 'intval', $input['persons'] ?? array() );
		foreach ( $persons as $person_id => $count ) {
			$posted[ $person_id ? 'wc_bookings_field_persons_' . $person_id : 'wc_bookings_field_persons' ] = $count;
		}
		$data = wc_bookings_get_posted_data( $posted, $product );
		if ( ! self::matches_stay( $data, $input['arrival'], $input['departure'], $nights, $persons ) ) {
			return new WP_Error( 'woocommerce_accommodation_invalid_stay', 'The requested stay could not be verified.', array( 'status' => 400 ) );
		}
		// Bookings chooses the room for properties with automatic assignment.
		$assigned = (int) ( $data['_resource_id'] ?? 0 );
		$resource = $assigned && $product->has_resources() ? $product->get_resource( $assigned ) : false;
		if ( ( $resource_id && $resource_id !== $assigned ) || ( $product->has_resources() && ( ! $resource || 'publish' !== get_post_status( $assigned ) ) ) ) {
			return new WP_Error( 'woocommerce_accommodation_invalid_resource', 'Choose an available resource assigned to this property.', array( 'status' => 400 ) );
		}

		$total = WC_Bookings_Cost_Calculation::calculate_booking_cost( $data, $product );
		if ( is_wp_error( $total ) ) {
			return $total;
		}
		if ( ! self::valid_amount( $total ) ) {
			return new WP_Error( 'woocommerce_accommodation_invalid_quote', 'The stay price could not be calculated.', array( 'status' => 503 ) );
		}

		$base       = max( 0.0, (float) $product->get_cost() );
		$room_base  = $resource ? (float) $resource->get_base_cost() : 0.0;
		$base_rules = array();
		$surcharge  = $resource ? (float) $resource->get_block_cost() : 0.0;
		$standard   = max( 0.0, (float) $product->get_block_cost() );
		$guest_base = 0.0;
		$guest_rate = 0.0;
		$multiplier = $persons && $product->get_has_person_cost_multiplier() ? array_sum( $persons ) : 1;
		foreach ( $persons && $product->has_person_types() ? $product->get_person_types() : array() as $person ) {
			$count       = $persons[ $person->get_id() ] ?? 0;
			$guest_base += max( 0.0, (float) wc_format_decimal( $person->get_cost() ) ) * $count;
			$guest_rate += max( 0.0, (float) wc_format_decimal( $person->get_block_cost() ) ) * $count;
		}
		if ( ! $product->get_has_person_cost_multiplier() ) {
			$base      += $guest_base;
			$standard  += $guest_rate;
			$guest_base = 0.0;
			$guest_rate = 0.0;
		}

		// Bookings omits inactive rates when building the cost rules.
		$positions = array();
		$position  = 0;
		foreach ( $product->get_pricing( 'edit' ) as $row ) {
			if ( ! is_array( $row ) || ! is_string( $row['type'] ?? null ) || '' === $row['type'] ) {
				continue;
			}
			if ( ! empty( $row['cost'] ) || ! empty( $row['base_cost'] ) ) {
				$positions[] = $position;
			}
			++$position;
		}
		$costs = $product->get_costs();
		if ( count( $positions ) !== count( $costs ) || $product->get_pricing() !== $product->get_pricing( 'edit' ) ) {
			$positions = array();
		}
		$charges = array();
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
				if ( 'blocks' === $type || 'persons' === $type ) {
					$amount = 'blocks' === $type ? $nights : array_sum( $persons );
					$rule   = $amount && $amount >= $range['from'] && $amount <= $range['to'] ? $range['rule'] : null;
				}
				if ( ! isset( $rule['block'], $rule['base'] ) ) {
					continue;
				}
				$rate = self::apply_rate( $standard, $extra, $rule['block'] );
				if ( ! isset( $base_rules[ $index ] ) ) {
					$base                 = self::apply_rate( $base, $room_base, $rule['base'] );
					$base_rules[ $index ] = true;
				}
				$applied = $positions[ $index - 1 ] ?? null;
				break;
			}
			$charges[] = array(
				'date'            => $day->format( 'Y-m-d' ),
				'rate'            => ( $rate + $extra ) * $multiplier + $guest_rate,
				'resource_charge' => $extra * $multiplier,
				'rule'            => $applied,
			);
		}

		// Bookings floors the booking price at zero before adding separate guest charges.
		$base       = ( $base + $room_base ) * $multiplier + $guest_base;
		$subtotal   = $base + array_sum( array_column( $charges, 'rate' ) );
		$adjustment = max( 0.0, $guest_base + $guest_rate * $nights - $subtotal );
		return array(
			'arrival'                => $input['arrival'],
			'departure'              => $input['departure'],
			'nights'                 => $nights,
			'currency'               => get_woocommerce_currency(),
			'base_cost'              => $base,
			'charges'                => $charges,
			'total'                  => (float) $total,
			'display_total'          => (float) wc_get_price_to_display( $product, array( 'price' => $total ) ),
			'price_floor_adjustment' => $adjustment,
			'unexplained_difference' => round( $total - $subtotal - $adjustment, wc_get_price_decimals() ),
		);
	}

	/**
	 * Bookings 3.13+ scales resource charges for multiply and divide rates.
	 *
	 * @since 1.6.0
	 * @param float                   $cost      Current charge.
	 * @param float                   $surcharge Resource portion, updated in place.
	 * @param array{0:string,1:mixed} $rule      Operation and amount from Bookings.
	 * @return float
	 */
	private static function apply_rate( $cost, &$surcharge, $rule ) {
		list( $modifier, $value ) = $rule;
		if ( self::valid_amount( $value ) && in_array( $modifier, array( 'times', 'divide' ), true ) && method_exists( 'WC_Bookings_Cost_Calculation', 'apply_cost_with_resource' ) ) {
			$surcharge = WC_Bookings_Cost_Calculation::apply_cost( $surcharge, $modifier, (float) $value );
		}
		return is_scalar( $value ) ? WC_Bookings_Cost_Calculation::apply_cost( $cost, $modifier, (float) $value ) : $cost;
	}

	/**
	 * Check the filtered booking form still describes the requested nights.
	 *
	 * @internal
	 * @since 1.6.0
	 * @param mixed          $data      Filtered booking form.
	 * @param string         $arrival   Local arrival date.
	 * @param string         $departure Local departure date.
	 * @param int            $nights    Number of nights.
	 * @param array<int,int> $persons Requested guest counts.
	 * @return bool
	 */
	public static function matches_stay( $data, $arrival, $departure, $nights, $persons ) {
		if ( ! is_array( $data ) || ! is_array( $data['_persons'] ?? null ) ) {
			return false;
		}
		ksort( $persons );
		ksort( $data['_persons'] );
		return $persons === $data['_persons'] && isset( $data['_start_date'], $data['_end_date'], $data['_duration'], $data['_qty'] )
			&& is_int( $data['_start_date'] ) && gmdate( 'Y-m-d', $data['_start_date'] ) === $arrival
			&& is_int( $data['_end_date'] ) && gmdate( 'Y-m-d', $data['_end_date'] ) === $departure
			&& $nights === $data['_duration'] && is_numeric( $data['_qty'] ) && is_numeric( $data['_resource_id'] ?? 0 );
	}

	/**
	 * Check a filtered price or rate before doing arithmetic.
	 *
	 * @since 1.6.0
	 * @param mixed $amount Filtered value.
	 * @return bool
	 */
	private static function valid_amount( $amount ) {
		return is_numeric( $amount ) && is_finite( (float) $amount );
	}
}

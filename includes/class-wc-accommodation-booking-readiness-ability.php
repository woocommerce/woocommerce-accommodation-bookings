<?php
/**
 * Read-only accommodation readiness and stay diagnosis.
 *
 * @package WooCommerceAccommodationBookings
 */

defined( 'ABSPATH' ) || exit;

/**
 * Explain whether a room can be sold and why a requested stay is unavailable.
 *
 * @since 1.6.0
 * @version x.x.x
 */
class WC_Accommodation_Booking_Readiness_Ability implements \Automattic\WooCommerce\Abilities\AbilityDefinition {
	/**
	 * Get the ability name.
	 *
	 * @since x.x.x
	 * @return string
	 */
	public static function get_name(): string {
		return 'woocommerce-accommodation-bookings/check-stay-readiness';
	}

	/**
	 * Get the registration arguments.
	 *
	 * @since x.x.x
	 * @return array<string,mixed>
	 */
	public static function get_registration_args(): array {
		$date = array(
			'type'        => 'string',
			'pattern'     => '^\d{4}-\d{2}-\d{2}(?:T\d{2}:\d{2}(?::\d{2})?)?$',
			'description' => 'Store-local date, optionally with a time. A date alone uses the product’s check time.',
		);
		return array(
			'label'               => __( 'Check accommodation stay readiness', 'woocommerce-accommodation-bookings' ),
			'description'         => 'Check whether a room is ready to sell and explain what blocks a requested stay.',
			'category'            => 'woocommerce',
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'product_id'  => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'arrival'     => $date,
					'departure'   => $date,
					'resource_id' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
				),
				'required'             => array( 'product_id' ),
				'additionalProperties' => false,
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'ready'  => array( 'type' => 'boolean' ),
					'issues' => array(
						'type'  => 'array',
						'items' => array( 'type' => 'string' ),
					),
					'rules'  => WC_Accommodation_Bookings_Plugin::STAY_RULE_SCHEMA,
					'stay'   => array(
						'type'       => array( 'object', 'null' ),
						'properties' => array(
							'available'      => array( 'type' => array( 'boolean', 'null' ) ),
							'reason'         => array( 'type' => array( 'string', 'null' ) ),
							'setting'        => array( 'type' => array( 'string', 'null' ) ),
							'rule'           => array( 'type' => array( 'object', 'null' ) ),
							'next_arrival'   => array( 'type' => array( 'string', 'null' ) ),
							'next_departure' => array( 'type' => array( 'string', 'null' ) ),
						),
					),
				),
				'required'   => array( 'ready', 'issues', 'rules', 'stay' ),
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
	 * Check product readiness and, when dates are provided, the requested stay.
	 *
	 * @since 1.6.0
	 * @param array{product_id:int, arrival?:string, departure?:string, resource_id?:int} $input Ability input.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function execute( $input ) {
		$product = wc_get_product( $input['product_id'] );
		if ( ! $product instanceof WC_Product_Accommodation_Booking ) {
			return new WP_Error( 'woocommerce_accommodation_product_not_found', 'Accommodation product not found.', array( 'status' => 404 ) );
		}

		$rules  = array_intersect_key( $product->get_effective_stay_rules(), WC_Accommodation_Bookings_Plugin::STAY_RULE_SCHEMA['properties'] );
		$issues = self::get_readiness_issues( $product, $rules );
		$result = array(
			'ready'  => ! $issues,
			'issues' => $issues,
			'rules'  => $rules,
			'stay'   => null,
		);
		if ( ! isset( $input['arrival'] ) && ! isset( $input['departure'] ) ) {
			return $result;
		}
		if ( ! isset( $input['arrival'], $input['departure'] ) ) {
			return new WP_Error( 'woocommerce_accommodation_invalid_stay_dates', 'Provide both an arrival and a departure.', array( 'status' => 400 ) );
		}

		$stay = self::check_stay( $product, $rules, $input['arrival'], $input['departure'], $input['resource_id'] ?? 0, ! $issues );
		if ( is_wp_error( $stay ) ) {
			return $stay;
		}
		$result['stay'] = $stay;
		return $result;
	}

	/**
	 * Find configuration that prevents the room from being sold.
	 *
	 * @since 1.6.0
	 * @param WC_Product_Accommodation_Booking                                         $product Room to check.
	 * @param array{check_in:string, check_out:string, min_nights:int, max_nights:int} $rules Effective room rules.
	 * @return list<string>
	 */
	private static function get_readiness_issues( $product, $rules ) {
		$issues = array();
		if ( 'publish' !== $product->get_status( 'edit' ) ) {
			$issues[] = 'not_published';
		} elseif ( ! $product->is_purchasable() ) {
			$issues[] = 'not_purchasable';
		}
		if ( $rules['min_nights'] < 1 || $rules['max_nights'] < $rules['min_nights'] ) {
			$issues[] = 'invalid_stay_limits';
		}
		foreach ( array( 'check_in', 'check_out' ) as $setting ) {
			if ( null === self::parse_wall_time( '2000-01-01T' . $rules[ $setting ] ) ) {
				$issues[] = 'invalid_' . $setting;
			}
		}
		if ( $product->has_resources() ) {
			$has_active_resource = false;
			foreach ( (array) $product->get_resource_ids() as $resource_id ) {
				if ( is_numeric( $resource_id ) && 'publish' === get_post_status( (int) $resource_id ) && $product->get_resource( (int) $resource_id ) ) {
					$has_active_resource = true;
					break;
				}
			}
			if ( ! $has_active_resource ) {
				$issues[] = 'no_published_resources';
			}
		} elseif ( $product->get_qty() < 1 ) {
			$issues[] = 'no_capacity';
		}
		return $issues;
	}

	/**
	 * Compare the requested stay with product rules before checking inventory.
	 *
	 * @since 1.6.0
	 * @param WC_Product_Accommodation_Booking                                         $product Room to check.
	 * @param array{check_in:string, check_out:string, min_nights:int, max_nights:int} $rules Effective room rules.
	 * @param string                                                                   $arrival Requested arrival in store wall time.
	 * @param string                                                                   $departure Requested departure in store wall time.
	 * @param int                                                                      $resource_id Selected resource, if any.
	 * @param bool                                                                     $ready Whether the product can be sold.
	 * @return array<string,mixed>|WP_Error
	 */
	private static function check_stay( $product, $rules, $arrival, $departure, $resource_id, $ready ) {
		$result = array(
			'available'      => false,
			'reason'         => null,
			'setting'        => null,
			'rule'           => null,
			'next_arrival'   => null,
			'next_departure' => null,
		);
		if ( ! $ready ) {
			$result['reason'] = 'product_not_ready';
			return $result;
		}

		$expected_start = self::parse_wall_time( substr( $arrival, 0, 10 ) . 'T' . $rules['check_in'] );
		$expected_end   = self::parse_wall_time( substr( $departure, 0, 10 ) . 'T' . $rules['check_out'] );
		$start          = 10 === strlen( $arrival ) ? $expected_start : self::parse_wall_time( $arrival );
		$end            = 10 === strlen( $departure ) ? $expected_end : self::parse_wall_time( $departure );
		if ( null === $start || null === $end || null === $expected_start || null === $expected_end || substr( $departure, 0, 10 ) < substr( $arrival, 0, 10 ) ) {
			return new WP_Error( 'woocommerce_accommodation_invalid_stay_dates', 'Provide valid arrival and departure dates in the store timezone.', array( 'status' => 400 ) );
		}

		$nights = (int) floor( $expected_end / DAY_IN_SECONDS ) - (int) floor( $expected_start / DAY_IN_SECONDS );
		foreach (
			array(
				'check_in'   => $start !== $expected_start,
				'check_out'  => $end !== $expected_end,
				'min_nights' => $nights < $rules['min_nights'],
				'max_nights' => $nights > $rules['max_nights'],
			) as $setting => $blocked
		) {
			if ( $blocked ) {
				$result['reason']  = 'stay_rule';
				$result['setting'] = $setting;
				return $result;
			}
		}

		if ( ! $resource_id && $product->has_resources() && $product->is_resource_assignment_type( 'customer' ) ) {
			$result['available'] = null;
			$result['reason']    = 'resource_required';
			return $result;
		}

		$ability_name = 'woocommerce-bookings/explain-blocked-slot';
		$explain      = function_exists( 'wp_has_ability' ) && function_exists( 'wp_get_ability' ) && wp_has_ability( $ability_name )
			? wp_get_ability( $ability_name )
			: null;
		if ( ! $explain instanceof WP_Ability ) {
			$result['available'] = null;
			$result['reason']    = 'bookings_explanation_unavailable';
			return $result;
		}
		$input = array(
			'product_id' => $product->get_id(),
			'start_time' => gmdate( 'Y-m-d\TH:i:s', $expected_start ),
			'end_time'   => gmdate( 'Y-m-d\TH:i:s', $expected_end ),
		);
		if ( $resource_id ) {
			$input['resource_id'] = $resource_id;
		}
		$availability = $explain->execute( $input );
		if ( is_wp_error( $availability ) ) {
			return $availability;
		}
		if ( ! is_array( $availability ) || ! isset( $availability['available'] ) || ! is_bool( $availability['available'] ) ) {
			return new WP_Error( 'woocommerce_accommodation_invalid_availability', 'The booking availability could not be checked.', array( 'status' => 503 ) );
		}
		$result['available']      = $availability['available'];
		$result['reason']         = $availability['reason'] ?? null;
		$result['rule']           = $availability['rule'] ?? null;
		$result['next_arrival']   = $availability['next_start_time'] ?? null;
		$result['next_departure'] = $availability['next_end_time'] ?? null;
		return $result;
	}

	/**
	 * Parse a store-local date and time into a Bookings wall-clock timestamp.
	 *
	 * @since 1.6.0
	 * @param string $value Store-local date and time.
	 * @return int|null
	 */
	private static function parse_wall_time( $value ) {
		$format = 16 === strlen( $value ) ? 'Y-m-d\TH:i' : 'Y-m-d\TH:i:s';
		$date   = DateTimeImmutable::createFromFormat( '!' . $format, $value, new DateTimeZone( 'UTC' ) );
		return $date && $value === $date->format( $format ) ? $date->getTimestamp() : null;
	}
}

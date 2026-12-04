<?php
/**
 * Accommodation stay settings in the WooCommerce REST API.
 *
 * @package WooCommerceAccommodationBookings
 */

defined( 'ABSPATH' ) || exit;

/**
 * Expose store defaults and effective product policies through existing resources.
 *
 * @internal
 * @version x.x.x
 */
class WC_Accommodation_Booking_Stay_REST {

	private const GROUP  = 'accommodation-bookings';
	private const OPTION = 'woocommerce_accommodation_bookings_times_settings';

	/**
	 * Register the settings group and the read-only product field.
	 *
	 * @return void
	 */
	public static function register() {
		add_filter( 'woocommerce_settings_groups', array( self::class, 'add_group' ) );
		add_filter( 'woocommerce_settings-' . self::GROUP, array( self::class, 'add_settings' ) ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- WooCommerce Settings API uses this hook format.
		add_filter( 'rest_request_before_callbacks', array( self::class, 'validate_settings' ), 10, 3 );
		add_filter( 'woocommerce_rest_api_enable_response_caching', array( self::class, 'cache_product_response' ), 10, 3 );

		$source = array(
			'type'        => 'string',
			'enum'        => array( 'store_default', 'product_filter', 'start_of_day_fallback', 'check_in_fallback' ),
			'description' => __( 'A product filter is reported when it changes the store time.', 'woocommerce-accommodation-bookings' ),
		);
		register_rest_field(
			'product',
			'accommodation_stay_rules',
			array(
				'get_callback' => array( self::class, 'get_product_rules' ),
				'schema'       => array(
					'description' => __( 'Effective times, stay lengths, and rates when reading a single accommodation product you can edit.', 'woocommerce-accommodation-bookings' ),
					'type'        => array( 'object', 'null' ),
					'context'     => array( 'view', 'edit' ),
					'readonly'    => true,
					'properties'  => array(
						'check_in'         => array( 'type' => 'string' ),
						'check_out'        => array( 'type' => 'string' ),
						'check_in_source'  => $source,
						'check_out_source' => $source,
						'min_nights'       => array( 'type' => 'integer' ),
						'max_nights'       => array( 'type' => 'integer' ),
						'booking_cost'     => array(
							'type'        => 'string',
							'description' => __( 'Base charge for the whole booking before rates and extras.', 'woocommerce-accommodation-bookings' ),
						),
						'nightly_rate'     => array( 'type' => 'string' ),
						'rate_rules'       => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => array_fill_keys(
									array( 'type', 'from', 'to', 'from_date', 'to_date', 'modifier', 'base_modifier', 'cost', 'base_cost', 'nightly_rate_override' ),
									array( 'type' => 'string' )
								) + array( 'priority' => array( 'type' => 'integer' ) ),
							),
						),
						'resources'        => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => array(
									'id'           => array( 'type' => 'integer' ),
									'base_cost'    => array( 'type' => 'string' ),
									'nightly_rate' => array( 'type' => 'string' ),
								),
							),
						),
					),
				),
			)
		);
	}

	/**
	 * Add Accommodation Bookings to the core settings index.
	 *
	 * @param mixed $groups Existing settings groups.
	 * @return mixed
	 */
	public static function add_group( $groups ) {
		if ( is_array( $groups ) ) {
			$groups[] = array(
				'id'    => self::GROUP,
				'label' => __( 'Accommodation Bookings', 'woocommerce-accommodation-bookings' ),
			);
		}
		return $groups;
	}

	/**
	 * Register the existing nested option keys with core's settings controller.
	 *
	 * @param mixed $settings Existing settings.
	 * @return mixed
	 */
	public static function add_settings( $settings ) {
		if ( ! is_array( $settings ) ) {
			return $settings;
		}
		$labels = array(
			'check_in'  => __( 'Check-in time', 'woocommerce-accommodation-bookings' ),
			'check_out' => __( 'Check-out time', 'woocommerce-accommodation-bookings' ),
		);
		foreach ( $labels as $key => $label ) {
			$settings[] = array(
				'id'          => $key,
				'label'       => $label,
				'description' => __( 'Store-local time in HH:MM format. An empty value uses the booking form fallback.', 'woocommerce-accommodation-bookings' ),
				'type'        => 'text',
				'default'     => '14:00',
				'option_key'  => array( self::OPTION, $key ),
			);
		}
		return $settings;
	}

	/**
	 * Validate the time format before core updates the nested option.
	 *
	 * @param mixed               $response Earlier callback result.
	 * @param array<string,mixed> $handler  Matched route handler.
	 * @param WP_REST_Request     $request  Matched request.
	 * @return mixed
	 */
	public static function validate_settings( $response, $handler, $request ) {
		if ( null !== $response || ! in_array( $request->get_method(), array( 'POST', 'PUT', 'PATCH' ), true )
			|| ! preg_match( '#^/wc/v\d+/settings(?:/[\w-]+)?/([\w-]+)$#iD', $request->get_route(), $match )
			|| ! wc_rest_check_manager_permissions( 'settings', 'edit' ) ) {
			return $response;
		}

		$is_batch = 'batch' === strtolower( $match[1] );
		$group    = $is_batch ? ( $request->get_url_params()['group_id'] ?? null ) : $request['group_id'];
		$updates  = $is_batch ? $request['update'] : array(
			array(
				'id'    => $request['id'],
				'value' => $request['value'],
			),
		);
		foreach ( (array) $updates as $update ) {
			// WooCommerce lets each batch item specify its settings group.
			if ( ! is_array( $update ) || self::GROUP !== ( $update['group_id'] ?? $group )
				|| ! in_array( $update['id'] ?? '', array( 'check_in', 'check_out' ), true ) ) {
				continue;
			}
			$value = $update['value'] ?? null;
			if ( ! is_string( $value ) || ( '' !== $value && ! preg_match( '/^(?:[01]\d|2[0-3]):[0-5]\d$/D', $value ) ) ) {
				return new WP_Error( 'accommodation_invalid_time', __( 'Use a valid local time in HH:MM format or an empty string.', 'woocommerce-accommodation-bookings' ), array( 'status' => 400 ) );
			}
			$stored = get_option( self::OPTION, null );
			if ( null !== $stored && ! is_array( $stored ) ) {
				return new WP_Error( 'accommodation_invalid_saved_times', __( 'The saved accommodation times are invalid. Save them in Bookings settings first.', 'woocommerce-accommodation-bookings' ), array( 'status' => 409 ) );
			}
		}
		return $response;
	}

	/**
	 * Recompute single-property rules after a default, filter, or permission changes.
	 *
	 * @param mixed           $enabled Cache decision from WooCommerce and earlier filters.
	 * @param mixed           $controller REST controller.
	 * @param WP_REST_Request $request Incoming request.
	 * @return mixed
	 */
	public static function cache_product_response( $enabled, $controller, $request ) {
		$id = (int) $request['id'];
		if ( true !== $enabled || $id < 1 || ! isset( $request->get_url_params()['id'] ) || ! $controller instanceof WC_REST_Products_V2_Controller ) {
			return $enabled;
		}
		return 'accommodation-booking' !== WC_Product_Factory::get_product_type( $id );
	}

	/**
	 * Get the effective stay policy without creating or changing the product.
	 *
	 * @param array<string,mixed> $data    Prepared WooCommerce product data.
	 * @param string              $field   Additional field name.
	 * @param WP_REST_Request     $request Product request.
	 * @return array<string,mixed>|null
	 */
	public static function get_product_rules( $data, $field, $request ) {
		$id = (int) ( $data['id'] ?? $request['id'] );
		if ( $id < 1 || ! preg_match( '#^/wc/v\d+/products/\d+$#iD', $request->get_route() )
			|| 'accommodation-booking' !== WC_Product_Factory::get_product_type( $id ) || ! current_user_can( 'edit_post', $id ) ) {
			return null;
		}
		$product = wc_get_product( $id );
		if ( ! $product instanceof WC_Product_Accommodation_Booking ) {
			return null;
		}
		$rules = $product->get_effective_stay_rules();
		foreach ( array( 'in', 'out' ) as $type ) {
			$key = 'check_' . $type;
			if ( 'store_time_with_product_filter' === $rules[ $key . '_source' ] ) {
				$rules[ $key . '_source' ] = $rules[ $key ] === $product->get_store_check_time( $type ) ? 'store_default' : 'product_filter';
			}
		}

		$rules['booking_cost'] = wc_format_decimal( $product->get_cost( 'edit' ) );
		$rules['nightly_rate'] = wc_format_decimal( $product->get_block_cost( 'edit' ) );
		$rules['rate_rules']   = self::format_rate_rules( $product->get_pricing( 'edit' ) );
		$rules['resources']    = array();
		if ( $product->has_resources() ) {
			$resource_ids = $product->get_resource_ids( 'edit' );
			$base_costs   = $product->get_resource_base_costs( 'edit' );
			$nightly      = $product->get_resource_block_costs( 'edit' );
			_prime_post_caches( $resource_ids, false, false );
			foreach ( $resource_ids as $resource_id ) {
				$id = absint( $resource_id );
				if ( 'bookable_resource' !== get_post_type( $id ) ) {
					continue;
				}
				$rules['resources'][] = array(
					'id'           => $id,
					'base_cost'    => wc_format_decimal( (float) ( $base_costs[ $resource_id ] ?? 0 ) ),
					'nightly_rate' => wc_format_decimal( (float) ( $nightly[ $resource_id ] ?? 0 ) ),
				);
			}
		}
		return $rules;
	}

	/**
	 * Project saved Bookings pricing rows onto the declared REST fields.
	 *
	 * @param mixed $pricing Saved pricing rows.
	 * @return list<array<string,string|int>>
	 */
	private static function format_rate_rules( $pricing ) {
		$rules = array();
		if ( ! is_array( $pricing ) ) {
			return $rules;
		}
		foreach ( $pricing as $row ) {
			if ( ! is_array( $row ) || ! is_string( $row['type'] ?? null ) || '' === $row['type'] ) {
				continue;
			}
			$rule = array( 'type' => $row['type'] );
			foreach ( array( 'from', 'to', 'from_date', 'to_date', 'modifier', 'base_modifier' ) as $key ) {
				if ( is_string( $row[ $key ] ?? null ) || is_int( $row[ $key ] ?? null ) ) {
					$rule[ $key ] = (string) $row[ $key ];
				}
			}
			foreach ( array(
				'cost'           => 'cost',
				'base_cost'      => 'base_cost',
				'override_block' => 'nightly_rate_override',
			) as $saved => $field ) {
				if ( is_numeric( $row[ $saved ] ?? null ) ) {
					$rule[ $field ] = wc_format_decimal( $row[ $saved ] );
				}
			}
			if ( is_numeric( $row['priority'] ?? null ) ) {
				$rule['priority'] = (int) $row['priority'];
			}
			$rules[] = $rule;
		}
		return $rules;
	}
}

<?php
/**
 * Read the effective stay rules of an accommodation product.
 *
 * @package WooCommerceAccommodationBookings
 */

defined( 'ABSPATH' ) || exit;

/**
 * Read-only accommodation settings.
 *
 * @version x.x.x
 */
class WC_Accommodation_Booking_Stay_Rules_Ability implements \Automattic\WooCommerce\Abilities\AbilityDefinition {

	/**
	 * Get the ability name.
	 *
	 * @since x.x.x
	 * @return string
	 */
	public static function get_name(): string {
		return 'woocommerce-accommodation-bookings/get-stay-rules';
	}

	/**
	 * Get the registration arguments.
	 *
	 * @since x.x.x
	 * @return array<string,mixed>
	 */
	public static function get_registration_args(): array {
		return array(
			'label'               => __( 'Get accommodation stay rules', 'woocommerce-accommodation-bookings' ),
			'description'         => 'Read check-in, check-out, and stay limits for one accommodation product.',
			'category'            => 'woocommerce',
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'product_id' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
				),
				'required'             => array( 'product_id' ),
				'additionalProperties' => false,
			),
			'output_schema'       => WC_Accommodation_Bookings_Plugin::STAY_RULE_SCHEMA,
			'permission_callback' => static function ( $input ) {
				$product_id = is_array( $input ) ? ( $input['product_id'] ?? null ) : null;
				return is_numeric( $product_id ) && $product_id > 0 && current_user_can( 'edit_post', (int) $product_id );
			},
			'execute_callback'    => static function ( $input ) {
				$product_id = (int) $input['product_id'];
				$product    = wc_get_product( $product_id );
				if ( ! $product instanceof WC_Product_Accommodation_Booking ) {
					return new WP_Error( 'woocommerce_accommodation_product_not_found', 'Accommodation product not found.', array( 'status' => 404 ) );
				}

				return array_intersect_key( $product->get_effective_stay_rules(), WC_Accommodation_Bookings_Plugin::STAY_RULE_SCHEMA['properties'] );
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
}

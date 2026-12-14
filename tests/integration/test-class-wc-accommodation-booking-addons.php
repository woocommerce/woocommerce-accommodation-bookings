<?php
/**
 * Add-on field rendering regressions.
 *
 * @package WooCommerce_Accommodation_Bookings
 */

/**
 * Verify the shared Bookings options are not duplicated on global add-ons.
 *
 * @version x.x.x
 */
class TestWCAccommodationBookingAddons extends WP_UnitTestCase {
	/** Global add-ons already receive these fields from Bookings. */
	public function test_global_addons_do_not_render_duplicate_fields() {
		$integration = new WC_Accommodation_Booking_Addons();
		foreach ( array( null, false ) as $post ) {
			ob_start();
			$integration->addon_options( $post, array(), 0 );
			$this->assertSame( '', ob_get_clean() );
		}
	}

	/** Legacy global data must retain its checked state without a duplicate control. */
	public function test_legacy_global_multiplier_marks_the_shared_field_checked() {
		global $wp_scripts;
		$original = $wp_scripts;
		try {
			$wp_scripts = new WP_Scripts();
			wp_register_script( 'woocommerce_product_addons', false, array(), WC_PRODUCT_ADDONS_VERSION, true );
			$integration = new WC_Accommodation_Booking_Addons();
			ob_start();
			$integration->addon_options( null, array( 'wc_accommodation_booking_block_qty_multiplier' => 1 ), 3 );
			$this->assertSame( '', ob_get_clean() );
			$script = 'jQuery( document.getElementById( "addon_wc_booking_block_qty_multiplier_3" ) ).prop( \'checked\', true );';
			$this->assertCount( 1, array_keys( wp_scripts()->get_data( 'woocommerce_product_addons', 'after' ), $script, true ) );
		} finally {
			$wp_scripts = $original;
		}
	}

	/** The accommodation product panel must retain both existing fields. */
	public function test_product_addons_keep_accommodation_fields() {
		$integration = new WC_Accommodation_Booking_Addons();
		ob_start();
		$integration->addon_options( get_post( accommodation_test_room()->get_id() ), array(), 2 );
		$html = ob_get_clean();
		$this->assertStringContainsString( 'name="addon_wc_booking_person_qty_multiplier[2]"', $html );
		$this->assertStringContainsString( 'name="addon_wc_booking_block_qty_multiplier[2]"', $html );
		$this->assertStringContainsString( 'show_if_accommodation-booking', $html );
	}
}

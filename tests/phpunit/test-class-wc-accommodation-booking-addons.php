<?php
/**
 * Add-on field rendering regressions.
 *
 * @package WooCommerce_Accommodation_Bookings
 */

use Brain\Monkey;
use Brain\Monkey\Functions;

/**
 * Verify the shared Bookings options are not duplicated on global add-ons.
 *
 * @version 1.3.14
 */
class TestWCAccommodationBookingAddons extends \PHPUnit\Framework\TestCase {
	/** Set up WordPress function doubles. */
	public function setUp(): void {
		Monkey\setUp();
		Functions\when( 'esc_attr' )->returnArg();
		Functions\when( '__' )->returnArg();
		Functions\when( 'esc_html_e' )->justReturn( null );
		Functions\when( 'checked' )->justReturn( '' );
		Functions\when( 'wc_help_tip' )->justReturn( '' );
		require_once __DIR__ . '/../../includes/integrations/class-wc-accommodation-booking-addons.php';
	}

	/** Clear function doubles. */
	public function tearDown(): void {
		Monkey\tearDown();
	}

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
		Functions\expect( 'wp_json_encode' )
			->with( 'addon_wc_booking_block_qty_multiplier_3' )
			->andReturn( '"addon_wc_booking_block_qty_multiplier_3"' );
		Functions\expect( 'wp_add_inline_script' )
			->once()
			->with( 'woocommerce_product_addons', 'jQuery( document.getElementById( "addon_wc_booking_block_qty_multiplier_3" ) ).prop( \'checked\', true );' );
		$integration = new WC_Accommodation_Booking_Addons();
		ob_start();
		$integration->addon_options( null, array( 'wc_accommodation_booking_block_qty_multiplier' => 1 ), 3 );
		$this->assertSame( '', ob_get_clean() );
	}

	/** The accommodation product panel must retain both existing fields. */
	public function test_product_addons_keep_accommodation_fields() {
		$product = \Mockery::mock();
		$product->shouldReceive( 'get_type' )->andReturn( 'accommodation-booking' );
		Functions\expect( 'wc_get_product' )->with( 123 )->andReturn( $product );
		$integration = new WC_Accommodation_Booking_Addons();
		ob_start();
		$integration->addon_options( (object) array( 'ID' => 123 ), array(), 2 );
		$html = ob_get_clean();
		$this->assertStringContainsString( 'name="addon_wc_booking_person_qty_multiplier[2]"', $html );
		$this->assertStringContainsString( 'name="addon_wc_booking_block_qty_multiplier[2]"', $html );
		$this->assertStringContainsString( 'show_if_accommodation-booking', $html );
	}
}

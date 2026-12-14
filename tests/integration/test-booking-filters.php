<?php
/**
 * Booking filters with real products and bookings.
 *
 * @package WooCommerceAccommodationBookings\Tests
 */

/**
 * Compare room and ordinary booking behavior.
 *
 * @version x.x.x
 */
class Accommodation_Booking_Filters_Test extends WP_UnitTestCase {
	// phpcs:disable Squiz.Commenting.FunctionComment -- PHPUnit method names describe the contract under test.
	/**
	 * Only night-based rooms change the duration label.
	 *
	 * @dataProvider duration_labels
	 */
	public function test_resource_duration_label( $accommodation, $label, $expected ) {
		$product = $accommodation ? accommodation_test_room() : new WC_Product_Booking();
		$this->assertSame( $expected, ( new WC_Accommodation_Booking() )->filter_resource_duration_display_string( $label, $product ) );
	}

	public function duration_labels() {
		return array(
			'nightly room'           => array( true, 'duration', 'night' ),
			'ordinary daily booking' => array( false, 'day', 'day' ),
			'ordinary booking night' => array( false, 'night', 'night' ),
			'ordinary booking label' => array( false, 'duration', 'duration' ),
		);
	}

	/**
	 * Only rooms disable overlapping rates.
	 *
	 * @dataProvider overlappingRatesProvider
	 */
	public function testOverlappingRates( $product_class, $enabled, $expected ) {
		$this->assertSame(
			$expected,
			( new WC_Accommodation_Booking() )->disable_overlapping_rates( $enabled, new $product_class( 0 ) )
		);
	}

	public function overlappingRatesProvider() {
		return array(
			'accommodation disables overlap'  => array( 'WC_Product_Accommodation_Booking', true, false ),
			'accommodation keeps disabled'    => array( 'WC_Product_Accommodation_Booking', false, false ),
			'ordinary booking keeps enabled'  => array( 'WC_Product_Booking', true, true ),
			'ordinary booking keeps disabled' => array( 'WC_Product_Booking', false, false ),
		);
	}

	/**
	 * Honor the merchant’s date and time filters.
	 *
	 * @dataProvider formattedDatesProvider
	 */
	public function testCheckTimesUseFilteredFormats( $method, $expected ) {
		add_filter( 'woocommerce_bookings_date_format', static fn() => 'd/m/Y' );
		add_filter( 'woocommerce_bookings_time_format', static fn() => ' @ H:i' );
		$booking = get_wc_booking(
			array(
				'product_id' => accommodation_test_room()->get_id(),
				'start_date' => strtotime( '2026-12-31 14:30:00 UTC' ),
				'end_date'   => strtotime( '2027-01-01 00:00:00 UTC' ),
			)
		);
		$this->assertSame( $expected, ( new WC_Accommodation_Booking() )->$method( 'original', $booking ) );
	}

	public function formattedDatesProvider() {
		return array(
			'check in'  => array( 'add_checkin_time_to_booking_start_time', '31/12/2026 @ 14:30' ),
			'check out' => array( 'add_checkout_time_to_booking_end_time', '01/01/2027 @ 00:00' ),
		);
	}

	/**
	 * Leave unrelated dates untouched.
	 *
	 * @dataProvider unrelatedDatesProvider
	 */
	public function testUnrelatedDatesArePreserved( $method, $product_type ) {
		$product_id = $product_type ? ( new WC_Product_Booking() )->save() : 0;
		$booking    = get_wc_booking( array( 'product_id' => $product_id ) );
		$this->assertSame( 'original date', ( new WC_Accommodation_Booking() )->$method( 'original date', $booking ) );
	}

	public function unrelatedDatesProvider() {
		return array(
			'missing check in product'   => array( 'add_checkin_time_to_booking_start_time', false ),
			'ordinary check in product'  => array( 'add_checkin_time_to_booking_start_time', 'booking' ),
			'missing check out product'  => array( 'add_checkout_time_to_booking_end_time', false ),
			'ordinary check out product' => array( 'add_checkout_time_to_booking_end_time', 'booking' ),
		);
	}

	public function testSavedCheckTimesUseTheMatchingProductSettings() {
		$product_id = accommodation_test_room()->get_id();
		$booking_id = self::factory()->post->create( array( 'post_type' => 'wc_booking' ) );
		update_post_meta( $booking_id, '_booking_product_id', $product_id );
		update_post_meta( $booking_id, '_booking_start', '20261231000000' );
		update_post_meta( $booking_id, '_booking_end', '20270101110000' );
		add_filter(
			'woocommerce_accommodation_booking_get_check_times',
			static function ( $time, $type, $id ) use ( $product_id ) {
				return $product_id === $id ? ( 'in' === $type ? '14:30' : '00:00' ) : $time;
			},
			10,
			3
		);
		( new WC_Accommodation_Booking() )->update_start_end_time( $booking_id );
		$this->assertSame( '20261231143000', get_post_meta( $booking_id, '_booking_start', true ) );
		$this->assertSame( '20270101000000', get_post_meta( $booking_id, '_booking_end', true ) );
	}

	/**
	 * Keep the original date for timed and all-day stays.
	 *
	 * @dataProvider icsDatesProvider
	 */
	public function testIcsDateFormatting( $all_day, $product_type, $expected ) {
		$booking = null;
		if ( null !== $all_day ) {
			$product_id = 'booking' === $product_type ? ( new WC_Product_Booking() )->save() : accommodation_test_room()->get_id();
			$booking    = get_wc_booking(
				array(
					'product_id' => $product_id,
					'all_day'    => $all_day,
				)
			);
		}
		$this->assertSame(
			$expected,
			( new WC_Accommodation_Booking() )->disable_ics_formatting_for_accommodation(
				'filtered date',
				strtotime( '2027-01-01 UTC' ),
				strtotime( '2026-12-31 14:30:00 UTC' ),
				$booking
			)
		);
	}

	public function icsDatesProvider() {
		return array(
			'no booking'               => array( null, null, 'filtered date' ),
			'timed stay'               => array( false, 'accommodation-booking', '20261231T143000' ),
			'timed ordinary booking'   => array( false, 'booking', '20261231T143000' ),
			'all-day stay'             => array( true, 'accommodation-booking', '20261231' ),
			'all-day ordinary booking' => array( true, 'booking', 'filtered date' ),
		);
	}
}

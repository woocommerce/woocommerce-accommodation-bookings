<?php

use Brain\Monkey;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

/**
 * The TestWCAccommodationBookin class tests the functions on file class-wc-accommodation-booking.php.
 *
 * @version 1.3.14
 */
class TestWCAccommodationBooking extends TestCase {
	private $timezone;

	/**
	 * Set up required options before each test.
	 *
	 * @since 1.1.15
	 *
	 * @return void
	 */
	public function setUp():void {
		Monkey\setUp();
		require_once __DIR__ . '/../../includes/class-wc-accommodation-booking.php';
		$this->timezone = date_default_timezone_get();
		date_default_timezone_set( 'UTC' );
	}
	/**
	 * Remove required options after each test.
	 *
	 * @since 1.1.15
	 *
	 * @return void
	 */
	public function tearDown():void {
		date_default_timezone_set( $this->timezone );
		Monkey\tearDown();
	}

	/**
	 * @test Test function changes duration display for accommodation bookings and duration 'night'.
	 * Also tests there are no changes on duration display for other product types
	 *
	 * @dataProvider FilterResourceDurationDisplayStringProvider
	 * @param string $product_class Product class to mock.
	 * @param string $unit Duration unit.
	 * @param string $expected Expected label.
	 *
	 * @since 1.1.15
	 */
	public function testFilterResourceDurationDisplayString( $product_class, $unit, $expected ) {
		$product = \Mockery::mock( $product_class );
		$product->shouldReceive( 'get_duration_unit' )->andReturn( $unit );
		Functions\expect( '__' )
			->with( 'night', 'woocommerce-accommodation-bookings' )
			->andReturn( 'nightTranslationString' );
		$accommodation_booking = new \WC_Accommodation_Booking();
		$duration_display      = $accommodation_booking->filter_resource_duration_display_string( $unit, $product );
		$this->assertSame( $expected, $duration_display );
	}

	/**
	 * @return array
	 */
	public function FilterResourceDurationDisplayStringProvider() {
		return [
			'accommodation night' => [ 'WC_Product_Accommodation_Booking', 'night', 'nightTranslationString' ],
			'accommodation other unit' => [ 'WC_Product_Accommodation_Booking', 'day', 'day' ],
			'ordinary booking night' => [ 'WC_Product_Booking', 'night', 'night' ],
			'ordinary booking label' => [ 'WC_Product_Booking', 'durationString', 'durationString' ],
		];
	}

	/** @dataProvider timestampProvider */
	public function testTimestampKeepsTheDate( $datetime, $time, $expected ) {
		$booking = new class extends WC_Accommodation_Booking {
			/** Bypass hook registration for the timestamp fixture. */
			public function __construct() {}

			public function timestamp( $datetime, $time ) {
				return $this->_get_updated_timestamp_time( $datetime, $time );
			}
		};
		$this->assertSame( $expected, $booking->timestamp( $datetime, $time ) );
	}

	public function timestampProvider() {
		return [
			'no override' => [ '20261231235959', '', '20261231235959' ],
			'missing override' => [ '20260101091500', null, '20260101091500' ],
			'midnight at year end' => [ '20261231235959', '00:00', '20261231000000' ],
			'new year check in' => [ '20270101000000', '14:30', '20270101143000' ],
			'leap day check out' => [ '20280229000000', '09:05', '20280229090500' ],
			'month boundary' => [ '20260401000000', '11:00', '20260401110000' ],
			'time including seconds' => [ '20260918000000', '14:30:45', '20260918143045' ],
		];
	}

	/** @dataProvider overlappingRatesProvider */
	public function testOverlappingRates( $product_class, $enabled, $expected ) {
		$this->assertSame(
			$expected,
			( new WC_Accommodation_Booking() )->disable_overlapping_rates( $enabled, \Mockery::mock( $product_class ) )
		);
	}

	public function overlappingRatesProvider() {
		return [
			'accommodation disables overlap' => [ 'WC_Product_Accommodation_Booking', true, false ],
			'accommodation keeps disabled' => [ 'WC_Product_Accommodation_Booking', false, false ],
			'ordinary booking keeps enabled' => [ 'WC_Product_Booking', true, true ],
			'ordinary booking keeps disabled' => [ 'WC_Product_Booking', false, false ],
		];
	}

	/** @dataProvider formattedDatesProvider */
	public function testCheckTimesUseFilteredFormats( $method, $expected ) {
		$product = \Mockery::mock( 'WC_Product_Accommodation_Booking' );
		$product->shouldReceive( 'get_type' )->andReturn( 'accommodation-booking' );
		Functions\expect( 'wc_get_product' )->with( 17 )->andReturn( $product );
		Functions\when( 'wc_date_format' )->justReturn( 'Y-m-d' );
		Functions\when( 'wc_time_format' )->justReturn( 'H:i' );
		Filters\expectApplied( 'woocommerce_bookings_date_format' )->with( 'Y-m-d' )->andReturn( 'd/m/Y' );
		Filters\expectApplied( 'woocommerce_bookings_time_format' )->with( ', H:i' )->andReturn( ' @ H:i' );
		Functions\when( 'date_i18n' )->alias( 'gmdate' );
		$booking = (object) [
			'product_id' => 17,
			'start' => strtotime( '2026-12-31 14:30:00 UTC' ),
			'end' => strtotime( '2027-01-01 00:00:00 UTC' ),
		];
		$this->assertSame( $expected, ( new WC_Accommodation_Booking() )->$method( 'original', $booking ) );
	}

	public function formattedDatesProvider() {
		return [
			'check in' => [ 'add_checkin_time_to_booking_start_time', '31/12/2026 @ 14:30' ],
			'check out' => [ 'add_checkout_time_to_booking_end_time', '01/01/2027 @ 00:00' ],
		];
	}

	/** @dataProvider unrelatedDatesProvider */
	public function testUnrelatedDatesArePreserved( $method, $product_type ) {
		$product = false;
		if ( $product_type ) {
			$product = \Mockery::mock( 'WC_Product_Booking' );
			$product->shouldReceive( 'get_type' )->andReturn( $product_type );
		}
		Functions\when( 'wc_get_product' )->justReturn( $product );
		$this->assertSame( 'original date', ( new WC_Accommodation_Booking() )->$method( 'original date', (object) [ 'product_id' => 17 ] ) );
	}

	public function unrelatedDatesProvider() {
		return [
			'missing check in product' => [ 'add_checkin_time_to_booking_start_time', false ],
			'ordinary check in product' => [ 'add_checkin_time_to_booking_start_time', 'booking' ],
			'missing check out product' => [ 'add_checkout_time_to_booking_end_time', false ],
			'ordinary check out product' => [ 'add_checkout_time_to_booking_end_time', 'booking' ],
		];
	}

	public function testDataStoreRegistrationKeepsUnrelatedStores() {
		$booking = new WC_Accommodation_Booking();
		$this->assertSame( [ 'gift-card' => 'GiftCardStore' ], $booking->register_data_stores( [ 'gift-card' => 'GiftCardStore' ] ) );
		$this->assertEquals(
			[ 'product-booking' => 'BookingStore', 'gift-card' => 'GiftCardStore', 'product-accommodation-booking' => 'BookingStore' ],
			$booking->register_data_stores( [ 'product-booking' => 'BookingStore', 'gift-card' => 'GiftCardStore' ] )
		);
	}

	/**
	 * Static Bookings access needs an alias in a fresh process, separate from the
	 * product doubles used by the other cases.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function testSavedCheckTimesUseTheMatchingProductSettings() {
		$product = \Mockery::mock( 'alias:WC_Product_Accommodation_Booking' );
		$product->shouldReceive( 'get_check_times' )->once()->with( 'in', 17 )->andReturn( '14:30' );
		$product->shouldReceive( 'get_check_times' )->once()->with( 'out', 17 )->andReturn( '00:00' );
		Functions\expect( 'wc_get_product' )->with( 17 )->andReturn( $product );
		$meta = array(
			'_booking_product_id' => 17,
			'_booking_start'      => '20261231000000',
			'_booking_end'        => '20270101000000',
		);
		Functions\expect( 'get_post_meta' )
			->with( 5, \Mockery::anyOf( ...array_keys( $meta ) ), true )
			->andReturnUsing(
				static function ( $id, $key ) use ( $meta ) {
					return $meta[ $key ];
				}
			);
		$updates = [];
		Functions\expect( 'update_post_meta' )->twice()->andReturnUsing(
			function ( $id, $key, $value ) use ( &$updates ) {
				$this->assertSame( 5, $id );
				$updates[ $key ] = $value;
			}
		);
		( new WC_Accommodation_Booking() )->update_start_end_time( 5 );
		$this->assertSame( [ '_booking_start' => '20261231143000', '_booking_end' => '20270101000000' ], $updates );
	}

	/** @dataProvider icsDatesProvider */
	public function testIcsDateFormatting( $all_day, $product_type, $expected ) {
		$booking = null;
		if ( null !== $all_day ) {
			$product = \Mockery::mock( 'WC_Product_Booking' );
			$product->shouldReceive( 'get_type' )->andReturn( $product_type );
			// Only an all-day booking needs its product.
			Functions\expect( 'wc_get_product' )
				->times( $all_day ? 1 : 0 )
				->with( 17 )
				->andReturn( $product );
			$booking = \Mockery::mock( 'WC_Booking' );
			$booking->shouldReceive( 'is_all_day' )->andReturn( $all_day );
			$booking->shouldReceive( 'get_product_id' )->andReturn( 17 );
		}
		$this->assertSame(
			$expected,
			( new WC_Accommodation_Booking() )->disable_ics_formatting_for_accommodation(
				'filtered date', strtotime( '2027-01-01 UTC' ), strtotime( '2026-12-31 14:30:00 UTC' ), $booking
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

<?php
/**
 * Tests for accommodation calendar availability cleanup.
 *
 * @package woocommerce-accommodation-bookings
 */

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

/**
 * Partially booked days must not remain fully booked.
 *
 * @version x.x.x
 */
class TestAccommodationDatePicker extends TestCase {

	/**
	 * Keep cleanup scoped to every affected date and resource.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_cleanup_preserves_other_dates_and_resources() {
		Monkey\setUp();
		if ( ! defined( 'WC_BOOKINGS_VERSION' ) ) {
			define( 'WC_BOOKINGS_VERSION', '3.4.0' );
		}
		require_once __DIR__ . '/../../includes/class-wc-accommodation-booking-date-picker.php';
		$product = Mockery::mock( 'alias:WC_Product_Accommodation_Booking' );
		$product->shouldReceive( 'get_duration_unit' )->andReturn( 'night' );
		$product->shouldReceive( 'get_id' )->andReturn( 123 );
		$product->shouldReceive( 'get_check_times' )->andReturn( '14:00' );
		$product->shouldReceive( 'is_resource_assignment_type' )->andReturn( false );
		$checked_resources = array();
		$product->shouldReceive( 'get_blocks_in_range_for_day' )->andReturnUsing(
			static function ( $from, $to, $resource_id ) use ( &$checked_resources ) {
				$checked_resources[] = $resource_id;
				return array();
			}
		);
		$bookings = array();
		$stays    = array(
			array( 11, '2030-1-1', '2030-1-2' ),
			array( 22, '2030-1-3', '2030-1-4' ),
			array( 33, '2030-1-1', '2030-1-2' ),
			array( 33, '2030-1-2', '2030-1-3' ),
			array( 44, '2030-1-2', '2030-1-5' ),
		);
		foreach ( $stays as $stay ) {
			$booking        = Mockery::mock();
			$booking->start = strtotime( $stay[1] . ' 14:00' );
			$booking->end   = strtotime( $stay[2] . ' 11:00' );
			$booking->shouldReceive( 'get_resource_id' )->andReturn( $stay[0] );
			$bookings[] = $booking;
		}
		$store = Mockery::mock( 'alias:WC_Booking_Data_Store' );
		$store->shouldReceive( 'get_all_existing_bookings' )
			->once()
			->with( $product, strtotime( '2029-12-31' ), strtotime( '2030-1-7' ) )
			->andReturn( $bookings );
		Functions\when( 'wc_bookings_get_time_slots' )->alias(
			static function ( $product, $blocks, $intervals, $resource_id, $from ) {
				return array( $from => array( 'available' => 33 === $resource_id ? 0 : 1 ) );
			}
		);

		$filtered_day = new stdClass();
		$days         = array(
			'partially_booked_days'   => array(
				'2029-12-31' => array( 22 => 1 ),
				'2030-1-5'   => $filtered_day,
			),
			'fully_booked_start_days' => array(
				'2030-1-6' => array( 11 => 1 ),
				'tomorrow' => array( 22 => 1 ),
			),
			'fully_booked_days'       => array(
				'2030-1-1' => array(
					11 => 1,
					22 => 1,
					33 => 1,
				),
				'2030-1-2' => array(
					11 => 1,
					33 => 1,
				),
				'2030-1-3' => array(
					22 => 1,
					33 => 1,
				),
				'2030-1-4' => array(
					22 => 1,
					11 => 1,
				),
				'2030-1-5' => array( 11 => 1 ),
			),
		);
		try {
			$picker      = new WC_Accommodation_Booking_Date_Picker();
			$no_bookings = array(
				'fully_booked_days'       => array(),
				'fully_booked_start_days' => false,
				'unavailable_days'        => array( '2030-2-1' => array( 11 => 1 ) ),
			);
			$this->assertFalse( $picker->update_fully_booked_dates( false, $product ) );
			$this->assertSame( $no_bookings, $picker->update_fully_booked_dates( $no_bookings, $product ) );

			$result = $picker->update_fully_booked_dates( $days, $product );
			$this->assertSame( array( 11, 22, 33 ), array_values( array_unique( $checked_resources ) ) );
			$this->assertSame(
				array(
					'2030-1-1' => array( 22 => 1 ),
					'2030-1-2' => array( 33 => 1 ),
					'2030-1-4' => array( 11 => 1 ),
					'2030-1-5' => array( 11 => 1 ),
				),
				$result['fully_booked_days']
			);
			$this->assertSame(
				array(
					'2029-12-31' => array( 22 => 1 ),
					'2030-1-5'   => $filtered_day,
					'2030-1-1'   => array( 11 => 1 ),
					'2030-1-3'   => array( 22 => 1 ),
					'2030-1-2'   => array( 11 => 1 ),
					'2030-1-4'   => array( 22 => 1 ),
				),
				$result['partially_booked_days']
			);
			$this->assertSame(
				array(
					'2030-1-6' => array( 11 => 1 ),
					'tomorrow' => array( 22 => 1 ),
					'2030-1-1' => array( 33 => 1 ),
				),
				$result['fully_booked_start_days']
			);
			$this->assertSame( array( '2030-1-3' => array( 33 => 1 ) ), $result['fully_booked_end_days'] );
		} finally {
			Monkey\tearDown();
		}
	}

	/**
	 * Automatically assigned rooms share one check; customer-chosen rooms keep their own.
	 *
	 * @return array<string, array{bool, int[]}>
	 */
	public function availability_lookup_provider() {
		return array(
			'automatic' => array( true, array( 0 ) ),
			'customer'  => array( false, array( 11, 22 ) ),
		);
	}

	/**
	 * Reuse the same check time only for the same resource.
	 *
	 * @dataProvider availability_lookup_provider
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @param bool  $automatic Whether rooms are assigned automatically.
	 * @param int[] $checked   Resources that need their own availability lookup.
	 */
	public function test_reuses_availability_for_the_same_resource_and_time( $automatic, $checked ) {
		Monkey\setUp();
		if ( ! defined( 'WC_BOOKINGS_VERSION' ) ) {
			define( 'WC_BOOKINGS_VERSION', '3.10.0' );
		}
		require_once __DIR__ . '/../../includes/class-wc-accommodation-booking-date-picker.php';

		$start = strtotime( '2030-1-1 14:00' );
		$end   = strtotime( '2030-1-2 11:00' );
		$slots = array( $start => 0 );

		$product = Mockery::mock( 'alias:WC_Product_Accommodation_Booking' );
		$product->shouldReceive( 'get_duration_unit' )->andReturn( 'night' );
		$product->shouldReceive( 'get_id' )->andReturn( 123 );
		$product->shouldReceive( 'get_check_times' )->andReturn( '14:00' );
		$product->shouldReceive( 'is_resource_assignment_type' )->with( 'automatic' )->andReturn( $automatic );
		foreach ( $checked as $resource ) {
			$product->shouldReceive( 'get_blocks_in_range_for_day' )->once()->with( $start, $start, $resource, array() )->andReturn( $slots );
			Functions\expect( 'wc_bookings_get_time_slots' )->once()
				->with( $product, $slots, array(), $resource, $start, $start )
				->andReturn( array( $start => array( 'available' => 1 ) ) );
		}

		$bookings = array();
		foreach ( array( 11, 22 ) as $resource ) {
			$booking        = Mockery::mock();
			$booking->start = $start;
			$booking->end   = $end;
			$booking->shouldReceive( 'get_resource_id' )->andReturn( $resource );
			$bookings[] = $booking;
		}
		$store = Mockery::mock( 'alias:WC_Booking_Data_Store' );
		$store->shouldReceive( 'get_all_existing_bookings' )->andReturn( $bookings );

		$days = array(
			'2030-1-1' => array(
				11 => 1,
				22 => 1,
			),
			'2030-1-2' => array(
				11 => 1,
				22 => 1,
			),
		);
		try {
			$result = ( new WC_Accommodation_Booking_Date_Picker() )->update_fully_booked_dates( array( 'fully_booked_days' => $days ), $product );
			$this->assertSame(
				array(
					'fully_booked_days'     => array(),
					'partially_booked_days' => $days,
				),
				$result
			);
		} finally {
			Monkey\tearDown();
		}
	}
}

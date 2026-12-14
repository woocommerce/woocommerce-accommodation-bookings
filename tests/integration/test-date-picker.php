<?php
/**
 * Tests for accommodation calendar availability cleanup.
 *
 * @package woocommerce-accommodation-bookings
 */

/**
 * Partially booked days must not remain fully booked.
 *
 * @version x.x.x
 */
class TestAccommodationDatePicker extends WP_UnitTestCase {

	// phpcs:disable Squiz.Commenting.FunctionComment -- PHPUnit method names describe the contract under test.
	/**
	 * Resource IDs observed through the Bookings filter fired once per time slot lookup.
	 *
	 * @var int[]
	 */
	private $checked = array();

	private function room_with_stays( $assignment, $quantities, $stays ) {
		$resources = array();
		foreach ( $quantities as $qty ) {
			$resource = new WC_Product_Booking_Resource();
			$resource->set_qty( $qty );
			$resources[] = $resource->save();
		}
		$product = accommodation_test_room(
			array(
				'qty'                  => array_sum( $quantities ),
				'has_resources'        => true,
				'resource_ids'         => $resources,
				'resources_assignment' => $assignment,
			)
		);
		$year    = (int) gmdate( 'Y' ) + 1;
		foreach ( $stays as list( $index, $start, $end ) ) {
			$booking = get_wc_booking(
				array(
					'product_id'  => $product->get_id(),
					'resource_id' => $resources[ $index ],
					'start_date'  => strtotime( "$year-01-$start 14:00" ),
					'end_date'    => strtotime( "$year-01-$end 11:00" ),
					'all_day'     => false,
				)
			);
			$booking->create( 'confirmed' );
		}
		add_filter(
			'woocommerce_bookings_use_extensive_time_slots_check',
			function ( $enabled, $room, $resource_id ) {
				$this->checked[] = $resource_id;
				return $enabled;
			},
			10,
			3
		);
		return array( $product, $year, $resources );
	}

	public function test_cleanup_preserves_other_dates_and_resources() {
		list( $product, $year, list( $a, $b, $c ) ) = $this->room_with_stays(
			'customer',
			array( 2, 2, 1, 1 ),
			array(
				array( 0, 1, 2 ),
				array( 1, 3, 4 ),
				array( 2, 1, 2 ),
				array( 2, 2, 3 ),
				array( 3, 2, 5 ),
			)
		);

		$previous     = $year - 1;
		$filtered_day = new stdClass();
		$days         = array(
			'partially_booked_days'   => array(
				"$previous-12-31" => array( $b => 1 ),
				"$year-1-5"       => $filtered_day,
			),
			'fully_booked_start_days' => array(
				"$year-1-6" => array( $a => 1 ),
				'tomorrow'  => array( $b => 1 ),
			),
			'fully_booked_days'       => array(
				"$year-1-1" => array(
					$a => 1,
					$b => 1,
					$c => 1,
				),
				"$year-1-2" => array(
					$a => 1,
					$c => 1,
				),
				"$year-1-3" => array(
					$b => 1,
					$c => 1,
				),
				"$year-1-4" => array(
					$b => 1,
					$a => 1,
				),
				"$year-1-5" => array( $a => 1 ),
			),
		);

		$picker      = new WC_Accommodation_Booking_Date_Picker();
		$no_bookings = array(
			'fully_booked_days'       => array(),
			'fully_booked_start_days' => false,
			'unavailable_days'        => array( "$year-2-1" => array( $a => 1 ) ),
		);
		$this->assertFalse( $picker->update_fully_booked_dates( false, $product ) );
		$this->assertSame( $no_bookings, $picker->update_fully_booked_dates( $no_bookings, $product ) );

		$result = $picker->update_fully_booked_dates( $days, $product );
		$this->assertEqualsCanonicalizing( array( $a, $b, $c ), array_values( array_unique( $this->checked ) ) );
		$this->assertSame(
			array(
				"$year-1-1" => array( $b => 1 ),
				"$year-1-2" => array( $c => 1 ),
				"$year-1-4" => array( $a => 1 ),
				"$year-1-5" => array( $a => 1 ),
			),
			$result['fully_booked_days']
		);
		// The booking query can return resources in either order.
		ksort( $result['partially_booked_days'] );
		$this->assertSame(
			array(
				"$previous-12-31" => array( $b => 1 ),
				"$year-1-1"       => array( $a => 1 ),
				"$year-1-2"       => array( $a => 1 ),
				"$year-1-3"       => array( $b => 1 ),
				"$year-1-4"       => array( $b => 1 ),
				"$year-1-5"       => $filtered_day,
			),
			$result['partially_booked_days']
		);
		$this->assertSame(
			array(
				"$year-1-6" => array( $a => 1 ),
				'tomorrow'  => array( $b => 1 ),
				"$year-1-1" => array( $c => 1 ),
			),
			$result['fully_booked_start_days']
		);
		$this->assertSame( array( "$year-1-3" => array( $c => 1 ) ), $result['fully_booked_end_days'] );
	}

	public function availability_lookup_provider() {
		return array(
			'automatic' => array( 'automatic' ),
			'customer'  => array( 'customer' ),
		);
	}

	/**
	 * Check each resource and time only once.
	 *
	 * @dataProvider availability_lookup_provider
	 */
	public function test_reuses_availability_for_the_same_resource_and_time( $assignment ) {
		list( $product, $year, list( $a, $b ) ) = $this->room_with_stays(
			$assignment,
			array( 2, 2 ),
			array( array( 0, 1, 2 ), array( 1, 1, 2 ) )
		);

		$days = array(
			"$year-1-1" => array(
				$a => 1,
				$b => 1,
			),
			"$year-1-2" => array(
				$a => 1,
				$b => 1,
			),
		);

		$result = ( new WC_Accommodation_Booking_Date_Picker() )->update_fully_booked_dates( array( 'fully_booked_days' => $days ), $product );
		$this->assertEqualsCanonicalizing( 'automatic' === $assignment ? array( 0 ) : array( $a, $b ), $this->checked );
		$this->assertSame( array(), $result['fully_booked_days'] );
		foreach ( array_keys( $days ) as $day ) {
			ksort( $result['partially_booked_days'][ $day ] );
		}
		$this->assertSame( $days, $result['partially_booked_days'] );
	}
}

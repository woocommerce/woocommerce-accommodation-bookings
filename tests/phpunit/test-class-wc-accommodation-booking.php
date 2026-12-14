<?php
/**
 * Booking dates and data stores with WordPress and WooCommerce.
 *
 * @package WooCommerceAccommodationBookings\Tests
 */

/**
 * Keep stay dates and unrelated product stores intact.
 *
 * @version x.x.x
 */
class TestWCAccommodationBooking extends WP_UnitTestCase {
	// phpcs:disable Squiz.Commenting.FunctionComment -- PHPUnit method names describe the contract under test.
	/**
	 * Override only the clock component.
	 *
	 * @dataProvider timestampProvider
	 */
	public function testTimestampKeepsTheDate( $datetime, $time, $expected ) {
		$booking = new class() extends WC_Accommodation_Booking {
			public function timestamp( $datetime, $time ) {
				return $this->_get_updated_timestamp_time( $datetime, $time );
			}
		};
		$this->assertSame( $expected, $booking->timestamp( $datetime, $time ) );
	}

	public function timestampProvider() {
		return array(
			'no override'            => array( '20261231235959', '', '20261231235959' ),
			'missing override'       => array( '20260101091500', null, '20260101091500' ),
			'midnight at year end'   => array( '20261231235959', '00:00', '20261231000000' ),
			'new year check in'      => array( '20270101000000', '14:30', '20270101143000' ),
			'leap day check out'     => array( '20280229000000', '09:05', '20280229090500' ),
			'month boundary'         => array( '20260401000000', '11:00', '20260401110000' ),
			'time including seconds' => array( '20260918000000', '14:30:45', '20260918143045' ),
		);
	}

	public function testDataStoreRegistrationKeepsUnrelatedStores() {
		$booking = new WC_Accommodation_Booking();
		$this->assertSame( array( 'gift-card' => 'GiftCardStore' ), $booking->register_data_stores( array( 'gift-card' => 'GiftCardStore' ) ) );
		$this->assertEquals(
			array(
				'product-booking'               => 'BookingStore',
				'gift-card'                     => 'GiftCardStore',
				'product-accommodation-booking' => 'BookingStore',
			),
			$booking->register_data_stores(
				array(
					'product-booking' => 'BookingStore',
					'gift-card'       => 'GiftCardStore',
				)
			)
		);
	}
}

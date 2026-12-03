<?php
/**
 * Read-only audit coverage for accommodation products.
 *
 * @package WooCommerceAccommodationBookings\Tests
 */

/**
 * Verify stays, broken resource links, and overlapping nightly rates.
 *
 * @version x.x.x
 */
class Accommodation_Audit_Test extends WP_UnitTestCase {
	/** The audit reports configuration problems and accepts overnight stays. */
	public function test_accommodation_audit_findings() {
		require_once dirname( __DIR__, 2 ) . '/includes/class-wc-accommodation-bookings-cli.php';

		update_option(
			'woocommerce_accommodation_bookings_times_settings',
			array(
				'check_in'  => '18:00',
				'check_out' => '09:00',
			)
		);
		$room = accommodation_test_room(
			array(
				'min_duration'  => 6,
				'max_duration'  => 3,
				'has_resources' => true,
				'resource_ids'  => array( 999997 ),
				'pricing'       => array(
					array(
						'type'     => 'days',
						'from'     => 1,
						'to'       => 4,
						'cost'     => '20.00',
						'modifier' => 'plus',
					),
					array(
						'type'     => 'days',
						'from'     => 3,
						'to'       => 5,
						'cost'     => '30.00',
						'modifier' => 'plus',
					),
					array(
						'type'     => 'days',
						'from'     => 6,
						'to'       => 7,
						'cost'     => '40.00',
						'modifier' => 'plus',
					),
					array(
						'type'     => 'days',
						'from'     => 7,
						'to'       => 2,
						'cost'     => '50.00',
						'modifier' => 'plus',
					),
				),
			)
		);
		$data = iterator_to_array( WC_Accommodation_Bookings_CLI::inspect( array( $room ) ), false )[0];

		$this->assertSame( array( 'invalid_stay_limits', 'missing_resource', 'overlapping_rates', 'overlapping_rates' ), array_column( $data['findings'], 'code' ) );
		$this->assertSame( 999997, $data['findings'][1]['resource_id'] );
		$this->assertSame( array( array( 1, 2 ), array( 1, 4 ) ), array_column( $data['findings'], 'rate_rows' ) );
		$this->assertSame( '18:00', $data['effective']['check_in'] );
		$this->assertSame( '09:00', $data['effective']['check_out'] );
		$this->assertSame( 3, ( new WC_Product_Accommodation_Booking( $room->get_id() ) )->get_max_duration() );
	}

	/** Accommodation keeps existing resource links regardless of post status. */
	public function test_linked_non_public_resources_still_exist() {
		require_once dirname( __DIR__, 2 ) . '/includes/class-wc-accommodation-bookings-cli.php';

		$draft_id   = self::factory()->post->create(
			array(
				'post_type'   => 'bookable_resource',
				'post_status' => 'draft',
			)
		);
		$trashed_id = self::factory()->post->create(
			array(
				'post_type'   => 'bookable_resource',
				'post_status' => 'trash',
			)
		);
		$room       = accommodation_test_room(
			array(
				'has_resources' => true,
				'resource_ids'  => array( $draft_id, $trashed_id ),
			)
		);
		$resources  = $room->get_resources();
		$this->assertSame( $draft_id, $resources[0]->get_id() );
		$this->assertSame( $trashed_id, $resources[1]->get_id() );
		$data = iterator_to_array( WC_Accommodation_Bookings_CLI::inspect( array( $room ) ), false )[0];
		$this->assertSame( array(), $data['findings'] );
	}
}

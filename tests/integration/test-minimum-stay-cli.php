<?php
/**
 * Review a bounded set of rooms using real saved policies.
 *
 * @package WooCommerceAccommodationBookings\Tests
 */

/**
 * Verify that independent rooms survive an intervening edit.
 *
 * @version x.x.x
 */
class Accommodation_Minimum_Stay_CLI_Test extends WP_UnitTestCase {
	/**
	 * Collect the streamed rows for assertions.
	 *
	 * @param array $changes Selected properties.
	 * @param bool  $apply Apply the preview.
	 * @return array|WP_Error
	 */
	private static function review_stays( $changes, $apply ) {
		$rows = WC_Accommodation_Bookings_CLI::review_stays( $changes, $apply );
		return is_wp_error( $rows ) ? $rows : iterator_to_array( $rows );
	}

	/** Change the first room, leave the third unselected and apply only the second. */
	public function test_selected_minimum_stays() {
		require_once dirname( __DIR__, 2 ) . '/includes/class-wc-accommodation-bookings-cli.php';
		$first   = accommodation_test_room();
		$second  = accommodation_test_room( array( 'min_duration' => 0 ) );
		$other   = accommodation_test_room();
		$day     = gmdate( 'Y-m-d', strtotime( '+12 days' ) );
		$changes = array();
		delete_post_meta( $first->get_id(), '_wc_booking_min_duration' );
		$booking = new WC_Booking();
		$booking->set_product_id( $second->get_id() );
		$booking->set_start( strtotime( '+30 days' ) );
		$booking->set_end( strtotime( '+31 days' ) );
		$booking->set_status( 'confirmed' );
		$booking->save();
		$booking = new WC_Booking( $booking->get_id() );
		foreach ( array( $first, $second ) as $room ) {
			$changes[] = array(
				'product_id' => $room->get_id(),
				'arrival'    => $day,
				'min_nights' => 3,
			);
		}
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );
		$this->assertWPError( self::review_stays( array(), false ) );
		$this->assertWPError( self::review_stays( array_fill( 0, 26, $changes[0] ), false ) );
		$this->assertWPError( self::review_stays( array( $changes[0], $changes[0] ), false ) );
		$preview = self::review_stays( $changes, false );
		$this->assertSame( array( 'preview', 'preview' ), array_column( $preview, 'status' ) );
		$this->assertSame( 1, $preview[0]['result']['saved'] );
		$this->assertSame( 'default', $preview[0]['result']['source'] );
		$this->assertSame( 0, $preview[1]['result']['saved'] );
		$this->assertSame( 'product', $preview[1]['result']['source'] );
		$this->assertSame( 'store_default', $preview[1]['result']['rules']['check_in_source'] );
		$this->assertFalse( $preview[0]['result']['stays'][0]['after']['sellable'] );
		$this->assertSame( 0, (int) get_post_meta( $second->get_id(), '_wc_booking_min_duration', true ) );
		foreach ( $preview as $index => $row ) {
			$changes[ $index ]['version'] = $row['result']['version'];
		}
		$time = static function ( $value, $type ) {
			return 'in' === $type ? '16:15' : $value;
		};
		add_filter( 'woocommerce_accommodation_booking_get_check_times', $time, 10, 2 );
		try {
			$filtered = self::review_stays( $changes, true );
			$this->assertSame( array( 'stay_conflict', 'stay_conflict' ), array_column( $filtered, 'status' ) );
		} finally {
			remove_filter( 'woocommerce_accommodation_booking_get_check_times', $time, 10 );
		}
		$first->set_min_duration( 4 );
		$first->save();
		$denied                 = accommodation_test_room();
		$selected               = $changes;
		$selected[]             = array( 'product_id' => $denied->get_id() ) + $changes[0];
		$selected[2]['version'] = self::review_stays( array( $selected[2] ), false )[0]['result']['version'];
		$missing                = $denied->get_id() + 1000;
		$this->assertNull( get_post( $missing ) );
		$selected[] = array( 'product_id' => $missing ) + $selected[2];
		$deny       = static function ( $caps, $cap, $user, $args ) use ( $denied ) {
			return 'edit_post' === $cap && ( $args[0] ?? 0 ) === $denied->get_id() ? array( 'do_not_allow' ) : $caps;
		};
		add_filter( 'map_meta_cap', $deny, 10, 4 );
		try {
			$apply = self::review_stays( $selected, true );
			$this->assertSame( 'ability_invalid_permissions', $apply[2]['status'] );
			$this->assertSame( 'stay_ineligible', $apply[3]['status'] );
			$this->assertSame( 1, (int) wc_get_product( $denied->get_id() )->get_min_duration( 'edit' ) );
		} finally {
			remove_filter( 'map_meta_cap', $deny, 10 );
		}
		$apply = array_slice( $apply, 0, 2 );
		$this->assertSame( array( 'stay_conflict', 'applied' ), array_column( $apply, 'status' ) );
		$this->assertSame( 4, (int) get_post_meta( $first->get_id(), '_wc_booking_min_duration', true ) );
		$this->assertSame( 3, (int) get_post_meta( $second->get_id(), '_wc_booking_min_duration', true ) );
		$existing = new WC_Booking( $booking->get_id() );
		$this->assertSame( 'confirmed', $existing->get_status() );
		$this->assertSame( $booking->get_start(), $existing->get_start() );
		$this->assertSame( $booking->get_end(), $existing->get_end() );
		$this->assertSame( 1, (int) get_post_meta( $other->get_id(), '_wc_booking_min_duration', true ) );
		$again = self::review_stays( $changes, true );
		$this->assertSame( array( 'stay_conflict', 'stay_conflict' ), array_column( $again, 'status' ) );
		$this->assertSame( $second->get_block_cost(), wc_get_product( $second->get_id() )->get_block_cost() );
		$fresh            = $changes[1];
		$fresh['version'] = self::review_stays( array( $fresh ), false )[0]['result']['version'];
		$this->assertSame( 'unchanged', self::review_stays( array( $fresh ), true )[0]['status'] );
		$current = wc_get_product( $second->get_id() );
		$current->set_block_cost( 125 );
		$current->save();
		$this->assertSame( 'stay_conflict', self::review_stays( array( $fresh ), true )[0]['status'] );
		$this->assertSame( 125.0, (float) wc_get_product( $second->get_id() )->get_block_cost() );
		$changes[] = array( 'product_id' => $other->get_id() ) + $changes[0];
		$other->set_status( 'draft' );
		$other->save();
		$minimum = static function ( $value, $room ) use ( $first ) {
			return $room->get_id() === $first->get_id() ? 5 : $value;
		};
		add_filter( 'woocommerce_product_get_min_duration', $minimum, 10, 2 );
		try {
			$mixed = self::review_stays( $changes, true );
			$this->assertSame( array( 'stay_filtered', 'stay_conflict', 'stay_ineligible' ), array_column( $mixed, 'status' ) );
		} finally {
			remove_filter( 'woocommerce_product_get_min_duration', $minimum, 10 );
		}
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'customer' ) ) );
		$this->assertSame( array_fill( 0, 3, 'ability_invalid_permissions' ), array_column( self::review_stays( $changes, true ), 'status' ) );
		wp_set_current_user( 0 );
		$this->assertWPError( self::review_stays( $changes, true ) );
	}

	/** An extension exception on one room must not erase the other outcomes. */
	public function test_failed_property_is_independent() {
		require_once dirname( __DIR__, 2 ) . '/includes/class-wc-accommodation-bookings-cli.php';
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );
		$first  = accommodation_test_room();
		$second = accommodation_test_room();
		$rows   = array();
		foreach ( array( $first, $second ) as $room ) {
			$rows[] = array(
				'product_id' => $room->get_id(),
				'min_nights' => 3,
				'arrival'    => gmdate( 'Y-m-d', strtotime( '+12 days' ) ),
			);
		}
		$filter = static function ( $value, $room ) use ( $first ) {
			if ( $room->get_id() === $first->get_id() ) {
				throw new RuntimeException( 'Cannot read rate.' );
			}
			return $value;
		};
		add_filter( 'woocommerce_product_get_min_duration', $filter, 10, 2 );
		try {
			$results = self::review_stays( $rows, false );
			$this->assertSame( array( 'ability_callback_exception', 'preview' ), array_column( $results, 'status' ) );
		} finally {
			remove_filter( 'woocommerce_product_get_min_duration', $filter, 10 );
		}
		$audit = static function ( $name, $input ) use ( $first ) {
			if ( $input['product_id'] === $first->get_id() ) {
				throw new RuntimeException( 'Cannot log outcome.' );
			}
		};
		add_action( 'wp_after_execute_ability', $audit, 10, 2 );
		try {
			$results = self::review_stays( $rows, false );
			$this->assertSame( array( 'stay_interrupted', 'preview' ), array_column( $results, 'status' ) );
		} finally {
			remove_action( 'wp_after_execute_ability', $audit, 10 );
		}
	}

	/** A missing apply result or a failure after saving needs a manual check. */
	public function test_uncertain_apply_reports_an_error() {
		require_once dirname( __DIR__, 2 ) . '/includes/class-wc-accommodation-bookings-cli.php';
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );
		$room              = accommodation_test_room();
		$change            = array(
			'product_id' => $room->get_id(),
			'min_nights' => 3,
			'arrival'    => gmdate( 'Y-m-d', strtotime( '+12 days' ) ),
		);
		$change['version'] = self::review_stays( array( $change ), false )[0]['result']['version'];
		$results           = array(
			array( 'preview', array() ),
			array( 'apply', array( 'changed' => 'no' ) ),
			array(
				'apply',
				array(
					'product_id' => $room->get_id() + 1,
					'changed'    => true,
				),
			),
		);
		foreach ( $results as list( $action, $result ) ) {
			$invalid = static function ( $pre, $name ) use ( $action, $result ) {
				return 'woocommerce-accommodation-bookings/' . $action . '-minimum-stay' === $name ? $result : $pre;
			};
			add_filter( 'wp_pre_execute_ability', $invalid, 10, 2 );
			try {
				$row = self::review_stays( array( $change ), 'apply' === $action )[0];
				$this->assertSame( 'apply' === $action ? 'stay_interrupted' : 'ability_invalid_output', $row['status'] );
				$this->assertArrayNotHasKey( 'result', $row );
			} finally {
				remove_filter( 'wp_pre_execute_ability', $invalid, 10 );
			}
		}

		// A failure after the save must not read as an ordinary error or a final outcome.
		add_filter( 'wp_ability_validate_output', '__return_false' );
		try {
			$row = self::review_stays( array( $change ), true )[0];
			$this->assertSame( 'stay_interrupted', $row['status'] );
			$this->assertStringContainsString( 'before retrying', $row['error'] );
			$this->assertSame( 3, (int) get_post_meta( $room->get_id(), '_wc_booking_min_duration', true ) );
		} finally {
			remove_filter( 'wp_ability_validate_output', '__return_false' );
		}

		update_post_meta( $room->get_id(), '_wc_booking_min_duration', 1 );
		$change['version'] = self::review_stays( array( $change ), false )[0]['result']['version'];
		$failure           = static function () {
			throw new RuntimeException( 'Cannot finish save.' );
		};
		add_action( 'woocommerce_update_product', $failure );
		try {
			$row = self::review_stays( array( $change ), true )[0];
			$this->assertSame( 'stay_interrupted', $row['status'] );
			$this->assertStringContainsString( 'before retrying', $row['error'] );
			$this->assertSame( 3, (int) get_post_meta( $room->get_id(), '_wc_booking_min_duration', true ) );
		} finally {
			remove_action( 'woocommerce_update_product', $failure );
		}
	}

	/** Filtered limits remain visible to editors, with no approval version. */
	public function test_read_only_minimum() {
		require_once dirname( __DIR__, 2 ) . '/includes/class-wc-accommodation-bookings-cli.php';
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );
		$room   = accommodation_test_room();
		$input  = array(
			'product_id' => $room->get_id(),
			'min_nights' => 3,
			'arrival'    => gmdate( 'Y-m-d', strtotime( '+12 days' ) ),
		);
		$filter = static fn() => 5;
		add_filter( 'woocommerce_product_get_min_duration', $filter );
		try {
			$row = self::review_stays( array( $input ), false )[0];
			$this->assertSame( 'stay_filtered', $row['status'] );
			$this->assertSame( 1, $row['result']['saved'] );
			$this->assertSame( 5, $row['result']['effective'] );
			$this->assertSame( 'filter', $row['result']['source'] );
			$this->assertTrue( $row['result']['read_only'] );
			$this->assertArrayNotHasKey( 'version', $row['result'] );
		} finally {
			remove_filter( 'woocommerce_product_get_min_duration', $filter );
		}
	}
}

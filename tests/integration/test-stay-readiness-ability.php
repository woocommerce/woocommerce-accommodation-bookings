<?php
/**
 * Integration coverage for the accommodation readiness ability.
 *
 * @package WooCommerceAccommodationBookings\Tests
 */

/**
 * Explain rule violations separately from unavailable inventory.
 *
 * @version x.x.x
 */
class Accommodation_Stay_Readiness_Ability_Test extends WP_UnitTestCase {
	/**
	 * Readiness and requested stay rules are available to product editors.
	 */
	public function test_readiness_distinguishes_stay_limits_and_arrival_times() {
		$product = accommodation_test_room( array( 'min_duration' => 2 ) );
		update_option(
			'woocommerce_accommodation_bookings_times_settings',
			array(
				'check_in'  => '15:30',
				'check_out' => '10:15',
			)
		);
		$day     = gmdate( 'Y-m-d', strtotime( '+2 days' ) );
		$input   = array( 'product_id' => $product->get_id() );
		$ability = wp_get_ability( 'woocommerce-accommodation-bookings/check-stay-readiness' );
		$this->assertInstanceOf( WP_Ability::class, $ability );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'customer' ) ) );
		$this->assertSame( 'ability_invalid_permissions', $ability->execute( $input )->get_error_code() );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );
		$ready      = $ability->execute( $input );
		$stay_rules = wp_get_ability( 'woocommerce-accommodation-bookings/get-stay-rules' );
		$this->assertTrue( $ready['ready'] );
		$this->assertSame( array(), $ready['issues'] );
		$this->assertSame( $stay_rules->execute( $input ), $ready['rules'] );
		$this->assertSame( $stay_rules->get_output_schema(), $ability->get_output_schema()['properties']['rules'] );
		$this->assertNull( $ready['stay'] );

		$short = $ability->execute(
			$input + array(
				'arrival'   => $day,
				'departure' => gmdate( 'Y-m-d', strtotime( '+3 days' ) ),
			)
		);
		$this->assertFalse( $short['stay']['available'] );
		$this->assertSame( 'min_nights', $short['stay']['setting'] );

		$invalid_arrival = $ability->execute(
			$input + array(
				'arrival'   => $day . 'T14:00',
				'departure' => gmdate( 'Y-m-d', strtotime( '+4 days' ) ),
			)
		);
		$this->assertFalse( $invalid_arrival['stay']['available'] );
		$this->assertSame( 'check_in', $invalid_arrival['stay']['setting'] );
		$this->assertSame( '15:30', $invalid_arrival['rules']['check_in'] );

		$late = $ability->execute(
			$input + array(
				'arrival'   => $day,
				'departure' => gmdate( 'Y-m-d', strtotime( '+4 days' ) ) . 'T11:00',
			)
		);
		$this->assertFalse( $late['stay']['available'] );
		$this->assertSame( 'check_out', $late['stay']['setting'] );

		$long = $ability->execute(
			$input + array(
				'arrival'   => $day,
				'departure' => gmdate( 'Y-m-d', strtotime( '+' . ( $ready['rules']['max_nights'] + 1 ) . ' days', strtotime( $day ) ) ),
			)
		);
		$this->assertFalse( $long['stay']['available'] );
		$this->assertSame( 'max_nights', $long['stay']['setting'] );

		$product->set_status( 'draft' );
		$product->save();
		$result = $ability->execute( $input );
		$this->assertFalse( $result['ready'] );
		$this->assertContains( 'not_published', $result['issues'] );
	}

	/**
	 * A real conflicting booking is separate from product policy, with an older-Bookings fallback.
	 */
	public function test_requested_stay_uses_the_bookings_diagnostic_when_available() {
		$resource_id = self::factory()->post->create(
			array(
				'post_type'   => 'bookable_resource',
				'post_status' => 'publish',
			)
		);
		$product     = accommodation_test_room(
			array(
				'min_duration'         => 2,
				'has_resources'        => true,
				'resources_assignment' => 'customer',
				'resource_ids'         => array( $resource_id ),
			)
		);
		update_option(
			'woocommerce_accommodation_bookings_times_settings',
			array(
				'check_in'  => '15:30',
				'check_out' => '10:15',
			)
		);
		$arrival   = gmdate( 'Y-m-d', strtotime( '+2 days' ) );
		$departure = gmdate( 'Y-m-d', strtotime( '+4 days' ) );
		$booking   = new WC_Booking();
		$booking->set_product_id( $product->get_id() );
		$booking->set_resource_id( $resource_id );
		$booking->set_start( strtotime( $arrival . ' 15:30' ) );
		$booking->set_end( strtotime( $departure . ' 10:15' ) );
		$booking->set_status( 'confirmed' );
		$booking->save();

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );
		$ability = wp_get_ability( 'woocommerce-accommodation-bookings/check-stay-readiness' );
		$this->assertInstanceOf( WP_Ability::class, $ability );
		$missing = $ability->execute(
			array(
				'product_id' => $product->get_id(),
				'arrival'    => $arrival,
				'departure'  => $departure,
			)
		);
		$this->assertIsArray( $missing );
		$this->assertTrue( $missing['ready'] );
		$this->assertNull( $missing['stay']['available'] );
		$this->assertSame( 'resource_required', $missing['stay']['reason'] );
		$forwarded = array();
		$record    = static function ( $name, $input ) use ( &$forwarded ) {
			if ( 'woocommerce-bookings/explain-blocked-slot' === $name ) {
				$forwarded[] = $input;
			}
		};
		add_action( 'wp_before_execute_ability', $record, 10, 2 );
		try {
			$result = $ability->execute(
				array(
					'product_id'  => $product->get_id(),
					'arrival'     => $arrival,
					'departure'   => $departure,
					'resource_id' => $resource_id,
				)
			);
		} finally {
			remove_action( 'wp_before_execute_ability', $record, 10 );
		}
		$this->assertTrue( $result['ready'] );
		$this->assertNull( $result['stay']['setting'] );
		if ( class_exists( 'WC_Bookings_Slot_Explanation_Ability' ) ) {
			$this->assertTrue( wp_has_ability( 'woocommerce-bookings/explain-blocked-slot' ) );
			$this->assertCount( 1, $forwarded );
			$this->assertSame( $product->get_id(), $forwarded[0]['product_id'] );
			$this->assertSame( $arrival . 'T15:30:00', $forwarded[0]['start_time'] );
			$this->assertSame( $departure . 'T10:15:00', $forwarded[0]['end_time'] );
			$this->assertSame( $resource_id, $forwarded[0]['resource_id'] );
			$this->assertFalse( $result['stay']['available'] );
			$this->assertSame( 'capacity', $result['stay']['reason'] );
			$this->assertSame( gmdate( 'Y-m-d', strtotime( '+4 days' ) ) . 'T15:30:00', $result['stay']['next_arrival'] );
			$this->assertSame( gmdate( 'Y-m-d', strtotime( '+6 days' ) ) . 'T10:15:00', $result['stay']['next_departure'] );

			// WordPress 7.1 allows providers to short-circuit execution.
			if ( class_exists( 'WP_Filter_Sentinel' ) ) {
				$invalid = static function ( $pre, $name ) {
					return 'woocommerce-bookings/explain-blocked-slot' === $name ? array() : $pre;
				};
				add_filter( 'wp_pre_execute_ability', $invalid, 10, 2 );
				try {
					$error = $ability->execute(
						array(
							'product_id'  => $product->get_id(),
							'arrival'     => $arrival,
							'departure'   => $departure,
							'resource_id' => $resource_id,
						)
					);
					$this->assertWPError( $error );
					$this->assertSame( 'woocommerce_accommodation_invalid_availability', $error->get_error_code() );
					$this->assertSame( 503, $error->get_error_data()['status'] );
				} finally {
					remove_filter( 'wp_pre_execute_ability', $invalid, 10 );
				}
			}
		} else {
			$this->assertSame( array(), $forwarded );
			$this->assertNull( $result['stay']['available'] );
			$this->assertSame( 'bookings_explanation_unavailable', $result['stay']['reason'] );
		}
	}
}

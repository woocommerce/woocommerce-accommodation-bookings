<?php
/**
 * Integration coverage for the stay rules ability.
 *
 * @package WooCommerceAccommodationBookings\Tests
 */

/**
 * The ability reports effective product rules and keeps them private.
 *
 * @version x.x.x
 */
class Accommodation_Stay_Rules_Ability_Test extends WP_UnitTestCase {

	/**
	 * Authorized users see the same times as the accommodation product.
	 */
	public function test_effective_stay_rules() {
		$product = accommodation_test_room(
			array(
				'min_duration' => 2,
				'max_duration' => 8,
			)
		);
		$input   = array( 'product_id' => $product->get_id() );
		$ability = wp_get_ability( 'woocommerce-accommodation-bookings/get-stay-rules' );
		$this->assertInstanceOf( WP_Ability::class, $ability );

		wp_set_current_user( 0 );
		$this->assertSame( 'ability_invalid_permissions', $ability->execute( $input )->get_error_code() );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'customer' ) ) );
		$this->assertSame( 'ability_invalid_permissions', $ability->execute( $input )->get_error_code() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );
		$simple = new WC_Product_Simple();
		$simple->save();
		$this->assertSame( 'woocommerce_accommodation_product_not_found', $ability->execute( array( 'product_id' => $simple->get_id() ) )->get_error_code() );
		update_option(
			'woocommerce_accommodation_bookings_times_settings',
			array(
				'check_in'  => '15:30',
				'check_out' => '10:15',
			)
		);
		$this->assertSame( '10:15', $ability->execute( $input )['check_out'] );

		$empty = array( 'out' );
		$times = static function ( $time, $type ) use ( &$empty ) {
			return in_array( $type, $empty, true ) ? '' : $time;
		};
		add_filter( 'woocommerce_accommodation_booking_get_check_times', $times, 10, 2 );
		try {
			$this->assertSame(
				array(
					'check_in'   => '15:30',
					'check_out'  => '15:30',
					'min_nights' => 2,
					'max_nights' => 8,
				),
				$ability->execute( $input )
			);
			$empty  = array( 'in', 'out' );
			$result = $ability->execute( $input );
			$this->assertSame( array( '00:00', '00:00' ), array( $result['check_in'], $result['check_out'] ) );
		} finally {
			remove_filter( 'woocommerce_accommodation_booking_get_check_times', $times, 10 );
		}
	}
}

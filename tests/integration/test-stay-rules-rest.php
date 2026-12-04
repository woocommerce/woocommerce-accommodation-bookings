<?php
/**
 * Integration coverage for stay settings in WooCommerce REST.
 *
 * @package WooCommerceAccommodationBookings\Tests
 */

/**
 * A store can manage defaults without changing per-property exceptions.
 *
 * @version x.x.x
 */
class Accommodation_Stay_Rules_REST_Test extends WP_UnitTestCase {

	/**
	 * REST server to restore after this test.
	 *
	 * @var WP_REST_Server|null
	 */
	private $previous_rest_server;

	/** Use a fresh REST server so registration runs within this test's hook state. */
	public function set_up() {
		parent::set_up();
		global $wp_rest_server;
		$this->previous_rest_server = $wp_rest_server;
		$wp_rest_server             = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Isolate REST registration for the test.
	}

	/** Restore the server that other integration tests started. */
	public function tear_down() {
		global $wp_rest_server;
		$wp_rest_server = $this->previous_rest_server; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the test suite's previous server.
		parent::tear_down();
	}

	/** Read and update existing settings through native WooCommerce routes. */
	public function test_default_changes_preserve_product_overrides() {
		$option = 'woocommerce_accommodation_bookings_times_settings';
		delete_option( $option );
		$setting = '/wc/v3/settings/accommodation-bookings/check_in';
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'customer' ) ) );
		$this->assertSame( 403, $this->request( 'PUT', $setting, array( 'value' => '16:00' ) )->get_status() );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );
		$default = $this->request( 'GET', $setting );
		$this->assertSame( 200, $default->get_status() );
		$this->assertSame( '14:00', $default->get_data()['value'] );
		$this->assertSame( 200, $this->request( 'PUT', $setting, array( 'value' => '15:30' ) )->get_status() );
		$invalid_batch = array(
			'update' => array(
				array(
					'group_id' => 'accommodation-bookings',
					'id'       => 'check_in',
					'value'    => ' 16:00',
				),
			),
		);
		$this->assertSame( 400, $this->request( 'POST', '/wc/v3/settings/batch', $invalid_batch )->get_status() );
		$this->assertSame( array( 'check_in' => '15:30' ), get_option( $option ) );

		$resource_id = self::factory()->post->create( array( 'post_type' => 'bookable_resource' ) );
		$inheriting  = accommodation_test_room(
			array(
				'block_cost'          => 90.50,
				'min_duration'        => 2,
				'max_duration'        => 8,
				'has_resources'       => true,
				'resource_ids'        => array( $resource_id ),
				'resource_base_costs' => array( $resource_id => '5' ),
				'pricing'             => array(
					array(
						'type'     => 'months',
						'from'     => 6,
						'to'       => 8,
						'modifier' => '+',
						'cost'     => '15.50',
						'priority' => '20',
						'internal' => 'not part of the REST field',
					),
				),
			)
		);
		$override    = accommodation_test_room();
		$with_filter = static function ( $time, $type, $id ) use ( $override ) {
			return 'in' === $type && $override->get_id() === $id ? '20:00' : $time;
		};
		add_filter( 'woocommerce_accommodation_booking_get_check_times', $with_filter, 10, 3 );
		try {
			$inherited_route = '/wc/v3/products/' . $inheriting->get_id();
			$override_route  = '/wc/v3/products/' . $override->get_id();
			$rules           = $this->request( 'GET', $inherited_route )->get_data()['accommodation_stay_rules'];
			$this->assertSame( '15:30', $rules['check_in'] );
			$selected = $this->request( 'GET', $inherited_route, array( '_fields' => 'accommodation_stay_rules' ) );
			$this->assertSame( $rules, $selected->get_data()['accommodation_stay_rules'] );
			$this->assertSame( 'store_default', $rules['check_in_source'] );
			$this->assertSame( 2, $rules['min_nights'] );
			$this->assertSame( 8, $rules['max_nights'] );
			$cache_request = new WP_REST_Request( 'GET', $inherited_route );
			$cache_request->set_url_params( array( 'id' => $inheriting->get_id() ) );
			/**
			 * WooCommerce skips its product response cache when effective stay rules can change.
			 *
			 * @since 10.5.0
			 */
			$this->assertFalse( apply_filters( 'woocommerce_rest_api_enable_response_caching', true, new WC_REST_Products_Controller(), $cache_request ) );
			$this->assertSame( '0', $rules['booking_cost'] );
			$this->assertSame( '90.5', $rules['nightly_rate'] );
			$this->assertSame(
				array(
					'type'     => 'months',
					'from'     => '6',
					'to'       => '8',
					'modifier' => '+',
					'cost'     => '15.50',
					'priority' => 20,
				),
				$rules['rate_rules'][0]
			);
			$this->assertSame(
				array(
					'id'           => $resource_id,
					'base_cost'    => '5',
					'nightly_rate' => '0',
				),
				$rules['resources'][0]
			);
			$deny_product_edit = static function ( $caps, $cap, $user_id, $args ) use ( $inheriting ) {
				return 'edit_post' === $cap && ( $args[0] ?? 0 ) === $inheriting->get_id() ? array( 'do_not_allow' ) : $caps;
			};
			add_filter( 'map_meta_cap', $deny_product_edit, 10, 4 );
			try {
				$this->assertNull( $this->request( 'GET', $inherited_route )->get_data()['accommodation_stay_rules'] );
			} finally {
				remove_filter( 'map_meta_cap', $deny_product_edit, 10 );
			}

			$this->assertSame( 400, $this->request( 'PUT', $setting, array( 'value' => '25:00' ) )->get_status() );
			$case_variant = str_replace( '/settings/', '/Settings/', $setting );
			$this->assertSame( 400, $this->request( 'PUT', $case_variant, array( 'value' => array( '18:00' ) ) )->get_status() );
			$batch = array(
				'update' => array(
					array(
						'id'    => 'check_in',
						'value' => array( '13:00' ),
					),
				),
			);
			$this->assertSame( 400, $this->request( 'POST', '/wc/v3/settings/accommodation-bookings/batch', $batch )->get_status() );
			$this->assertSame( '15:30', get_option( $option )['check_in'] );
			$slots = $this->request(
				'GET',
				'/wc-bookings/v1/products/slots',
				array(
					'product_ids' => (string) $inheriting->get_id(),
					'min_date'    => gmdate( 'Y-m-d', strtotime( '+30 days' ) ),
					'max_date'    => gmdate( 'Y-m-d', strtotime( '+37 days' ) ),
				)
			);
			$this->assertSame( 200, $slots->get_status() );
			$registered  = WC_Bookings_Cache::get( 'booking_slots_transient_keys' );
			$legacy_keys = preg_grep( '/^booking_slots_/', $registered[ $inheriting->get_id() ] ?? array() );
			$this->assertCount( 1, $legacy_keys );
			$cached_slots = reset( $legacy_keys );
			$slot_data    = WC_Bookings_Cache::get( $cached_slots );
			$this->assertIsArray( $slot_data );
			$this->assertSame( 200, $this->request( 'PUT', $setting, array( 'value' => '15:30' ) )->get_status() );
			$this->assertSame( $slot_data, WC_Bookings_Cache::get( $cached_slots ) );
			$this->assertSame( 200, $this->request( 'PUT', $setting, array( 'value' => '16:00' ) )->get_status() );
			$this->assertFalse( WC_Bookings_Cache::get( $cached_slots ) );
			$updated = $this->request( 'GET', $inherited_route, array( 'context' => 'edit' ) )->get_data()['accommodation_stay_rules'];
			$this->assertSame( '16:00', $updated['check_in'] );
			$local = $this->request( 'GET', $override_route, array( 'context' => 'edit' ) )->get_data()['accommodation_stay_rules'];
			$this->assertSame( '20:00', $local['check_in'] );
			$this->assertSame( 'product_filter', $local['check_in_source'] );
			update_option( $option, 'malformed' );
			$this->assertSame( 409, $this->request( 'PUT', $setting, array( 'value' => '16:00' ) )->get_status() );
			$this->assertSame( 'malformed', get_option( $option ) );
		} finally {
			remove_filter( 'woocommerce_accommodation_booking_get_check_times', $with_filter, 10 );
		}
	}

	/**
	 * Dispatch a native REST request.
	 *
	 * @param string $method HTTP method.
	 * @param string $route REST path.
	 * @param array  $params Input parameters.
	 * @return WP_REST_Response
	 */
	private function request( $method, $route, $params = array() ) {
		$request = new WP_REST_Request( $method, $route );
		if ( 'GET' === $method ) {
			$request->set_query_params( $params );
		} else {
			$request->set_body_params( $params );
		}
		return rest_do_request( $request );
	}
}

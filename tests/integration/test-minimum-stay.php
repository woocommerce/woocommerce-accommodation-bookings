<?php
/**
 * Reviewed minimum-night changes with the real booking product and checkout policy.
 *
 * @package WooCommerceAccommodationBookings\Tests
 */

/**
 * Exercise the review and commit paths using persisted rooms.
 *
 * @version x.x.x
 */
class Accommodation_Minimum_Stay_Test extends WP_UnitTestCase {
	/** Preview, deny, commit and check the same dates through the storefront quote. A saved zero can be reviewed, but a new minimum must be positive. */
	public function test_minimum_stay_approval() {
		$product = accommodation_test_room();
		$id      = $product->get_id();
		$preview = wp_get_ability( 'woocommerce-accommodation-bookings/preview-minimum-stay' );
		$apply   = wp_get_ability( 'woocommerce-accommodation-bookings/apply-minimum-stay' );
		$input   = array(
			'product_id' => $id,
			'min_nights' => 3,
			'arrival'    => gmdate( 'Y-m-d', strtotime( '+12 days' ) ),
		);
		$times   = get_option( 'woocommerce_accommodation_bookings_times_settings' );
		$count   = wp_count_posts( 'wc_booking' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'customer' ) ) );
		$this->assertWPError( $preview->execute( $input ) );
		$editor = self::factory()->user->create( array( 'role' => 'shop_manager' ) );
		wp_set_current_user( $editor );
		$this->assertWPError( $preview->execute( array( 'min_nights' => 0 ) + $input ) );
		$zero = accommodation_test_room( array( 'min_duration' => 0 ) );
		$this->assertSame( 0, $preview->execute( array( 'product_id' => $zero->get_id() ) + $input )['saved'] );
		$review = $preview->execute( $input );
		$this->assertNotWPError( $review );
		$this->assertSame( 1, $review['saved'] );
		$this->assertSame( 3, $review['proposed'] );
		$this->assertSame( 100.0, $review['catalog_price']['before'] );
		$this->assertSame( 300.0, $review['catalog_price']['after'] );
		$this->assertSame( array( 2, 3, 4 ), array_column( $review['stays'], 'nights' ) );
		$this->assertTrue( $review['stays'][0]['before']['sellable'] );
		$this->assertFalse( $review['stays'][0]['after']['sellable'] );
		$this->assertTrue( $review['stays'][1]['after']['sellable'] );
		$this->assertSame( 300.0, $review['stays'][1]['after']['quote'] );
		$this->assertSame( 400.0, $review['stays'][2]['after']['quote'] );
		$this->assertSame( 1, (int) get_post_meta( $id, '_wc_booking_min_duration', true ) );
		$this->assertSame( 'ability_invalid_input', $apply->execute( $input )->get_error_code() );
		$input['version'] = $review['version'];
		wp_set_current_user( 0 );
		$this->assertWPError( $apply->execute( $input ) );
		wp_set_current_user( $editor );
		$this->assertSame( 'woocommerce_accommodation_stay_conflict', $apply->execute( array( 'min_nights' => 2 ) + $input )->get_error_code() );
		$receipt = $apply->execute( $input );
		$this->assertNotWPError( $receipt );
		$this->assertSame( $review['stays'][1]['after'], $receipt['boundary'] );
		$this->assertSame( 3, $receipt['rules']['min_nights'] );
		$this->assertSame( $review['catalog_price']['after'], (float) wc_get_product( $id )->get_price( 'edit' ) );
		$updated = wc_get_product( $id );
		$this->assertSame( 3, (int) $updated->get_min_duration( 'edit' ) );
		$this->assertSame( 3, $updated->get_effective_stay_rules()['min_nights'] );
		$this->assertSame( $product->get_block_cost(), $updated->get_block_cost() );
		$this->assertSame( $times, get_option( 'woocommerce_accommodation_bookings_times_settings' ) );
		$this->assertEquals( $count, wp_count_posts( 'wc_booking' ) );
		$quote = wp_get_ability( 'woocommerce-accommodation-bookings/explain-stay-quote' );
		$stay  = array(
			'product_id' => $id,
			'arrival'    => $input['arrival'],
			'departure'  => $review['stays'][0]['departure'],
		);
		$this->assertWPError( $quote->execute( $stay ) );
		$stay['departure'] = $review['stays'][1]['departure'];
		$this->assertSame( $review['stays'][1]['after']['quote'], $quote->execute( $stay )['total'] );
	}

	/** A filtered minimum is not editable. Effective check-in times remain read-only. */
	public function test_minimum_stay_filters() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );
		$product = accommodation_test_room();
		$input   = array(
			'product_id' => $product->get_id(),
			'min_nights' => 3,
			'arrival'    => gmdate( 'Y-m-d', strtotime( '+12 days' ) ),
		);
		$preview = wp_get_ability( 'woocommerce-accommodation-bookings/preview-minimum-stay' );
		$time    = static function ( $value, $type ) {
			return 'in' === $type ? '16:15' : $value;
		};
		$minimum = static fn() => 5;
		add_filter( 'woocommerce_accommodation_booking_get_check_times', $time, 10, 2 );
		try {
			$review = $preview->execute( $input );
			$this->assertNotWPError( $review );
			$this->assertSame( 'product_filter', $review['rules']['check_in_source'] );
			$this->assertSame( '16:15', $review['rules']['check_in'] );
			add_filter( 'woocommerce_product_get_min_duration', $minimum );
			$this->assertSame( 'woocommerce_accommodation_stay_filtered', $preview->execute( $input )->get_error_code() );
			$this->assertSame( 1, (int) get_post_meta( $product->get_id(), '_wc_booking_min_duration', true ) );
		} finally {
			remove_filter( 'woocommerce_product_get_min_duration', $minimum );
			remove_filter( 'woocommerce_accommodation_booking_get_check_times', $time );
		}

		$invalid_data = static fn() => new WP_Error( 'invalid_booking' );
		add_filter( 'woocommerce_booking_form_get_posted_data', $invalid_data, 99 );
		try {
			$review = $preview->execute( $input );
			$this->assertNotWPError( $review );
			$this->assertSame( array_fill( 0, 6, false ), array_merge( array_column( array_column( $review['stays'], 'before' ), 'sellable' ), array_column( array_column( $review['stays'], 'after' ), 'sellable' ) ) );
		} finally {
			remove_filter( 'woocommerce_booking_form_get_posted_data', $invalid_data, 99 );
		}
	}

	/** The checkout quote must include the approved number of guests. */
	public function test_minimum_stay_guests() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );
		$product = accommodation_test_room(
			array(
				'has_persons'                => true,
				'min_persons'                => 1,
				'max_persons'                => 5,
				'has_person_cost_multiplier' => true,
			)
		);
		$input   = array(
			'product_id' => $product->get_id(),
			'min_nights' => 2,
			'arrival'    => gmdate( 'Y-m-d', strtotime( '+12 days' ) ),
			'persons'    => array( 0 => 2 ),
		);
		$preview = wp_get_ability( 'woocommerce-accommodation-bookings/preview-minimum-stay' );
		$apply   = wp_get_ability( 'woocommerce-accommodation-bookings/apply-minimum-stay' );
		$review  = $preview->execute( $input );
		$this->assertNotWPError( $review );
		$this->assertSame( 400.0, $review['stays'][1]['after']['quote'] );
		$input['version'] = $review['version'];
		$input['persons'] = array( 0 => 1 );
		$this->assertSame( 'woocommerce_accommodation_stay_conflict', $apply->execute( $input )->get_error_code() );
		$this->assertSame( 1, (int) get_post_meta( $product->get_id(), '_wc_booking_min_duration', true ) );
		$typed  = accommodation_test_room(
			array(
				'has_persons'      => true,
				'has_person_types' => true,
				'min_persons'      => 0,
				'max_persons'      => 4,
			)
		);
		$person = new WC_Product_Booking_Person_Type();
		$person->set_parent_id( $typed->get_id() );
		$person->set_name( 'Adult' );
		$person->save();
		$second = new WC_Product_Booking_Person_Type();
		$second->set_parent_id( $typed->get_id() );
		$second->set_name( 'Child' );
		$second->save();
		unset( $input['version'] );
		$input['product_id'] = $typed->get_id();
		// Bookings ignores an untyped count for a room with guest types.
		$this->assertSame( array( false, false, false ), array_column( array_column( $preview->execute( $input )['stays'], 'after' ), 'sellable' ) );
		$input['persons'] = array(
			$person->get_id() => 2,
			$second->get_id() => 1,
		);
		$review           = $preview->execute( $input );
		$this->assertNotWPError( $review );
		$input['version'] = $review['version'];
		$input['persons'] = array_reverse( $input['persons'], true );
		$this->assertNotWPError( $apply->execute( $input ) );
	}

	/** Reprice, change defaults or book the selected resource between review and save. */
	public function test_minimum_stay_conflicts() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );
		$resource = self::factory()->post->create(
			array(
				'post_type'   => 'bookable_resource',
				'post_status' => 'publish',
			)
		);
		$product  = accommodation_test_room(
			array(
				'has_resources'        => true,
				'resources_assignment' => 'customer',
				'resource_ids'         => array( $resource ),
			)
		);
		$input    = array(
			'product_id'  => $product->get_id(),
			'min_nights'  => 2,
			'arrival'     => gmdate( 'Y-m-d', strtotime( '+10 days' ) ),
			'resource_id' => $resource,
		);
		$preview  = wp_get_ability( 'woocommerce-accommodation-bookings/preview-minimum-stay' );
		$apply    = wp_get_ability( 'woocommerce-accommodation-bookings/apply-minimum-stay' );
		$auto     = accommodation_test_room(
			array(
				'has_resources'        => true,
				'resources_assignment' => 'automatic',
				'resource_ids'         => array( $resource ),
			)
		);
		$this->assertSame( 'woocommerce_accommodation_stay_resource', $preview->execute( array( 'product_id' => $auto->get_id() ) + $input )->get_error_code() );
		$review = $preview->execute( $input );
		$this->assertNotWPError( $review );
		update_option(
			'woocommerce_accommodation_bookings_times_settings',
			array(
				'check_in'  => '15:30',
				'check_out' => '10:15',
			)
		);
		$this->assertSame( 'woocommerce_accommodation_stay_conflict', $apply->execute( $input + array( 'version' => $review['version'] ) )->get_error_code() );
		$review = $preview->execute( $input );
		$product->set_block_cost( 125 );
		$product->save();
		$this->assertSame( 'woocommerce_accommodation_stay_conflict', $apply->execute( $input + array( 'version' => $review['version'] ) )->get_error_code() );
		$review = $preview->execute( $input );
		$this->assertTrue( $review['stays'][1]['after']['sellable'] );
		$booking = new WC_Booking();
		$booking->set_product_id( $product->get_id() );
		$booking->set_resource_id( $resource );
		$booking->set_start( strtotime( $input['arrival'] . ' 15:30' ) );
		$booking->set_end( strtotime( $review['stays'][1]['departure'] . ' 10:15' ) );
		$booking->set_status( 'confirmed' );
		$booking->save();
		$this->assertSame( 'woocommerce_accommodation_stay_conflict', $apply->execute( $input + array( 'version' => $review['version'] ) )->get_error_code() );
		$this->assertSame( 1, (int) wc_get_product( $product->get_id() )->get_min_duration( 'edit' ) );
		$this->assertSame( 'confirmed', ( new WC_Booking( $booking->get_id() ) )->get_status() );
		$this->assertSame( array( $resource ), array_map( 'intval', wc_get_product( $product->get_id() )->get_resource_ids() ) );
	}

	/** Two portfolio pages equal the single previews, refuse another scope, edited totals or an edited property, and change nothing. */
	public function test_portfolio_preview() {
		global $wpdb;
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );
		$ids      = array();
		$settings = array( array(), array( 'min_duration' => 3 ), array( 'status' => 'draft' ), array(), array(), array( 'block_cost' => 150 ) );
		foreach ( $settings as $props ) {
			$ids[] = accommodation_test_room( $props )->get_id();
		}
		// Date the first room's last save in the past, so a save between pages changes it within the same second.
		$wpdb->update( $wpdb->posts, array( 'post_modified_gmt' => '2020-01-01 00:00:00' ), array( 'ID' => $ids[0] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		clean_post_cache( $ids[0] );
		$input     = array(
			'properties' => array_map( static fn( $id ) => array( 'product_id' => $id ), array_reverse( $ids ) ),
			'from'       => gmdate( 'Y-m-d', strtotime( '+12 days' ) ),
			'to'         => gmdate( 'Y-m-d', strtotime( '+13 days' ) ),
			'min_nights' => 3,
		);
		$portfolio = wp_get_ability( 'woocommerce-accommodation-bookings/preview-portfolio-minimum-stay' );
		$preview   = wp_get_ability( 'woocommerce-accommodation-bookings/preview-minimum-stay' );
		// A merchant override on one room, and a rate that depends on the room's minimum on another.
		$minimum = static fn( $value, $product ) => $ids[4] === $product->get_id() ? 2 : $value;
		$cost    = static function ( $value, $product, $data ) use ( $ids ) {
			if ( $ids[5] !== $product->get_id() || $product->get_min_duration() < 3 ) {
				return $value;
			}
			return 4 === (int) $data['_duration'] ? 'closed' : $value + 10;
		};
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Compare every stored row, uncached.
		$state = static fn() => array( $wpdb->get_results( "SELECT * FROM {$wpdb->posts} ORDER BY ID" ), $wpdb->get_results( "SELECT * FROM {$wpdb->postmeta} ORDER BY meta_id" ), get_option( 'woocommerce_accommodation_bookings_times_settings' ) );
		add_filter( 'woocommerce_product_get_min_duration', $minimum, 10, 2 );
		add_filter( 'woocommerce_bookings_calculated_booking_cost', $cost, 10, 3 );
		try {
			$saved  = $state();
			$first  = $portfolio->execute( $input );
			$second = $portfolio->execute( array( 'cursor' => $first['next_cursor'] ) + $input );
			$this->assertSame( $second, $portfolio->execute( array( 'cursor' => $first['next_cursor'] ) + $input ) );
			$this->assertSame( $first, $portfolio->execute( $input ) );
			$this->assertEquals( $saved, $state() );
			$this->assertSame( array( 1, 2, false, 2, 2, false ), array( $first['page'], $first['pages'], $first['complete'], $second['page'], $second['pages'], $second['complete'] ) );
			$this->assertNull( $second['next_cursor'] );
			$this->assertSame(
				array(
					'affected'    => 3,
					'unchanged'   => 1,
					'unavailable' => 2,
					'unexplained' => 1,
				),
				$second['totals']
			);
			$results = array_merge( $first['results'], $second['results'] );
			$this->assertSame( $ids, array_column( $results, 'product_id' ) );
			$this->assertSame( array( 'affected', 'unchanged', 'unavailable', 'affected', 'unavailable', 'affected' ), array_column( $results, 'status' ) );
			$this->assertSame( array( 'woocommerce_accommodation_stay_ineligible', 'woocommerce_accommodation_stay_filtered' ), array( $results[2]['code'], $results[4]['code'] ) );
			$this->assertSame( array( 450.0, 460.0 ), array( $results[5]['price_changes'][0]['before'], $results[5]['price_changes'][0]['after'] ) );
			$this->assertSame( array( 4, false ), array( $results[5]['unexplained'][0]['nights'], $results[5]['unexplained'][0]['after']['sellable'] ) );
			foreach ( $results as $row ) {
				$changed = array();
				foreach ( array( $input['from'], $input['to'] ) as $arrival ) {
					$single = $preview->execute(
						array(
							'product_id' => $row['product_id'],
							'min_nights' => 3,
						) + compact( 'arrival' )
					);
					if ( is_wp_error( $single ) ) {
						$this->assertSame( $single->get_error_code(), $row['code'] );
						continue;
					}
					$this->assertSame( $single['catalog_price'], $row['catalog_price'] );
					foreach ( $single['stays'] as $stay ) {
						if ( $stay['before'] !== $stay['after'] ) {
							$changed[] = array_intersect_key( $stay, array_flip( array( 'arrival', 'departure', 'nights' ) ) );
						}
					}
				}
				$listed = array();
				foreach ( array( 'lost', 'gained', 'price_changes', 'unexplained' ) as $list ) {
					foreach ( $row[ $list ] ?? array() as $entry ) {
						$listed[] = array_intersect_key( $entry, array_flip( array( 'arrival', 'departure', 'nights' ) ) );
					}
				}
				sort( $changed );
				sort( $listed );
				$this->assertSame( $changed, $listed );
			}
			$this->assertSame( array( 2, 2 ), array_column( $results[0]['lost'], 'nights' ) );
			$scope_changed = 'woocommerce_accommodation_portfolio_scope_changed';
			$this->assertSame(
				$scope_changed,
				$portfolio->execute(
					array(
						'properties' => array_slice( $input['properties'], 1 ),
						'cursor'     => $first['next_cursor'],
					) + $input
				)->get_error_code()
			);
			$this->assertSame( $scope_changed, $portfolio->execute( array( 'cursor' => preg_replace( '/^2\.\d+/', '2.0', $first['next_cursor'] ) ) + $input )->get_error_code() );
		} finally {
			remove_filter( 'woocommerce_bookings_calculated_booking_cost', $cost );
			remove_filter( 'woocommerce_product_get_min_duration', $minimum );
		}

		// Saving a counted property between pages changes the scope. A fully previewed scope is complete.
		$room = wc_get_product( $ids[0] );
		$room->set_max_duration( 10 );
		$room->save();
		$this->assertSame( $scope_changed, $portfolio->execute( array( 'cursor' => $first['next_cursor'] ) + $input )->get_error_code() );
		$this->assertTrue( $portfolio->execute( array( 'properties' => array( array( 'product_id' => $ids[0] ), array( 'product_id' => $ids[1] ) ) ) + $input )['complete'] );

		// A filtered preview missing a sampled stay, a stay's quotes or the catalog prices is unavailable, not unchanged.
		$drop    = static fn( $result ) => array( 'stays' => array_slice( $result['stays'], 1 ) ) + $result;
		$blank   = static fn( $result ) => array( 'stays' => array_map( static fn( $stay ) => array( 'before' => array() ) + $stay, $result['stays'] ) ) + $result;
		$catalog = static fn( $result ) => array( 'catalog_price' => array() ) + $result;
		foreach ( array( $drop, $blank, $catalog ) as $tamper ) {
			$partial = static fn( $result, $name ) => 'woocommerce-accommodation-bookings/preview-minimum-stay' === $name && is_array( $result ) ? $tamper( $result ) : $result;
			add_filter( 'wp_ability_execute_result', $partial, 10, 2 );
			try {
				$result = $portfolio->execute( array( 'properties' => array( array( 'product_id' => $ids[3] ) ) ) + $input );
			} finally {
				remove_filter( 'wp_ability_execute_result', $partial );
			}
			$this->assertSame( array( 'unavailable', 'ability_invalid_output', false ), array( $result['results'][0]['status'], $result['results'][0]['code'] ?? null, $result['complete'] ) );
		}

		// Access is checked for each property.
		$owner = self::factory()->user->create( array( 'role' => 'customer' ) );
		wp_set_current_user( $owner );
		$this->assertWPError( $portfolio->execute( $input ) );
		$user = wp_get_current_user();
		$user->add_cap( 'edit_products' );
		$user->add_cap( 'edit_published_products' );
		$own    = accommodation_test_room()->get_id();
		$result = $portfolio->execute( array( 'properties' => array( array( 'product_id' => $own ), array( 'product_id' => $ids[0] ) ) ) + $input );
		$this->assertSame( array( 'unavailable', 'affected' ), array_column( $result['results'], 'status' ) );
		$this->assertSame( 'ability_invalid_permissions', $result['results'][0]['code'] );
	}

	/**
	 * Meta keys another request writes, and whether the apply must be refused.
	 *
	 * @return array<string,array{0:string,1:bool}>
	 */
	public function concurrent_writes() {
		return array(
			'max date' => array( '_wc_booking_max_date', false ),
			'rate'     => array( '_wc_booking_block_cost', true ),
			'minimum'  => array( '_wc_booking_min_duration', true ),
			'maximum'  => array( '_wc_booking_max_duration', true ),
		);
	}

	/**
	 * Another request's saved edits survive the apply. A changed minimum or rate, or a maximum below the new minimum, is a conflict.
	 *
	 * @dataProvider concurrent_writes
	 * @param string $key      Meta key the other request writes.
	 * @param bool   $conflict Whether the apply is refused.
	 */
	public function test_minimum_stay_concurrent_write( $key, $conflict ) {
		global $wpdb;
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );
		$id     = accommodation_test_room()->get_id();
		$input  = array(
			'product_id' => $id,
			'min_nights' => 3,
			'arrival'    => gmdate( 'Y-m-d', strtotime( '+12 days' ) ),
		);
		$review = wp_get_ability( 'woocommerce-accommodation-bookings/preview-minimum-stay' )->execute( $input );
		$this->assertNotWPError( $review );
		// Write as another request would, leaving this request's meta cache as it was.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery
		$wpdb->update(
			$wpdb->postmeta,
			array( 'meta_value' => 2 ),
			array(
				'post_id'  => $id,
				'meta_key' => $key,
			)
		);
		// phpcs:enable
		$result = wp_get_ability( 'woocommerce-accommodation-bookings/apply-minimum-stay' )->execute( $input + array( 'version' => $review['version'] ) );
		clean_post_cache( $id );
		$this->assertSame( $conflict ? 'woocommerce_accommodation_stay_conflict' : '', is_wp_error( $result ) ? $result->get_error_code() : '' );
		$this->assertSame( '2', get_post_meta( $id, $key, true ) );
		$this->assertSame( $conflict ? ( '_wc_booking_min_duration' === $key ? 2 : 1 ) : 3, (int) get_post_meta( $id, '_wc_booking_min_duration', true ) );
	}
}

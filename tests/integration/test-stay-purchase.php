<?php
/**
 * A stay from its quote to the paid booking.
 *
 * @package WooCommerceAccommodationBookings\Tests
 */

/**
 * The quote, the cart, the order and the booking agree on one stay, or the guest is told that it is gone.
 *
 * @version x.x.x
 */
class Accommodation_Stay_Purchase_Test extends WP_UnitTestCase {
	/**
	 * Session of the test run, put back after each test.
	 *
	 * @var WC_Session|null
	 */
	private $session;

	// phpcs:disable Squiz.Commenting.FunctionComment -- PHPUnit method names describe the contract under test.
	public function set_up() {
		parent::set_up();
		$this->forget_order_locks();
		// Checkout refuses a session whose stored data changed since it was loaded, as the rollback between tests does.
		$this->session = WC()->session;
		if ( ! WC()->cart ) {
			wc_load_cart();
		}
		WC()->session = new WC_Session_Handler();
		WC()->session->init();
		WC()->cart->empty_cart();
		add_filter( 'woocommerce_store_api_disable_nonce_check', '__return_true' );
	}

	public function tear_down() {
		WC()->cart->empty_cart();
		WC()->session = $this->session;
		$this->forget_order_locks();
		parent::tear_down();
	}

	/** Three nights with a clock change or a new year in the middle: time zone, middle night, check-in and check-out time. */
	public static function stays() {
		$year = (int) gmdate( 'Y' ) + 1;
		return array(
			'clocks go forward'    => array( 'Europe/Berlin', "last sunday of march $year", '14:00', '11:00' ),
			'clocks go back'       => array( 'Europe/Berlin', "last sunday of october $year", '14:00', '11:00' ),
			'new year, behind UTC' => array( 'America/New_York', "$year-12-31", '12:00', '12:00' ),
			'evening check-out'    => array( 'Pacific/Auckland', "$year-07-10", '10:00', '18:00' ),
		);
	}

	/**
	 * The guest pays the quoted price and gets the quoted nights.
	 *
	 * @dataProvider stays
	 */
	public function test_quoted_stay_is_bought_as_quoted( $timezone, $middle_night, $check_in, $check_out ) {
		update_option( 'timezone_string', $timezone );
		$this->set_times( $check_in, $check_out );
		$middle    = new DateTimeImmutable( $middle_night );
		$arrival   = $middle->modify( '-1 day' )->format( 'Y-m-d' );
		$departure = $middle->modify( '+2 days' )->format( 'Y-m-d' );
		$product   = accommodation_test_room(
			array(
				'pricing' => array(
					array(
						'type'          => 'custom',
						'from'          => $middle->format( 'Y-m-d' ),
						'to'            => $middle->format( 'Y-m-d' ),
						'modifier'      => 'plus',
						'cost'          => 50,
						'base_modifier' => 'plus',
						'base_cost'     => 0,
					),
				),
			)
		);

		$quote = $this->quote( $product, $arrival, $departure );
		$this->assertNotWPError( $quote );
		$this->assertSame( array( $arrival, $departure, 3 ), array( $quote['arrival'], $quote['departure'], $quote['nights'] ) );
		$this->assertSame( 350.0, (float) $quote['total'] );
		$nights = array( $arrival, $middle->format( 'Y-m-d' ), $middle->modify( '+1 day' )->format( 'Y-m-d' ) );
		$this->assertSame( $nights, array_column( $quote['charges'], 'date' ) );
		$this->assertSame( array( 100.0, 150.0, 100.0 ), array_map( 'floatval', array_column( $quote['charges'], 'rate' ) ) );

		$cart = $this->add_to_cart( $product, $arrival, $quote['nights'] );
		$this->assertSame( 201, $cart->get_status(), wp_json_encode( $cart->get_data() ) );
		$this->assertSame( '35000', $cart->get_data()['totals']->total_price );

		$checkout = $this->checkout();
		$this->assertSame( 200, $checkout->get_status(), wp_json_encode( $checkout->get_data() ) );
		$order = wc_get_order( $checkout->get_data()['order_id'] );
		$this->assertSame( 350.0, (float) $order->get_total() );

		$bookings = WC_Booking_Data_Store::get_booking_ids_from_order_id( $order->get_id() );
		$this->assertCount( 1, $bookings );
		// Cash on delivery is paid when the store completes the order.
		$order->update_status( 'completed' );
		$booking = new WC_Booking( current( $bookings ) );
		$this->assertSame( 'paid', $booking->get_status() );
		// Bookings stores the store's wall time as if it were UTC, so a clock change moves neither end.
		$this->assertSame( "$arrival $check_in", gmdate( 'Y-m-d H:i', $booking->get_start() ) );
		$this->assertSame( "$departure $check_out", gmdate( 'Y-m-d H:i', $booking->get_end() ) );
		$this->assertSame( 350.0, (float) $booking->get_cost() );
	}

	/** Other guests' stays that touch the quoted one, 10 to 13 May, without sharing a night. */
	public function test_guests_can_arrive_on_a_departure_day() {
		$this->set_times( '14:00', '11:00' );
		$product = accommodation_test_room();
		$year    = (int) gmdate( 'Y' ) + 1;
		$this->sell( $product, "$year-05-08", "$year-05-10" );
		$this->sell( $product, "$year-05-13", "$year-05-15" );

		$quote = $this->quote( $product, "$year-05-10", "$year-05-13" );
		$this->assertNotWPError( $quote );
		$this->assertSame( 300.0, (float) $quote['total'] );
		$this->assertSame( 201, $this->add_to_cart( $product, "$year-05-10", 3 )->get_status() );
		$this->assertSame( 200, $this->checkout()->get_status() );
	}

	/** The night of the quoted stay, 10 to 13 May, that another guest buys. */
	public static function sold_nights() {
		return array(
			'first night'  => array( 10 ),
			'middle night' => array( 11 ),
			'last night'   => array( 12 ),
		);
	}

	/**
	 * The guest learns of the conflict before anything is in the cart.
	 *
	 * @dataProvider sold_nights
	 */
	public function test_night_sold_after_the_quote_is_refused_by_the_cart( $day ) {
		$this->set_times( '14:00', '11:00' );
		$product = accommodation_test_room();
		$year    = (int) gmdate( 'Y' ) + 1;
		$this->assertSame( 3, $this->quote( $product, "$year-05-10", "$year-05-13" )['nights'] );

		$this->sell( $product, "$year-05-$day", "$year-05-" . ( $day + 1 ) );

		$cart = $this->add_to_cart( $product, "$year-05-10", 3 );
		$this->assertSame( 409, $cart->get_status() );
		$this->assertNotEmpty( $cart->get_data()['message'] );
		$this->assertTrue( WC()->cart->is_empty() );

		// A new quote names the night that is gone, and the guest can take another stay.
		$quote = $this->quote( $product, "$year-05-10", "$year-05-13" );
		$this->assertWPError( $quote );
		$this->assertStringContainsString( date_i18n( wc_bookings_date_format(), strtotime( "$year-05-$day" ) ), $quote->get_error_message() );
		$this->assertSame( 3, $this->quote( $product, "$year-05-13", "$year-05-16" )['nights'] );
		$this->assertSame( 201, $this->add_to_cart( $product, "$year-05-13", 3 )->get_status() );
	}

	/** The cart holds the room for a while; after that another guest can buy it. */
	public function test_night_sold_after_the_cart_hold_expired_is_refused_by_checkout() {
		$this->set_times( '14:00', '11:00' );
		$product = accommodation_test_room();
		$year    = (int) gmdate( 'Y' ) + 1;
		$this->assertSame( 201, $this->add_to_cart( $product, "$year-05-10", 3 )->get_status() );
		$held = current( WC()->cart->get_cart() )['booking']['_booking_id'];
		$this->assertWPError( $this->quote( $product, "$year-05-11", "$year-05-12" ), 'The room is held for the guest.' );
		// phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment, WordPress.NamingConventions.ValidHookName.UseUnderscores -- Bookings' scheduled event that ends the hold.
		do_action( 'wc-booking-remove-inactive-cart', $held );
		$this->assertSame( 1, $this->quote( $product, "$year-05-11", "$year-05-12" )['nights'], 'The hold is over.' );
		$sold = $this->sell( $product, "$year-05-11", "$year-05-12" );
		$this->assertWPError( $this->quote( $product, "$year-05-11", "$year-05-12" ), 'The other guest has the room.' );

		$checkout = $this->checkout();
		$this->assertGreaterThanOrEqual( 400, $checkout->get_status() );
		$this->assertStringContainsString( 'no longer available', $checkout->get_data()['message'] );
		$bookings = get_posts(
			array(
				'post_type'   => 'wc_booking',
				'post_status' => 'any',
				'fields'      => 'ids',
			)
		);
		$this->assertSame( array( $sold->get_id() ), $bookings );
	}

	private function set_times( $check_in, $check_out ) {
		update_option( 'woocommerce_accommodation_bookings_times_settings', compact( 'check_in', 'check_out' ) );
	}

	/** The merchant's quote. Everything else in these tests happens as a guest. */
	private function quote( $product, $arrival, $departure ) {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$product_id = $product->get_id();
		$quote      = wp_get_ability( 'woocommerce-accommodation-bookings/explain-stay-quote' )->execute( compact( 'product_id', 'arrival', 'departure' ) );
		wp_set_current_user( 0 );
		return $quote;
	}

	/** Another guest's paid stay. */
	private function sell( $product, $arrival, $departure ) {
		$booking = new WC_Booking();
		$booking->set_props(
			array(
				'product_id' => $product->get_id(),
				'start'      => strtotime( "$arrival 14:00" ),
				'end'        => strtotime( "$departure 11:00" ),
				'status'     => 'paid',
			)
		);
		$booking->save();
		return $booking;
	}

	private function add_to_cart( $product, $arrival, $nights ) {
		if ( version_compare( WC_BOOKINGS_VERSION, '3.19.0', '<' ) ) {
			$this->markTestSkipped( 'The Store API cart of this Bookings version ignores the number of nights.' );
		}
		$request = new WP_REST_Request( 'POST', '/wc/store/v1/cart/add-item' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body(
			wp_json_encode(
				array(
					'id'                    => $product->get_id(),
					'quantity'              => 1,
					'booking_configuration' => array(
						'date'     => "$arrival 00:00:00",
						'duration' => $nights,
					),
				)
			)
		);
		return rest_do_request( $request );
	}

	private function checkout() {
		// The payment hook is registered on the first Store API request of the run, and the rollback between tests removes it.
		$legacy = Automattic\WooCommerce\StoreApi\StoreApi::container()->get( Automattic\WooCommerce\StoreApi\Legacy::class );
		if ( false === has_action( 'woocommerce_rest_checkout_process_payment_with_context', array( $legacy, 'process_legacy_payment' ) ) ) {
			$legacy->init();
		}
		WC()->payment_gateways()->payment_gateways()['cod']->enabled = 'yes';
		$address = array(
			'first_name' => 'Sam',
			'last_name'  => 'Guest',
			'address_1'  => '1 Main Street',
			'city'       => 'New York',
			'state'      => 'NY',
			'postcode'   => '10001',
			'country'    => 'US',
			'phone'      => '2125550100',
			'email'      => 'guest@example.org',
		);
		$request = new WP_REST_Request( 'POST', '/wc/store/v1/checkout' );
		$request->set_body_params(
			array(
				'billing_address'  => $address,
				'shipping_address' => $address,
				'payment_method'   => 'cod',
			)
		);
		return rest_do_request( $request );
	}

	/**
	 * Forget the orders that WooCommerce locked for checkout.
	 *
	 * It remembers them until the request ends, but the rollback between tests removes the locks from the database.
	 * Checkout would then refuse a new order that reuses the ID of an earlier one. Older WooCommerce has no such locks.
	 */
	private function forget_order_locks() {
		Closure::bind(
			static function () {
				if ( property_exists( self::class, 'order_locks' ) ) {
					self::$order_locks = array();
				}
			},
			null,
			Automattic\WooCommerce\StoreApi\Utilities\OrderController::class
		)();
	}
}

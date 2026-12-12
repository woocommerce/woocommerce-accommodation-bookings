<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WC_Product_Accommodation_Booking' ) && class_exists( 'WC_Product_Booking' ) ) :

	/**
	 * Class that creates our new accommodation booking product type
	 * Mostly inherited from WC_Product_Booking (code reuse!) but overrides a few methods
	 *
	 * @class   WC_Product_Accommodation_Booking
	 * @version x.x.x
	 */
	class WC_Product_Accommodation_Booking extends WC_Product_Booking {

		/**
		 * Minimum timestamp value for detecting v2 format timestamps.
		 * Timestamps below this (2001) are considered invalid for booking detection.
		 *
		 * @var int
		 */
		const MIN_TIMESTAMP = 1000000000;

		/**
		 * The type of product we're creating
		 *
		 * @var string
		 */
		public $product_type = 'accommodation-booking';

		/**
		 * The type of duration we're using
		 *
		 * @var string
		 */
		public $wc_booking_duration_type = 'customer';

		/**
		 * The unit of duration we're using
		 *
		 * @var string
		 */
		public $wc_booking_duration_unit = 'night';

		/**
		 * The duration of the booking
		 *
		 * @var integer
		 */
		public $wc_booking_duration = 1;

		/**
		 * Set up our new type and fill out some basic info
		 *
		 * WC_Product_Accommodation_Booking constructor.
		 *
		 * @param int|WC_Product|object $product Product to init.
		 */
		public function __construct( $product ) {
			$this->product_type = $this->get_type();
			parent::__construct( $product );

			$this->wc_booking_duration_type = 'customer';
			$this->wc_booking_duration_unit = 'night';
			$this->wc_booking_duration      = 1;
		}


		/**
		 * Get resource by ID.
		 * Need to override this to return the proper resource class.
		 *
		 * @param  int $id
		 *
		 * @return WC_Product_Booking_Resource|false False when the resource is missing or not linked to the product.
		 */
		public function get_resource( $id ) {
			$resource = parent::get_resource( $id );

			if ( $resource ) {
				$resource = new WC_Product_Accommodation_Booking_Resource( $id, $this->get_id() );
			}

			return $resource;
		}

		/**
		 * Override product type
		 *
		 * @return string
		 */
		public function get_type() {
			return 'accommodation-booking';
		}

		/**
		 * Get resources objects.
		 *
		 * @return WC_Product_Accommodation_Booking_Resource[] Array of WC_Product_Accommodation_Booking_Resource objects.
		 */
		public function get_resources() {
			$product_resources = array();

			foreach ( $this->get_resource_ids() as $resource_id ) {
				$product_resources[] = new WC_Product_Accommodation_Booking_Resource( $resource_id, $this->get_id() );
			}

			return $product_resources;
		}

		/**
		 * Tells Bookings that this product type is a bookings addon.
		 *
		 * @return boolean
		 */
		public function is_bookings_addon() {
			return true;
		}

		/**
		 * Human readable version of the addon title
		 *
		 * @return string
		 */
		public function bookings_addon_title() {
			return __( 'Accommodation booking', 'woocommerce-accommodation-bookings' );
		}

		/**
		 * We want users to be able to select their range of dates
		 *
		 * @return boolean
		 */
		public function is_range_picker_enabled() {
			return apply_filters( 'woocommerce_accommodation_bookings_range_picker_enabled', true );
		}

		/**
		 * Customers define how many nights they want to stay. There is no concept
		 * of "fixed" durations for accommodations.
		 *
		 * @param  string $context
		 *
		 * @return string
		 */
		public function get_duration_type( $context = 'view' ) {
			return 'customer';
		}

		/**
		 * Our duration is nights instead of days
		 *
		 * @param  string $context
		 *
		 * @return string
		 */
		public function get_duration_unit( $context = 'view' ) {
			return 'night';
		}

		/**
		 * Costs can vary depending on rates (weekend rates, etc)
		 * In the future, addons like cots can also change cost.
		 *
		 * @return boolean
		 */
		public function has_additional_costs() {
			return true;
		}

		/**
		 * By default, rooms will be available.
		 *
		 * @return boolean
		 */
		public function get_default_availability() {
			return true;
		}

		/**
		 * Hotel rooms are a "virtual" product. No shipping is involved.
		 *
		 * @return boolean
		 */
		public function is_virtual() {
			return $this->get_prop( 'virtual' );
		}

		/**
		 * Get price HTML
		 *
		 * @param string $price
		 *
		 * @return string
		 */
		public function get_price_html( $price = '' ) {

			// If display cost is set - user wants that to be displayed
			$display_price = $this->get_display_cost();
			if ( ! $display_price ) {
				$tax_display_mode = get_option( 'woocommerce_tax_display_shop' );
				$display_price    = $tax_display_mode == 'incl' ? wc_get_price_including_tax(
					$this,
					array(
						'qty'   => 1,
						'price' => $this->get_price(),
					)
				) : wc_get_price_excluding_tax(
					$this,
					array(
						'qty'   => 1,
						'price' => $this->get_price(),
					)
				);
			}

			if ( $display_price ) {
				if ( $this->has_additional_costs() || $this->get_display_cost() ) {
					/* translators: %s: price */
					$price_html = sprintf( __( 'From %s per night', 'woocommerce-accommodation-bookings' ), wc_price( $display_price ) ) . $this->get_price_suffix();
				} else {
					$price_html = wc_price( $display_price ) . $this->get_price_suffix();
				}
			} elseif ( ! $this->has_additional_costs() ) {
				$price_html = __( 'Free', 'woocommerce-accommodation-bookings' );
			} else {
				$price_html = '';
			}
			return apply_filters( 'woocommerce_get_price_html', $price_html, $this );
		}

		/**
		 * Find available and booked blocks for specific resources (if any) and return them as array.
		 *
		 * @param  array   $blocks
		 * @param  integer $resource_id
		 * @param  integer $from The starting date for the set of blocks
		 * @param  integer $to
		 * @param  bool    $include_sold_out Whether to include sold-out blocks.
		 * @return array
		 */
		public function get_time_slots( $blocks, $resource_id = 0, $from = 0, $to = 0, $include_sold_out = false ) {
			$bookable_product = $this;

			// Equivalent v2/v3 selections share a cache; empty selections also need their own key.
			// The plugin version keeps slots cached by an earlier release, whose calculation may have changed, out of use.
			// The store times also distinguish slots cached before a settings change.
			$blocks          = $this->normalize_blocks_array( $blocks );
			$product_id      = $bookable_product->get_id();
			$store_times     = array( self::get_store_check_time( 'in' ), self::get_store_check_time( 'out' ) );
			$transient_name  = 'book_ts_' . md5( http_build_query( array( $product_id, $resource_id, $from, $to, wp_json_encode( array_keys( $blocks ) ), WC_ACCOMMODATION_BOOKINGS_VERSION, $store_times ) ) );
			$product_cache   = class_exists( 'WC_Bookings_Cache' ) && method_exists( 'WC_Bookings_Cache', 'get_product_cache' ) && method_exists( 'WC_Bookings_Cache', 'set_product_cache' );
			$available_slots = $product_cache ? WC_Bookings_Cache::get_product_cache( $transient_name, $product_id ) : get_transient( $transient_name );

			if ( false === $available_slots ) {
				$interval  = $bookable_product->get_min_duration();
				$intervals = array( $interval, 1 );

				list( $interval, $base_interval ) = $intervals;

				if ( version_compare( WC_BOOKINGS_VERSION, '1.15.0', '<' ) ) {
					$existing_bookings = WC_Bookings_Controller::get_all_existing_bookings( $bookable_product, $from, $to );
				} else {
					$existing_bookings = WC_Booking_Data_Store::get_all_existing_bookings( $bookable_product, $from, $to );
				}

				$booking_resource = $resource_id ? $bookable_product->get_resource( $resource_id ) : null;
				$available_slots  = array();
				$has_qty          = is_object( $booking_resource ) ? $booking_resource->has_qty() : false;
				$has_resources    = $bookable_product->has_resources();

				foreach ( $blocks as $block => $booked_slots ) {
					$check_in  = self::get_check_times( 'in', $product_id );
					$check_out = self::get_check_times( 'out', $product_id );
					// An empty time means none is set, and strtotime( '' ) is false. Match the booking form:
					// a stay starts at midnight and, without a check-out time, ends at the check-in time.
					$check_in  = empty( $check_in ) ? 'midnight' : $check_in;
					$check_out = empty( $check_out ) ? $check_in : $check_out;
					// Blocks for accommodation products are initially calculated as days but the actual time blocks are shifted by check in and checkout times.
					$block_start_time = strtotime( "{$check_in}", $block );
					$block_end_time   = strtotime( "{$check_out}", strtotime( '+1 days', $block ) );
					$resources        = array();
					$excluded         = array();

					// Figure out how much qty have, either based on combined resource quantity,
					// single resource, or just product.
					if ( $has_resources && ( ! $booking_resource instanceof WC_Product_Booking_Resource || ! $has_qty ) ) {
						$available_qty = 0;

						foreach ( $bookable_product->get_resources() as $resource ) {

							if ( ! $bookable_product->check_availability_rules_against_time( $block_start_time, $block_end_time, $resource->get_id() ) ) {
								$excluded[ $resource->get_id() ] = true;
								continue;
							}

							$qty                              = $resource->get_qty();
							$available_qty                   += $qty;
							$resources[ $resource->get_id() ] = $qty;
						}
					} elseif ( $has_resources && $has_qty ) {
						// Only include if it is available for this selection. We set this block to be bookable by default, unless some of the rules apply.
						if ( ! $bookable_product->check_availability_rules_against_time( $block_start_time, $block_end_time, $booking_resource->get_id() ) ) {
							continue;
						}

						$qty                                      = $booking_resource->get_qty();
						$available_qty                            = $qty;
						$resources[ $booking_resource->get_id() ] = $qty;
					} else {
						$available_qty = $bookable_product->get_qty();
						$resources[0]  = $bookable_product->get_qty();
					}

					$qty_booked_in_block = 0;

					foreach ( $existing_bookings as $existing_booking ) {
						// A booking on a resource left out above holds none of the counted places.
						if ( isset( $excluded[ $existing_booking->get_resource_id() ] ) ) {
							continue;
						}

						if ( $existing_booking->is_intersecting_block( $block_start_time, $block_end_time ) ) {
							$qty_to_add = $bookable_product->has_person_qty_multiplier() ? max( 1, array_sum( $existing_booking->get_persons() ) ) : 1;
							if ( $has_resources ) {
								if ( $existing_booking->get_resource_id() === absint( $resource_id ) ) {
									// Include the quantity to subtract if an existing booking matches the selected resource id
									$qty_booked_in_block      += $qty_to_add;
									$resources[ $resource_id ] = ( isset( $resources[ $resource_id ] ) ? $resources[ $resource_id ] : 0 ) - $qty_to_add;
								} elseif ( ( is_null( $booking_resource ) || ! $has_qty ) && $existing_booking->get_resource() ) {
									// Include the quantity to subtract if the resource is auto selected (null/resource id empty)
									// but the existing booking includes a resource
									$qty_booked_in_block                              += $qty_to_add;
									$resources[ $existing_booking->get_resource_id() ] = ( isset( $resources[ $existing_booking->get_resource_id() ] ) ? $resources[ $existing_booking->get_resource_id() ] : 0 ) - $qty_to_add;
								}
							} else {
								$qty_booked_in_block += $qty_to_add;
								$resources[0]        -= $qty_to_add;
							}
						}
					}

					$available_slots[ $block ] = array(
						'booked'    => $qty_booked_in_block,
						'available' => $available_qty - $qty_booked_in_block,
						'resources' => $resources,
					);
				}

				if ( $product_cache ) {
					WC_Bookings_Cache::set_product_cache( $transient_name, $available_slots, YEAR_IN_SECONDS, $product_id );
				} else {
					WC_Bookings_Cache::set( $transient_name, $available_slots, YEAR_IN_SECONDS );
				}
			}

			// Repair missing registry entries so cached slots can still be invalidated.
			if ( class_exists( 'WC_Bookings_Cache' ) && method_exists( 'WC_Bookings_Cache', 'register_booking_slots_transient' ) ) {
				WC_Bookings_Cache::register_booking_slots_transient( $product_id, $transient_name );
			} else {
				// Older Bookings versions lack the bounded registration helper.
				$registered_keys = array_filter( (array) get_transient( 'booking_slots_transient_keys' ) );
				$product_keys    = array_values( array_unique( array_filter( (array) ( $registered_keys[ $product_id ] ?? array() ), 'is_string' ) ) );

				if ( ! in_array( $transient_name, $product_keys, true ) ) {
					$product_keys[] = $transient_name;
					$slot_keys      = array_filter(
						$product_keys,
						function ( $key ) {
							return 0 === strpos( $key, 'book_ts_' );
						}
					);

					// Match Bookings: stop oversized legacy registries growing without draining them in one request.
					if ( count( $slot_keys ) > 256 ) {
						$evicted_key  = reset( $slot_keys );
						$product_keys = array_values( array_diff( $product_keys, array( $evicted_key ) ) );
						delete_transient( $evicted_key );
					}

					$registered_keys[ $product_id ] = $product_keys;
					set_transient( 'booking_slots_transient_keys', $registered_keys, YEAR_IN_SECONDS );
				}
			}

			return $available_slots;
		}


		/**
		 * Get an array of blocks within in a specified date range
		 *
		 * The WC_Product_Booking class does not account for 'nights' as a valid duration unit so it retrieves every minute of each day as a block,
		 * severely slowing down the load time of the page.
		 *
		 * @param int   $start_date     Range start timestamp.
		 * @param int   $end_date       Range end timestamp.
		 * @param array $intervals
		 * @param int   $resource_id
		 * @param array $booked
		 * @param bool  $get_past_times
		 *
		 * @return array
		 */
		public function get_blocks_in_range( $start_date, $end_date, $intervals = array(), $resource_id = 0, $booked = array(), $get_past_times = false ) {

			$blocks_in_range = $this->get_blocks_in_range_for_day( $start_date, $end_date, $resource_id, $booked );

			// WC Bookings 3.0.0+ returns an associative array [timestamp => booked_count].
			// array_unique() destroys this structure by re-indexing with numeric keys and removing duplicate values.
			// Only apply array_unique() for older versions that returned flat arrays.
			// This normalize method and the array_unique() can be removed in future once the minimum version of WC Bookings is 3.0.0 or higher.
			// See https://github.com/woocommerce/woocommerce-accommodation-bookings/issues/563.
			if ( defined( 'WC_BOOKINGS_VERSION' ) && version_compare( WC_BOOKINGS_VERSION, '3.0.0', '>=' ) ) {
				// Normalize format to handle both v2 (flat) and v3 (associative) formats gracefully.
				return $this->normalize_blocks_array( $blocks_in_range );
			}

			// For v2.x and earlier, apply array_unique() to remove duplicate timestamps from flat array.
			return array_unique( $blocks_in_range );
		}

		/**
		 * Normalize blocks array to handle both v2 (flat) and v3 (associative) formats.
		 * Automatically converts stale v2-format data from cached transients to v3 format.
		 *
		 * @param array $blocks Array of blocks (may be flat array from v2 or associative from v3).
		 * @return array Normalized associative array compatible with v3 format.
		 */
		private function normalize_blocks_array( $blocks ) {
			if ( empty( $blocks ) ) {
				return array();
			}

			// Check if this is a v2-format flat array (numeric keys, all values are timestamps).
			// v3 format has associative keys (timestamps) with booked counts as values.
			$first_key   = array_key_first( $blocks );
			$first_value = reset( $blocks );

			// Detect v2 format: keys are sequential array indices starting from 0, values are timestamps (large integers).
			// v3 format: keys are timestamps (large integers), values are booked counts (small integers).
			if ( is_numeric( $first_key ) && 0 === $first_key
				&& is_numeric( $first_value ) && $first_value > self::MIN_TIMESTAMP ) {
				// Convert v2 flat array to v3 associative format.
				// All dates from v2 are treated as available (booked_count = 0).
				$normalized = array();
				foreach ( $blocks as $timestamp ) {
					if ( is_numeric( $timestamp ) && $timestamp > self::MIN_TIMESTAMP ) {
						$normalized[ (int) $timestamp ] = 0;
					}
				}
				return $normalized;
			}

			// Already in v3 format, return as-is.
			return $blocks;
		}

		/**
		 * Get checkin and checkout times.
		 *
		 * @param string $type       The type, check_in or check_out.
		 * @param int    $product_id The product ID.
		 *
		 * @return string|false|null The time, either from options or default or from the filtered value.
		 *                           An empty string, false or null from the filter means no time.
		 */
		public static function get_check_times( $type, $product_id = 0 ) {
			$check_time = self::get_store_check_time( $type );

			/**
			 * Filter the check-in/out times for a specific product.
			 *
			 * @since 1.1.40
			 *
			 * @param string $check_time The check-in/out time stored in the database.
			 * @param string $type       The type, check_in or check_out.
			 * @param int    $product_id The product ID.
			 *
			 * @return string The filtered/original time.
			 */
			$filtered_time = apply_filters( 'woocommerce_accommodation_booking_get_check_times', $check_time, $type, (int) $product_id );

			// Bookings store the time as H:i; an empty time (also false or null, as before) means none is set.
			if ( '' === $filtered_time || false === $filtered_time || null === $filtered_time || ( is_string( $filtered_time ) && preg_match( '/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/D', $filtered_time ) ) ) {
				return $filtered_time;
			}

			return $check_time;
		}

		/**
		 * Read a check time before applying product filters.
		 *
		 * @internal
		 * @since 1.5.0
		 * @param string $type Time type, in or out.
		 * @return mixed Stored value or the Bookings default.
		 */
		public static function get_store_check_time( $type ) {
			$option = get_option( 'woocommerce_accommodation_bookings_times_settings' );
			return in_array( $type, array( 'in', 'out' ), true ) ? ( $option[ 'check_' . $type ] ?? '14:00' ) : '';
		}

		/**
		 * Read effective times and stay limits for this product.
		 *
		 * @internal
		 * @since 1.5.0
		 * @return array{check_in: string, check_out: string, min_nights: int, max_nights: int, check_in_source: string, check_out_source: string}
		 */
		public function get_effective_stay_rules() {
			$check_in      = self::get_check_times( 'in', $this->get_id() );
			$check_out     = self::get_check_times( 'out', $this->get_id() );
			$has_check_in  = is_string( $check_in ) && '' !== $check_in;
			$has_check_out = is_string( $check_out ) && '' !== $check_out;
			$check_in      = $has_check_in ? $check_in : '00:00';
			return array(
				'check_in'         => $check_in,
				'check_out'        => $has_check_out ? $check_out : $check_in,
				'min_nights'       => (int) $this->get_min_duration(),
				'max_nights'       => (int) $this->get_max_duration(),
				'check_in_source'  => $has_check_in ? 'store_time_with_product_filter' : 'start_of_day_fallback',
				'check_out_source' => $has_check_out ? 'store_time_with_product_filter' : 'check_in_fallback',
			);
		}

		/**
		 * Get duration.
		 *
		 * Duration unit is always one night.
		 *
		 * @param  string $context
		 * @return integer
		 */
		public function get_duration( $context = 'view' ) {
			return 1;
		}
	}

endif;

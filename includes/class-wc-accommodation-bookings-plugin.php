<?php
/**
 * This class is responsible for the plugin's initialization.
 *
 * @since 1.0.2
 * @package WooCommerce\AccommodationBookings
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WC Accommodation Bookings class
 *
 * @class   WC_Accommodation_Bookings_Plugin
 * @version x.x.x
 */
class WC_Accommodation_Bookings_Plugin {

	/**
	 * Public stay rules returned by the accommodation abilities.
	 *
	 * @internal
	 * @since x.x.x
	 * @var array<string,mixed>
	 */
	public const STAY_RULE_SCHEMA = array(
		'type'                 => 'object',
		'properties'           => array(
			'check_in'   => array( 'type' => 'string' ),
			'check_out'  => array( 'type' => 'string' ),
			'min_nights' => array( 'type' => 'integer' ),
			'max_nights' => array( 'type' => 'integer' ),
		),
		'required'             => array( 'check_in', 'check_out', 'min_nights', 'max_nights' ),
		'additionalProperties' => false,
	);

	/**
	 * Main plugin's file.
	 *
	 * @var string
	 */
	public $plugin_file;

	/**
	 * Plugin's version.
	 *
	 * @var string
	 */
	public $version;

	/**
	 * Dependencies check result.
	 *
	 * @var bool|WP_Error
	 */
	public $dependencies_check_result;

	/**
	 * Constructor.
	 *
	 * @param string $plugin_file Path to main plugin's file.
	 * @param string $version     Plugin's version.
	 */
	public function __construct( $plugin_file, $version ) {
		$this->plugin_file = $plugin_file;
		$this->version     = $version;

		// Declare compatibility with High-Performance Order Storage.
		add_action( 'before_woocommerce_init', array( $this, 'declare_hpos_compatibility' ) );
	}

	/**
	 * Declare compatibility with High-Performance Order Storage.
	 *
	 * @since 1.1.34
	 * @return void
	 */
	public function declare_hpos_compatibility() {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', $this->plugin_file, true );
		}
	}

	/**
	 * Run the plugin.
	 *
	 * @return void
	 */
	public function run() {
		$this->_define_constants();
		$this->_register_hooks();
	}

	/**
	 * Handles additional tasks when product is duplicated.
	 *
	 * @since 1.1.14
	 * @param  WC_Product $new_product Duplicated product.
	 * @param  WC_Product $product     Original product.
	 * @return void
	 */
	public function woocommerce_duplicate_product( $new_product, $product ) {
		if ( $product->is_type( 'accommodation-booking' ) ) {
			// Clone and re-save person types.
			foreach ( $product->get_person_types() as $person_type ) {
				$dupe_person_type = clone $person_type;
				$dupe_person_type->set_id( 0 );
				$dupe_person_type->set_parent_id( $new_product->get_id() );
				$dupe_person_type->save();
			}
		}
	}

	/**
	 * Define plugin's constants.
	 *
	 * @return void
	 */
	// phpcs:ignore
	private function _define_constants() {
		define( 'WC_ACCOMMODATION_BOOKINGS_INCLUDES_PATH', untrailingslashit( plugin_dir_path( $this->plugin_file ) ) . '/includes/' );
		define( 'WC_ACCOMMODATION_BOOKINGS_TEMPLATE_PATH', untrailingslashit( plugin_dir_path( $this->plugin_file ) ) . '/templates/' );
		define( 'WC_ACCOMMODATION_BOOKINGS_PLUGIN_URL', untrailingslashit( plugins_url( basename( plugin_dir_path( $this->plugin_file ) ), basename( $this->plugin_file ) ) ) );
		define( 'WC_ACCOMMODATION_BOOKINGS_MAIN_FILE', $this->plugin_file );
	}

	/**
	 * Register to hooks.
	 *
	 * @return void
	 */
	// phpcs:ignore
	private function _register_hooks() {
		register_activation_hook( $this->plugin_file, array( $this, 'check_dependencies' ) );
		add_action( 'plugins_loaded', array( $this, 'check_dependencies' ) );

		if ( is_wp_error( $this->check_dependencies() ) ) {
			return;
		}

		add_action( 'plugins_loaded', array( $this, 'includes' ), 20 );
		add_action( 'rest_api_init', array( $this, 'register_stay_rules_rest' ) );
		foreach ( array( 'add', 'update', 'delete' ) as $action ) {
			add_action( $action . '_option_woocommerce_accommodation_bookings_times_settings', array( $this, 'refresh_booking_slots' ), 10, 0 );
		}
		add_action( 'wp_abilities_api_init', array( $this, 'register_stay_rules_ability' ) );
		add_action( 'wp_abilities_api_init', array( $this, 'register_readiness_ability' ) );
		add_action( 'wp_abilities_api_init', array( $this, 'register_quote_ability' ) );
		add_action( 'wp_abilities_api_init', array( $this, 'register_minimum_stay_abilities' ) );
		add_filter( 'plugin_row_meta', array( $this, 'plugin_row_meta' ), 10, 2 );
		add_action( 'wp_enqueue_scripts', array( $this, 'frontend_assets' ) );
		add_filter( 'render_block_woocommerce/single-product', array( $this, 'add_product_type_class_to_block' ), 10, 2 );

		$rest_request = isset( $_SERVER['REQUEST_URI'] ) && false !== strpos( wp_unslash( $_SERVER['REQUEST_URI'] ), 'wp-json/wc-bookings' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		if ( is_admin() || $rest_request || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			add_action( 'init', array( $this, 'rest_admin_includes' ) );
		}

		if ( is_admin() ) {
			add_action( 'init', array( $this, 'admin_includes' ), 10 );
			add_action( 'woocommerce_product_duplicate', array( $this, 'woocommerce_duplicate_product' ), 10, 2 );
		}

		add_action( 'shutdown', array( $this, 'install' ) );
	}

	/**
	 * Expose accommodation settings through the WooCommerce REST API.
	 *
	 * @internal
	 * @since 1.5.0
	 * @return void
	 */
	public function register_stay_rules_rest() {
		require_once WC_ACCOMMODATION_BOOKINGS_INCLUDES_PATH . 'class-wc-accommodation-booking-stay-rest.php';
		WC_Accommodation_Booking_Stay_REST::register();
	}

	/**
	 * Expose readiness and stay diagnosis through the Abilities API.
	 *
	 * @since x.x.x
	 * @return void
	 */
	public function register_readiness_ability() {
		require_once WC_ACCOMMODATION_BOOKINGS_INCLUDES_PATH . 'class-wc-accommodation-booking-readiness-ability.php';
		WC_Accommodation_Booking_Readiness_Ability::register();
	}

	/**
	 * Expose nightly charges through the Abilities API.
	 *
	 * @since x.x.x
	 * @return void
	 */
	public function register_quote_ability() {
		require_once WC_ACCOMMODATION_BOOKINGS_INCLUDES_PATH . 'class-wc-accommodation-booking-quote-ability.php';
		WC_Accommodation_Booking_Quote_Ability::register();
	}

	/**
	 * Register minimum-stay previews and approvals.
	 *
	 * @since x.x.x
	 * @return void
	 */
	public function register_minimum_stay_abilities() {
		require_once WC_ACCOMMODATION_BOOKINGS_INCLUDES_PATH . 'class-wc-accommodation-minimum-stay.php';
		WC_Accommodation_Minimum_Stay::register();
	}

	/**
	 * Invalidate registered Bookings slot responses after a store time changes.
	 *
	 * @internal
	 * @since 1.5.0
	 * @return void
	 */
	public function refresh_booking_slots() {
		// The slot invalidation API exists in the minimum supported Bookings version.
		if ( class_exists( 'WC_Bookings_Cache' ) ) {
			WC_Bookings_Cache::delete_booking_slots_transient();
		}
	}

	/**
	 * Register the read-only accommodation settings ability.
	 *
	 * @since 1.5.0
	 * @return void
	 */
	public function register_stay_rules_ability() {
		wp_register_ability(
			'woocommerce-accommodation-bookings/get-stay-rules',
			array(
				'label'               => __( 'Get accommodation stay rules', 'woocommerce-accommodation-bookings' ),
				'description'         => __( 'Read check-in, check-out, and stay limits for one accommodation product.', 'woocommerce-accommodation-bookings' ),
				'category'            => 'woocommerce',
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'product_id' => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
					),
					'required'             => array( 'product_id' ),
					'additionalProperties' => false,
				),
				'output_schema'       => self::STAY_RULE_SCHEMA,
				'permission_callback' => static function ( $input ) {
					$product_id = is_array( $input ) ? ( $input['product_id'] ?? null ) : null;
					return is_numeric( $product_id ) && $product_id > 0 && current_user_can( 'edit_post', (int) $product_id );
				},
				'execute_callback'    => static function ( $input ) {
					$product_id = (int) $input['product_id'];
					$product    = wc_get_product( $product_id );
					if ( ! $product instanceof WC_Product_Accommodation_Booking ) {
						return new WP_Error( 'woocommerce_accommodation_product_not_found', __( 'Accommodation product not found.', 'woocommerce-accommodation-bookings' ), array( 'status' => 404 ) );
					}

					return array_intersect_key( $product->get_effective_stay_rules(), self::STAY_RULE_SCHEMA['properties'] );
				},
				'meta'                => array(
					'show_in_rest' => true,
					'mcp'          => array(
						'public' => true,
						'type'   => 'tool',
					),
					'annotations'  => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
				),
			)
		);
	}

	/**
	 * Check dependencies.
	 *
	 * @return bool|WP_Error Returns true if dependencies are satisfied. Otherwise error.
	 */
	public function check_dependencies() {
		if ( $this->dependencies_check_result ) {
			return $this->dependencies_check_result;
		}

		require_once WC_ACCOMMODATION_BOOKINGS_INCLUDES_PATH . 'class-wc-accommodation-dependencies.php';
		try {
			WC_Accommodation_Dependencies::check_dependencies();
			$this->dependencies_check_result = true;
		} catch ( Exception $e ) {
			$this->dependencies_check_result = new WP_Error( $e->getMessage(), '' );
			add_action( 'admin_notices', array( $this, 'dependency_notice' ) );
		}

		return $this->dependencies_check_result;
	}

	/**
	 * Admin notice when plugin is automatically deactivated.
	 *
	 * @deprecated 1.3.11 Use dependency_notice() instead.
	 * @return void
	 */
	public function deactivate_notice() {
		wc_deprecated_function( __METHOD__, '1.3.11', 'WC_Accommodation_Bookings_Plugin::dependency_notice' );
		$this->dependency_notice();
	}

	/**
	 * Admin notice when a required dependency is missing or outdated.
	 *
	 * @since 1.3.11
	 *
	 * @return void
	 */
	public function dependency_notice() {
		if ( is_wp_error( $this->dependencies_check_result ) ) {
			$message = esc_html__( 'Dependency check failed. Please make sure all dependencies are met.', 'woocommerce-accommodation-bookings' );
			switch ( $this->dependencies_check_result->get_error_code() ) {
				case 'BOOKINGS_NOT_ACTIVATED':
					$message = esc_html__( 'Accommodation Bookings requires WooCommerce Bookings plugin activated.', 'woocommerce-accommodation-bookings' );
					break;
				case 'BOOKINGS_VERSION_TOO_OLD':
					$message = esc_html__( 'Accommodation Bookings requires WooCommerce Bookings version 3.10+.', 'woocommerce-accommodation-bookings' );
					break;
				case 'PHP_VERSION_TOO_OLD':
					$message = esc_html__( 'Accommodation Bookings requires PHP version 7.4+.', 'woocommerce-accommodation-bookings' );
					break;
			}
			echo wp_kses_post(
				sprintf(
					'<div class="error">%s</div>',
					wpautop( $message )
				)
			);
		}
	}

	/**
	 * WooCommerce fallback notice.
	 *
	 * @since 1.2.1
	 * @return void
	 */
	public function missing_wc_notice() {
		/* translators: %s WC download URL link. */
		echo '<div class="error"><p><strong>' . sprintf( esc_html__( 'Accommodation Bookings requires WooCommerce to be installed and active. You can download %s here.', 'woocommerce-accommodation-bookings' ), '<a href="https://woocommerce.com/" target="_blank">WooCommerce</a>' ) . '</strong></p></div>';
	}

	/**
	 * Load Classes
	 *
	 * @return void
	 */
	public function includes() {
		include WC_ACCOMMODATION_BOOKINGS_INCLUDES_PATH . 'class-wc-product-accommodation-booking.php';
		include WC_ACCOMMODATION_BOOKINGS_INCLUDES_PATH . 'class-wc-product-accommodation-booking-resource.php';
		include WC_ACCOMMODATION_BOOKINGS_INCLUDES_PATH . 'class-wc-accommodation-booking.php';
		include WC_ACCOMMODATION_BOOKINGS_INCLUDES_PATH . 'class-wc-accommodation-booking-cart-manager.php';
		include WC_ACCOMMODATION_BOOKINGS_INCLUDES_PATH . 'class-wc-accommodation-booking-date-picker.php';
		include WC_ACCOMMODATION_BOOKINGS_INCLUDES_PATH . 'class-wc-accommodation-booking-product-tabs.php';
		include WC_ACCOMMODATION_BOOKINGS_INCLUDES_PATH . 'class-wc-accommodation-booking-order-manager.php';
		include WC_ACCOMMODATION_BOOKINGS_INCLUDES_PATH . 'integrations/class-wc-accommodation-booking-addons.php';
	}

	/**
	 * Include admin
	 *
	 * @return void
	 */
	public function admin_includes() {
		// Return if WooCommerce class not found.
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( $this, 'missing_wc_notice' ) );
			return;
		}

		include WC_ACCOMMODATION_BOOKINGS_INCLUDES_PATH . 'admin/class-wc-accommodation-booking-admin-panels.php';
		include WC_ACCOMMODATION_BOOKINGS_INCLUDES_PATH . 'admin/class-wc-accommodation-booking-admin-product-settings.php';
	}

	/**
	 * Include REST API and Admin functions' class.
	 *
	 * @return void
	 */
	public function rest_admin_includes() {
		// Return if WooCommerce class not found.
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( $this, 'missing_wc_notice' ) );
			return;
		}

		include WC_ACCOMMODATION_BOOKINGS_INCLUDES_PATH . 'admin/class-wc-accommodation-booking-rest-and-admin.php';
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			require_once WC_ACCOMMODATION_BOOKINGS_INCLUDES_PATH . 'class-wc-accommodation-bookings-cli.php';
			WC_Accommodation_Bookings_CLI::register();
		}
	}

	/**
	 * Frontend booking form scripts
	 *
	 * @return void
	 */
	public function frontend_assets() {
		$product = is_product() ? wc_get_product( get_the_ID() ) : $this->get_accommodation_product_from_block();

		if ( ! $product || 'accommodation-booking' !== $product->get_type() ) {
			return;
		}

		// wc-bookings-booking-form is registered lazily by Bookings Core inside
		// WC_Booking_Form::output() during template rendering, which fires after
		// wp_enqueue_scripts. Register the handle now so it's a valid dependency.
		if ( ! wp_script_is( 'wc-bookings-booking-form', 'registered' ) ) {
			wp_register_script(
				'wc-bookings-booking-form',
				WC_BOOKINGS_PLUGIN_URL . '/dist/frontend.js',
				wc_booking_get_script_dependencies( 'frontend', array( 'jquery-blockui', 'jquery-ui-datepicker' ) ),
				WC_BOOKINGS_VERSION,
				true
			);
		}

		$build_path  = dirname( WC_ACCOMMODATION_BOOKINGS_MAIN_FILE ) . '/build';
		$style_data  = include $build_path . '/css/frontend.asset.php';
		$script_data = include $build_path . '/js/frontend/booking-form.asset.php';

		$script_dependencies = array_merge(
			$script_data['dependencies'],
			array( 'wc-bookings-booking-form' )
		);

		wp_enqueue_style(
			'wc-accommodation-bookings-styles',
			WC_ACCOMMODATION_BOOKINGS_PLUGIN_URL . '/build/css/frontend.css',
			array(),
			$style_data['version']
		);

		wp_enqueue_script(
			'wc-accommodation-bookings-form',
			WC_ACCOMMODATION_BOOKINGS_PLUGIN_URL . '/build/js/frontend/booking-form.js',
			$script_dependencies,
			$script_data['version'],
			true
		);

		wp_set_script_translations(
			'wc-accommodation-bookings-form',
			'woocommerce-accommodation-bookings',
			plugin_dir_path( WC_ACCOMMODATION_BOOKINGS_MAIN_FILE ) . '/languages'
		);
	}

	/**
	 * Adds product-type-accommodation-booking (and .product) classes to the wrapper div of a
	 * woocommerce/single-product block when the product is an accommodation-booking type.
	 *
	 * On classic product pages wc_product_class() / content-single-product.php applies these
	 * classes, but the block renderer skips that template and never adds them — breaking both
	 * the CSS ::after "Check-in" label and the JS is_product_type_accommodation_booking() check.
	 *
	 * @since 1.3.9
	 *
	 * @param string $block_content Rendered block HTML.
	 * @param array  $block         Block data including attrs.
	 * @return string
	 */
	public function add_product_type_class_to_block( $block_content, $block ) {
		$product_id = isset( $block['attrs']['productId'] ) ? (int) $block['attrs']['productId'] : 0;
		if ( ! $product_id ) {
			return $block_content;
		}

		$product = wc_get_product( $product_id );
		if ( ! $product || 'accommodation-booking' !== $product->get_type() ) {
			return $block_content;
		}

		$html = new WP_HTML_Tag_Processor( $block_content );
		if ( $html->next_tag( array( 'tag_name' => 'div' ) ) ) {
			$existing = $html->get_attribute( 'class' ) ?? '';
			$html->set_attribute( 'class', trim( $existing . ' product product-type-accommodation-booking' ) );
		}

		return $html->get_updated_html();
	}

	/**
	 * Returns the first accommodation-booking product found inside a woocommerce/single-product
	 * Gutenberg block on the current page, or null if none exists.
	 *
	 * @return WC_Product|null
	 */
	private function get_accommodation_product_from_block() {
		global $post;
		/**
		 * The current post, if any.
		 *
		 * @var \WP_Post|null $post
		 */

		if ( ! $post || ! has_block( 'woocommerce/single-product', $post ) ) {
			return null;
		}

		$blocks = parse_blocks( $post->post_content );
		while ( $blocks ) {
			$block = array_shift( $blocks );
			// The block can be nested in a Group, Columns or any other block.
			$blocks = array_merge( $block['innerBlocks'] ?? array(), $blocks );
			if ( 'woocommerce/single-product' !== $block['blockName'] ) {
				continue;
			}
			$product_id = isset( $block['attrs']['productId'] ) ? (int) $block['attrs']['productId'] : 0;
			if ( ! $product_id ) {
				continue;
			}
			$product = wc_get_product( $product_id );
			if ( $product && 'accommodation-booking' === $product->get_type() ) {
				return $product;
			}
		}

		return null;
	}

	/**
	 * Show row meta on the plugin screen.
	 *
	 * @param array  $links Plugin Row Meta.
	 * @param string $file  Plugin Base file.
	 *
	 * @return  array
	 */
	public function plugin_row_meta( $links, $file ) {
		// phpcs:ignore
		if ( $file === plugin_basename( WC_ACCOMMODATION_BOOKINGS_MAIN_FILE ) ) {
			$row_meta = array(
				'docs'    => '<a href="' . esc_url( apply_filters( 'woocommerce_accommodation_bookings_docs_url', 'https://docs.woocommerce.com/document/woocommerce-accommodation-bookings/' ) ) . '" title="' . esc_attr( __( 'View Documentation', 'woocommerce-accommodation-bookings' ) ) . '">' . __( 'Docs', 'woocommerce-accommodation-bookings' ) . '</a>', //phpcs:ignore
				'support' => '<a href="' . esc_url( apply_filters( 'woocommerce_accommodation_bookings_support_url', 'https://docs.woocommerce.com/' ) ) . '" title="' . esc_attr( __( 'Visit Premium Customer Support Forum', 'woocommerce-accommodation-bookings' ) ) . '">' . __( 'Premium Support', 'woocommerce-accommodation-bookings' ) . '</a>', //phpcs:ignore
			);

			return array_merge( $links, $row_meta );
		}

		return (array) $links;
	}

	/**
	 * Installer
	 *
	 * @return void
	 */
	public function install() {
		global $wpdb;

		$force_update                   = false;
		$accommodation_bookings_version = get_option( 'wc_accommodation_bookings_version' );

		if ( ! $accommodation_bookings_version ) {
			$force_update                   = true;
			$accommodation_bookings_version = $this->version;
		}

		// Data updates.
		if ( $force_update || version_compare( $accommodation_bookings_version, '1.1.3', '<' ) ) {
			$accommodation_bookings = $wpdb->get_results( "SELECT DISTINCT post_id FROM $wpdb->postmeta WHERE meta_key = '_wc_booking_pricing' AND meta_value LIKE '%override_block%';" );
			foreach ( $accommodation_bookings as $accommodation_booking ) {
				$product = wc_get_product( $accommodation_booking->post_id );

				if ( ! is_a( $product, 'WC_Product' ) ) {
					continue;
				}

				if ( 'accommodation-booking' !== $product->get_type() ) {
					continue;
				}

				$pricing            = get_post_meta( $product->get_id(), '_wc_booking_pricing', true );
				$original_base_cost = absint( get_post_meta( $product->get_id(), '_wc_booking_base_cost', true ) );

				// Convert from the old to the new structure.
				foreach ( $pricing as &$pricing_row ) {
					if ( ! is_array( $pricing_row ) || ! array_key_exists( 'override_block', $pricing_row ) ) {
						continue;
					}

					$pricing_row['base_cost'] = $pricing_row['cost'] = 0; //phpcs:ignore
					$new_cost                 = $pricing_row['override_block'];
					unset( $pricing_row['override_block'] );

					// Bookings skipped a rule with an empty block cost, so it becomes a rule that changes nothing.
					if ( empty( $new_cost ) ) {
						$pricing_row['base_modifier'] = $pricing_row['modifier'] = 'plus'; //phpcs:ignore
						continue;
					}

					$new_cost = floatval( $new_cost );

					$pricing_row['base_modifier'] = $pricing_row['modifier'] = $new_cost > $original_base_cost ? 'plus' : 'minus'; //phpcs:ignore
					$pricing_row['cost']          = absint( $new_cost - $original_base_cost );
				}

				update_post_meta( $product->get_id(), '_wc_booking_pricing', $pricing );
			}
		}

		// Update version.
		update_option( 'wc_accommodation_bookings_version', $this->version );
	}
}

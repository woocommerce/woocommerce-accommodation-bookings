<?php
/**
 * WordPress and WooCommerce without private plugins.
 *
 * @package WooCommerceAccommodationBookings\Tests
 */

$plugin_dir = dirname( __DIR__, 2 );
require $plugin_dir . '/vendor/autoload.php';

$tests_dir = getenv( 'WP_TESTS_DIR' );
$wc_dir    = getenv( 'WC_DIR' ) ? getenv( 'WC_DIR' ) : getenv( 'WC_CORE_DIR' );
if ( ! $wc_dir ) {
	$wc_dir = '/tmp/woocommerce';
}
foreach ( array( "$tests_dir/includes/functions.php", "$wc_dir/woocommerce.php" ) as $required ) {
	if ( ! is_file( $required ) ) {
		// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CLI startup diagnostic.
		throw new RuntimeException( 'Missing dependency: ' . $required . '. See PHP tests in README.md.' );
	}
}

define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', $plugin_dir . '/vendor/yoast/phpunit-polyfills' );
require $tests_dir . '/includes/functions.php';
tests_add_filter(
	'muplugins_loaded',
	static function () use ( $plugin_dir, $wc_dir ) {
		global $wc_accom_plugin;
		require $wc_dir . '/woocommerce.php';
		require $plugin_dir . '/woocommerce-accommodation-bookings.php';
		add_filter( 'pre_http_request', static fn() => new WP_Error( 'test_http', 'External HTTP disabled during tests.' ) );
	}
);
// Install once, before the dependency requests open their own transactions.
tests_add_filter( 'setup_theme', array( 'WC_Install', 'install' ) );
require $tests_dir . '/includes/bootstrap.php';
// Bookings is inactive, so the plugin does not load this class automatically.
require_once $plugin_dir . '/includes/class-wc-accommodation-booking.php';

const path = require( 'node:path' );
const writeE2ESiteConfig = require( '@woocommerce/extension-tooling/e2e-site-config' );

writeE2ESiteConfig( {
	root: path.resolve( __dirname, '..' ),
	pluginPath: './deploy/e2e-plugin/woocommerce-accommodation-bookings',
	configure( config ) {
		// The seed installs Bookings and Bookings Availability from these ZIPs.
		config.mappings[ 'wp-content/e2e-packages' ] =
			'./deploy/e2e-dependencies';
		config.mappings[ 'wp-content/mu-plugins/accommodation-e2e.php' ] =
			'./tests/e2e/fixtures/local.php';
		config.mappings[ 'wp-content/mu-plugins/e2e-log-marker.php' ] =
			'./node_modules/@woocommerce/extension-tooling/bin/e2e-log-marker.php';
	},
} );

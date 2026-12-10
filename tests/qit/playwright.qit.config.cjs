/* eslint-disable @typescript-eslint/no-require-imports -- Load the existing CommonJS Playwright config. */

const path = require( 'node:path' );

if ( ! process.env.QIT_SITE_URL ) {
	throw new Error( 'QIT_SITE_URL is required.' );
}
process.env.WP_BASE_URL = process.env.QIT_SITE_URL;
const config = require( './playwright.config.js' );
module.exports = Promise.resolve( config ).then( ( resolved ) => {
	const reporters = Array.isArray( resolved.reporter )
		? resolved.reporter
		: [ [ resolved.reporter || 'list' ] ];
	return {
		...resolved,
		reporter: [
			...reporters,
			[ 'blob', { outputDir: path.resolve( 'results/blob' ) } ],
			[
				require.resolve( 'playwright-ctrf-json-reporter' ),
				{
					outputDir: path.resolve( 'results' ),
					outputFile: 'ctrf.json',
				},
			],
		],
	};
} );

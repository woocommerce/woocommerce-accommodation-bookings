/* eslint-disable @typescript-eslint/no-require-imports -- This builder loads CommonJS package settings. */

/**
 * Build a clean QIT package from the existing E2E suite and its store fixtures.
 */
const { execFileSync } = require( 'node:child_process' );
const fs = require( 'node:fs' );
const os = require( 'node:os' );
const path = require( 'node:path' );

const root = path.resolve( __dirname, '../..' );
const readJson = ( filename ) =>
	JSON.parse( fs.readFileSync( filename, 'utf8' ) );
const manifest = readJson( path.join( __dirname, 'qit-test.json' ) );
const configuration = path.join( __dirname, 'package.cjs' );
const {
	files = [],
	toolingFiles = [],
	skipMappings = [],
	nodeDependencies = [],
} = fs.existsSync( configuration ) ? require( configuration ) : {};
const wpEnv = readJson( path.join( root, '.wp-env.test.json' ) );
const tooling = 'node_modules/@woocommerce/extension-tooling/bin';
const destination = fs.mkdtempSync( path.join( os.tmpdir(), 'woo-qit-' ) );

function copy( source, target ) {
	const output = path.join( destination, target );
	fs.mkdirSync( path.dirname( output ), { recursive: true } );
	fs.copyFileSync( source, output );
}

function copyTracked( relativePath ) {
	const entries = execFileSync(
		'git',
		[ 'ls-files', '-z', '--', relativePath ],
		{ cwd: root, encoding: 'utf8' }
	)
		.split( '\0' )
		.filter( Boolean );
	for ( const entry of entries ) {
		const source = path.join( root, entry );
		if ( ! fs.lstatSync( source ).isFile() ) {
			throw new Error( `QIT fixture must be a regular file: ${ entry }` );
		}
		copy( source, entry );
	}
}

function copyTooling( name ) {
	copy( path.join( root, tooling, name ), path.join( 'tooling', name ) );
}

const quote = ( value ) =>
	"'" + String( value ).replaceAll( "'", "'\\''" ) + "'";

try {
	for ( const relativePath of [ 'tests/e2e', 'tests/fixtures', ...files ] ) {
		copyTracked( relativePath );
	}
	for ( const name of toolingFiles ) {
		copyTooling( name );
	}
	for ( const name of [ 'qit-test.json', 'setup.sh', 'run.sh' ] ) {
		copy( path.join( __dirname, name ), name );
	}
	copy(
		path.join( __dirname, 'playwright.qit.config.cjs' ),
		'tests/e2e/playwright.qit.config.cjs'
	);
	copy( path.join( __dirname, 'wp-env-bridge' ), 'shim/pnpm' );
	fs.chmodSync( path.join( destination, 'shim/pnpm' ), 0o755 );
	fs.chmodSync( path.join( destination, 'setup.sh' ), 0o755 );
	if ( fs.existsSync( path.join( __dirname, 'run-env.sh' ) ) ) {
		copy( path.join( __dirname, 'run-env.sh' ), 'run-env.sh' );
	}
	const support = path.join( __dirname, 'support' );
	if ( fs.existsSync( support ) ) {
		// Copy only files selected by Git, including test support code.
		copyTracked( 'tests/qit/support' );
		fs.renameSync(
			path.join( destination, 'tests/qit/support' ),
			path.join( destination, 'support' )
		);
	}

	const provision = [
		'package_dir=$PWD',
		'export PATH="$package_dir/shim:$PATH"',
		'export WP_CLI_ALLOW_ROOT=1 SWW_QIT_IN_CONTAINER=1',
		'cd /var/www/html',
		'mkdir -p wp-content/mu-plugins',
		'touch wp-content/debug.log',
		'wp config set WP_ENVIRONMENT_TYPE local',
	];
	for ( const [ key, value ] of Object.entries( wpEnv.config ) ) {
		const raw = typeof value === 'boolean' || typeof value === 'number';
		provision.push(
			`wp config set ${ quote( key ) } ${ quote( value ) }${ raw ? ' --raw' : '' }`
		);
	}
	for ( const [ rawTarget, rawSource ] of Object.entries( wpEnv.mappings ) ) {
		const target = rawTarget.replace( /^\.\//, '' );
		const source = rawSource.replace( /^\.\//, '' );
		if (
			[
				'.htaccess',
				'wp-cli.yml',
				'wp-content/debug.log',
				...skipMappings,
			].includes( target )
		) {
			continue;
		}
		const isDirectory = fs
			.statSync( path.join( root, source ) )
			.isDirectory();
		let staged = source;
		if ( source === tooling ) {
			// Only the container-side store provisioning script uses the bin directory.
			copyTooling( 'provision-e2e-store.sh' );
			staged = 'tooling';
		} else if ( source.startsWith( tooling + '/' ) ) {
			const name = source.slice( tooling.length + 1 );
			copyTooling( name );
			staged = path.join( 'tooling', name );
		} else {
			copyTracked( source );
		}
		if ( ! fs.existsSync( path.join( destination, staged ) ) ) {
			throw new Error(
				`QIT fixture is missing from package: ${ staged }`
			);
		}
		if ( isDirectory ) {
			provision.push( `mkdir -p ${ quote( target ) }` );
			provision.push(
				`cp -R "$package_dir"/${ quote( staged + '/.' ) } ${ quote( target ) }/`
			);
		} else {
			provision.push( `mkdir -p ${ quote( path.dirname( target ) ) }` );
			provision.push(
				`cp "$package_dir"/${ quote( staged ) } ${ quote( target ) }`
			);
		}
	}
	fs.writeFileSync(
		path.join( destination, 'provision.sh' ),
		provision.join( '\n' ) + '\n'
	);

	// Match the exact direct versions installed from the repository's pnpm lockfile.
	const dependencies = {};
	const repo = readJson( path.join( root, 'package.json' ) );
	for ( const name of [
		'@playwright/test',
		'@woocommerce/extension-tooling',
		'@woocommerce/e2e-utils-playwright',
		'@wordpress/e2e-test-utils-playwright',
		...nodeDependencies,
	] ) {
		if (
			! repo.dependencies?.[ name ] &&
			! repo.devDependencies?.[ name ] &&
			! nodeDependencies.includes( name )
		) {
			continue;
		}
		dependencies[ name ] = readJson(
			path.join( root, 'node_modules', name, 'package.json' )
		).version;
	}
	// QIT 1.3 expects the CTRF suite field to be a string.
	dependencies[ 'playwright-ctrf-json-reporter' ] = '0.0.23';

	fs.writeFileSync(
		path.join( destination, 'package.json' ),
		JSON.stringify(
			{
				name: manifest.package.replace( '/', '-' ),
				private: true,
				dependencies,
			},
			null,
			2
		) + '\n'
	);
	execFileSync(
		'npm',
		[
			'install',
			'--package-lock-only',
			'--ignore-scripts',
			'--no-audit',
			'--no-fund',
			'--registry=https://registry.npmjs.org',
		],
		{ cwd: destination, stdio: [ 'ignore', 2, 2 ] }
	);
	process.stdout.write( destination + '\n' );
} catch ( error ) {
	fs.rmSync( destination, { recursive: true, force: true } );
	throw error;
}

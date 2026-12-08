module.exports = {
	files: [ 'tests/integration/fixtures.php' ],
	nodeDependencies: [ 'moment' ],
	toolingFiles: [ 'e2e-log-marker.php' ],
	skipMappings: [ 'wp-content/e2e-fixtures' ],
};

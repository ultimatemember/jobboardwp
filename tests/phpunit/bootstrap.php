<?php
/**
 * PHPUnit bootstrap for JobBoardWP integration tests.
 *
 * Runs on a real WordPress test install (WP_UnitTestCase). In wp-env, WP_TESTS_DIR
 * is already set to the WordPress PHPUnit library that matches the installed core.
 *
 * @package JB\Tests
 */

$jb_tests_wp_dir = getenv( 'WP_TESTS_DIR' );
if ( ! $jb_tests_wp_dir ) {
	$jb_tests_wp_dir = rtrim( sys_get_temp_dir(), '/\\' ) . '/wordpress-tests-lib';
}

if ( ! file_exists( $jb_tests_wp_dir . '/includes/functions.php' ) ) {
	fwrite( STDERR, "Could not find the WordPress test library in {$jb_tests_wp_dir}.\nRun the tests through wp-env: npm run test:php (see CLAUDE.md).\n" );
	exit( 1 );
}

$jb_tests_polyfills = __DIR__ . '/vendor/yoast/phpunit-polyfills';
if ( ! file_exists( $jb_tests_polyfills . '/phpunitpolyfills-autoload.php' ) ) {
	fwrite( STDERR, "Yoast PHPUnit Polyfills are missing. Run: npm run test:php:setup\n" );
	exit( 1 );
}
define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', $jb_tests_polyfills );

require_once $jb_tests_wp_dir . '/includes/functions.php';

// The plugin is loaded as a regular active plugin (JB_PLUGIN = jobboardwp/jobboardwp.php).
$GLOBALS['wp_tests_options'] = array(
	'active_plugins' => array( 'jobboardwp/jobboardwp.php' ),
);

tests_add_filter(
	'muplugins_loaded',
	static function () {
		require dirname( __DIR__, 2 ) . '/jobboardwp.php';
	}
);

require $jb_tests_wp_dir . '/includes/bootstrap.php';

/*
 * Emulate plugin activation once per run: version, default settings, the Employer role and
 * capabilities, default job types. Written outside of test transactions, so this is the
 * baseline state every test starts from (except the job types: the WP test suite deletes all
 * terms after each test class).
 */
JB()->install()->activation();
// WP_Roles::add_cap() updates the stored roles but not the loaded WP_Role objects; reload them.
wp_roles()->for_site();
// Options are cached in memory by JB()->options(); start from what activation wrote.
JB()->options()->options = array();

require_once __DIR__ . '/includes/class-jb-unittestcase.php';

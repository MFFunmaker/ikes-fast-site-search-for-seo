<?php

/**
 * Loads a WordPress site that has this plugin, a clone of Fast Site Search and at least one of the SEO plugins.
 */

PHP_SAPI === 'cli' || exit;

require_once dirname( __DIR__, 2 ) . '/vendor/autoload.php';

// PHPUnit loads this file inside a function, and WordPress expects to be loaded outside of one.
global $wpdb, $wp, $wp_query, $wp_rewrite, $wp_the_query, $shortcode_tags, $wp_theme_directories, $wp_filter;

/**
 * Tests that could not run must not look like tests that passed.
 */
$give_up = static function ( string $why ): never {
	fwrite( STDERR, "$why\n" );
	exit( 1 );
};

$site = (string) getenv( 'WP_TESTS_PATH' );

if ( ! is_file( "$site/wp-load.php" ) ) {
	$give_up( 'Set WP_TESTS_PATH to the folder of a WordPress site for tests.' );
}

define( 'DISABLE_WP_CRON', true );
define( 'WP_DEBUG', true );
// Rank Math does nothing before its owner has connected it to an account or skipped that.
define( 'RANK_MATH_REGISTRATION_SKIP', true );
$_SERVER['HTTP_HOST']   = 'example.test';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

require "$site/wp-load.php";
require_once ABSPATH . 'wp-admin/includes/admin.php';

if ( ! str_contains( DB_NAME, 'test' ) ) {
	$give_up( 'The tests empty the database, and "' . DB_NAME . '" is not one for tests.' );
}

if ( ! is_plugin_active( 'ikes-fast-site-search-for-seo/ikes-fast-site-search-for-seo.php' ) || realpath( WP_PLUGIN_DIR . '/ikes-fast-site-search-for-seo' ) !== dirname( __DIR__, 2 ) ) {
	$give_up( "The site in $site does not have this copy of the plugin, or it is not active." );
}

if ( ! is_plugin_active( 'ikes-fast-site-search/ikes-fast-site-search.php' ) || ! is_file( WP_PLUGIN_DIR . '/ikes-fast-site-search/tests/WordPress/helpers.php' ) ) {
	$give_up( 'Fast Site Search has to be active on the site, and a clone of its repository, because these tests use its helpers.' );
}

// The tests end requests of their own, and this would end PHPUnit's output with them.
remove_action( 'shutdown', 'wp_ob_end_flush_all', 1 );

require WP_PLUGIN_DIR . '/ikes-fast-site-search/tests/WordPress/helpers.php';
require __DIR__ . '/helpers.php';

if ( ! seo_plugins() ) {
	$give_up( 'None of the SEO plugins is active on the site.' );
}

add_action( 'pre_get_posts', put_our_part_last( ... ) );

// On a new site some of them first send its owner to a page of their own, or show a notice for a few visits.
for ( $visit = 1; $visit <= 4; $visit++ ) {
	open_page( '/wp-admin/index.php', user: 1 );
}

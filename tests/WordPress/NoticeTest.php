<?php

/**
 * Without an SEO plugin there is nothing to do, and somebody should know.
 */

const NO_SEO_PLUGIN = 'Fast Site Search for SEO does nothing yet';
// Without "Ike's", because not every WordPress writes the apostrophe in the same way. Other add-ons on the same screen may need it too.
const NO_FAST_SITE_SEARCH = 'Fast Site Search for SEO does nothing yet. It needs';

beforeEach( fn () => empty_seo_site() );

afterEach( fn () => delete_metadata( 'user', 0, 'ikes_fast_site_search_for_seo_told', '', true ) );

it( 'says once, on the Plugins screen, that it needs an SEO plugin', function () {
	$without = seo_plugin_files();

	expect( open_page( '/wp-admin/index.php', user: 1, without: $without )['html'] )->not->toContain( NO_SEO_PLUGIN )
		->and( open_page( '/wp-admin/plugins.php', user: 1, without: $without )['html'] )->toContain( NO_SEO_PLUGIN )
		->and( open_page( '/wp-admin/plugins.php', user: 1, without: $without )['html'] )->toContain( 'Plugins' )->not->toContain( NO_SEO_PLUGIN );
} );

it( 'says it to each person who can do something about it', function () {
	$other = wp_insert_user( array( 'user_login' => 'other', 'user_pass' => 'other', 'role' => 'administrator' ) );
	is_multisite() && grant_super_admin( $other );
	$without = seo_plugin_files();

	expect( open_page( '/wp-admin/plugins.php', user: 1, without: $without )['html'] )->toContain( NO_SEO_PLUGIN )
		->and( open_page( '/wp-admin/plugins.php', user: $other, without: $without )['html'] )->toContain( NO_SEO_PLUGIN );
} );

it( 'says it on the Plugins screen of a network as well', function () {
	expect( open_page( '/wp-admin/network/plugins.php', user: 1, without: seo_plugin_files() )['html'] )->toContain( NO_SEO_PLUGIN );
} )->skip( fn () => ! is_multisite(), 'Only on a network of sites.' );

it( 'says which version of Fast Site Search it needs when there is none', function () {
	$without = array( 'ikes-fast-site-search/ikes-fast-site-search.php' );

	expect( open_page( '/wp-admin/plugins.php', user: 1, without: $without )['html'] )->toContain( NO_FAST_SITE_SEARCH, 'Fast Site Search 0.1.0 or newer' )
		->and( open_page( '/wp-admin/plugins.php', user: 1, without: $without )['html'] )->not->toContain( NO_FAST_SITE_SEARCH );
} );

it( 'says nothing when it has all that it needs', function () {
	expect( open_page( '/wp-admin/plugins.php', user: 1 )['html'] )->toContain( 'Fast Site Search for SEO' )
		->not->toContain( NO_SEO_PLUGIN );
} );

it( 'does nothing at all without an SEO plugin', function () {
	a_post( 'Oak chair' );
	$page = open_page( '/?s=%22oak%20chair%22', without: seo_plugin_files() );

	expect( $page['html'] )->toContain( 'Oak chair' )
		->and( $page['fields'] )->toBe( array() )
		->and( $page['hooks'] )->toBe( array( 'load-plugins.php', 'plugins_loaded' ) );
} );

it( 'leaves nothing behind when it is deleted', function () {
	open_page( '/wp-admin/plugins.php', user: 1, without: seo_plugin_files() );
	expect( get_user_meta( 1, 'ikes_fast_site_search_for_seo_told', true ) )->not->toBe( '' );

	defined( 'WP_UNINSTALL_PLUGIN' ) || define( 'WP_UNINSTALL_PLUGIN', 'ikes-fast-site-search-for-seo/ikes-fast-site-search-for-seo.php' );
	require dirname( __DIR__, 2 ) . '/uninstall.php';

	expect( $GLOBALS['wpdb']->get_var( "SELECT COUNT(*) FROM {$GLOBALS['wpdb']->usermeta} WHERE meta_key LIKE 'ikes\_fast\_site\_search\_for\_seo%'" ) )->toBe( '0' );
} );

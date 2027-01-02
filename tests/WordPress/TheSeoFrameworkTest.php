<?php

use The_SEO_Framework\Data\Plugin as Settings;
use The_SEO_Framework\Data\Plugin\Post;
use The_SEO_Framework\Front\Query;

/**
 * The SEO Framework leaves posts out of the site's search itself, in one of two ways. Both have to go on working beside the
 * index. It remembers for a whole request which posts these are, so most of this is looked at in requests of their own.
 */

beforeEach(
	function () {
		seo_plugins() === array( 'tsf' ) || $this->markTestSkipped( 'Only with The SEO Framework.' );
		Settings::update_option( 'alter_search_query', 1 );
		Settings::update_option( 'alter_search_query_type', 'in_query' );
		Settings::update_option( 'disabled_post_types', array() );
		empty_seo_site();
	}
);

afterEach( fn () => update_option( 'posts_per_page', 10 ) );

it( 'has right totals and full pages', function ( string $way, string $search ) {
	Settings::update_option( 'alter_search_query_type', $way );
	update_option( 'posts_per_page', 4 );
	$posts = array_map( fn ( int $number ) => a_post( "Cedar table $number" ), range( 1, 9 ) );
	array_map( fn ( int $post ) => enter( $post, array( 'hidden' => true ) ), array( $posts[0], $posts[4], $posts[8] ) );

	expect( visitor_finds( $search ) )->toBe( array( 'titles' => array( 'Cedar table 2', 'Cedar table 3', 'Cedar table 4', 'Cedar table 6' ), 'totals' => '6 found on 2 pages' ) )
		->and( visitor_finds( $search, array( 'paged' => 2 ) ) )->toBe( array( 'titles' => array( 'Cedar table 7', 'Cedar table 8' ), 'totals' => '6 found on 2 pages' ) );
} )->with( array(
	'when it leaves posts out in the database' => array( 'in_query' ),
	'when it takes them out of what was found' => array( 'post_query' ),
) )->with( array(
	'and the index answers' => array( 'cedar table' ),
	'and WordPress answers' => array( '"cedar table"' ),
) );

it( 'keeps a post out of the feed of the comments on what a search finds, also when it only takes posts out', function () {
	Settings::update_option( 'alter_search_query_type', 'post_query' );
	$post = a_post( 'Oak chair' );
	a_comment_on( $post );
	expect( open_page( '/?s=oak&feed=comments-rss2' )['html'] )->toContain( 'Oak chair' );

	enter( $post, array( 'hidden' => true ) );

	expect( open_page( '/?s=oak&feed=comments-rss2' )['html'] )->not->toContain( 'Oak chair' );
} );

it( 'goes by its own box for this, and not by noindex', function () {
	$post = a_post( 'Oak chair' );
	Post::update_single_meta_item( '_genesis_noindex', 1, $post );
	end_request();

	expect( visitor_finds( 'oak' )['titles'] )->toBe( array( 'Oak chair' ) )
		->and( visitor_finds( '"oak chair"' )['titles'] )->toBe( array( 'Oak chair' ) );
} );

it( 'finds all posts when the site does not want them left out, and follows when that changes', function () {
	$hidden = a_post( 'Oak chair' );
	a_post( 'Oak table' );
	enter( $hidden, array( 'hidden' => true ) );

	expect( asked_for( fn () => Settings::update_option( 'alter_search_query', 0 ) ) )->toBe( array( $hidden ) );
	end_request();
	expect( visitor_finds( 'oak' )['titles'] )->toBe( array( 'Oak chair', 'Oak table' ) )
		->and( visitor_finds( '"oak chair"' )['titles'] )->toBe( array( 'Oak chair' ) );

	expect( asked_for( fn () => Settings::update_option( 'alter_search_query', 1 ) ) )->toBe( array( $hidden ) );
	end_request();
	expect( visitor_finds( 'oak' )['titles'] )->toBe( array( 'Oak table' ) )
		->and( visitor_finds( '"oak chair"' )['titles'] )->toBe( array() );
} );

it( 'leaves posts out, as is usual, when no settings are saved', function () {
	$hidden = a_post( 'Oak chair' );
	enter( $hidden, array( 'hidden' => true ) );

	// The SEO Framework itself would hide it from every search here. So this looks at what the index gets.
	with_filter( 'pre_option_autodescription-site-settings', fn () => '', fn () => expect( apply_filters( 'ikes_fast_site_search_post_ids', array( $hidden ) ) )->toBe( array() ) );
} );

it( 'finds the posts of a type that The SEO Framework leaves alone, and follows when that changes', function () {
	$hidden = a_post( 'Oak chair' );
	enter( $hidden, array( 'hidden' => true ) );
	// WordPress's own types can't be excluded in its settings, unless the site has this filter.
	$exclude = fn ( bool $is_excluded ) => with_filter(
		'the_seo_framework_forced_supported_post_types',
		fn () => array( 'page' ),
		fn () => Settings::update_option( 'disabled_post_types', array( 'post' => (int) $is_excluded ) )
	);

	expect( asked_for( fn () => $exclude( true ) ) )->toBe( array( $hidden ) );
	end_request();
	expect( visitor_finds( 'oak' )['titles'] )->toBe( array( 'Oak chair' ) )
		->and( visitor_finds( '"oak chair"' )['titles'] )->toBe( array( 'Oak chair' ) );

	expect( asked_for( fn () => $exclude( false ) ) )->toBe( array( $hidden ) );
	end_request();
	expect( visitor_finds( 'oak' )['titles'] )->toBe( array() )
		->and( visitor_finds( '"oak chair"' )['titles'] )->toBe( array() );
} );

it( 'keeps very many posts out also where the host throws long statements away', function () {
	with_filter( 'the_seo_framework_forced_supported_post_types', fn () => array( 'page' ), fn () => Settings::update_option( 'disabled_post_types', array( 'post' => 1 ) ) );
	$shown  = a_post( 'A walnut order form', more: array( 'post_type' => 'page' ) );
	$ticked = a_post( 'Thank you for your walnut order' );
	$hidden = a_post( 'Thank you for your walnut order', more: array( 'post_type' => 'page' ) );
	enter( $ticked, array( 'hidden' => true ) );
	enter( $hidden, array( 'hidden' => true ) );
	copy_post( $hidden, 12 );

	$search = fn () => without_long_selects( fn () => found_by_wordpress( 'walnut order', array( 'post_type' => array( 'post', 'page' ), 'orderby' => 'ID', 'order' => 'ASC' ) ) );

	// The SEO Framework itself adds a list of all these posts, and the host throws that away. WordPress then takes the rows of the
	// statement before, which was for the hidden posts.
	[ $found, $thrown_away ] = $search();
	expect( $found )->toBe( array() )->and( $thrown_away )->toHaveCount( 1 );

	// That is one of its two ways. In the other it only looks at what was found.
	remove_action( 'pre_get_posts', array( Query::class, 'alter_search_query_in' ), 9999 );

	try {
		expect( $search() )->toBe( array( array( $shown, $ticked ), array() ) );
	} finally {
		add_action( 'pre_get_posts', array( Query::class, 'alter_search_query_in' ), 9999 );
	}
} );

it( 'has nothing read again when another setting changes', function () {
	enter( a_post( 'Oak chair' ), array( 'hidden' => true ) );

	expect( asked_for( fn () => Settings::update_option( 'alter_search_query_type', 'post_query' ) ) )->toBe( array() );
} );

it( 'follows quick edit', function () {
	$post = a_post( 'Oak chair' );

	open_page(
		'/wp-admin/admin-ajax.php',
		array(
			'action'                => 'inline-save',
			'post_type'             => 'post',
			'post_ID'               => $post,
			'post_title'            => 'Oak chair',
			'_status'               => 'publish',
			'post_view'             => 'list',
			'screen'                => 'edit-post',
			'_inline_edit'          => 'x',
			'tsf_post_nonce_name'   => 'x',
			'autodescription-quick' => array( 'doctitle' => 'Macadamia board', 'description' => 'Pistachio colour' ),
		),
		user: 1
	);

	expect( found( 'macadamia' ) )->toBe( array( $post ) )->and( found( 'pistachio' ) )->toBe( array( $post ) );
} );

it( 'follows the box in the editor', function () {
	$post = a_post( 'Oak chair' );
	$save = fn ( array $fields ) => open_page(
		'/wp-admin/post.php',
		array(
			'action'              => 'editpost',
			'post_type'           => 'post',
			'post_ID'             => $post,
			'post_title'          => 'Oak chair',
			'post_status'         => 'publish',
			'_wpnonce'            => 'x',
			'tsf_post_nonce_name' => 'x',
			'autodescription'     => $fields + array( '_genesis_title' => 'Macadamia board' ),
		),
		user: 1
	);

	$save( array( 'exclude_local_search' => 1 ) );
	expect( visitor_finds( 'oak' )['titles'] )->toBe( array() )->and( visitor_finds( 'macadamia' )['titles'] )->toBe( array() );

	$save( array() );
	expect( visitor_finds( 'oak' )['titles'] )->toBe( array( 'Oak chair' ) )->and( visitor_finds( 'macadamia' )['titles'] )->toBe( array( 'Oak chair' ) );
} );

<?php

use IkesFastSiteSearchForSeo\Seo\Infrastructure\AllInOneSeo;

beforeEach( fn () => seo_plugins() === array( 'aioseo' ) ? empty_seo_site() : $this->markTestSkipped( 'Only with All in One SEO.' ) );

it( 'finds a post by each of its keyphrases', function () {
	$post = a_post( 'Oak chair' );
	enter( $post, array( 'keyphrases' => array( 'hazelnut stool', 'cashew seat', 'pecan' ) ) );

	foreach ( array( 'hazelnut', 'cashew seat', 'pecan' ) as $words ) {
		expect( found( $words ) )->toBe( array( $post ), $words );
	}

	expect( found( 'word' ) )->toBe( array() )->and( found( 'score' ) )->toBe( array() );
} );

it( 'finds a post by the keyphrases that version 4 has saved', function () {
	global $wpdb;

	$post = a_post( 'Oak chair' );
	enter( $post, array( 'title' => 'Macadamia' ) );
	$wpdb->update( $wpdb->prefix . 'aioseo_posts', array( 'keyphrases' => '{"focus":{"keyphrase":"hazelnut stool","score":0},"additional":[{"keyphrase":"cashew seat"}]}', 'focus_keyword' => null, 'additional_keywords' => null ), array( 'post_id' => $post ) );
	do_action( 'ikes_fast_site_search_reindex', $post );
	end_request();

	expect( found( 'hazelnut' ) )->toBe( array( $post ) )
		->and( found( 'cashew' ) )->toBe( array( $post ) )
		->and( found( 'keyphrase' ) )->toBe( array() );
} );

it( 'follows a keyphrase that is another one and yet the same number', function () {
	$post = a_post( 'Oak chair' );
	enter( $post, array( 'keyphrases' => array( '00042' ) ) );

	expect( asked_for( fn () => enter( $post, array( 'keyphrases' => array( '42' ) ) ) ) )->toBe( array( $post ) );
	expect( found( '42' ) )->toBe( array( $post ) )->and( found( '00042' ) )->toBe( array() );
} );

it( 'does not mind when the keyphrases in its table are broken', function () {
	global $wpdb;

	$post = a_post( 'Oak chair' );
	enter( $post, array( 'title' => 'Macadamia' ) );

	foreach ( array( '{"focus":{"keyphrase":"haz', '"hazelnut"', '5', '{"focus":"hazelnut","additional":"cashew"}', '{"focus":{"keyphrase":["hazelnut"]},"additional":[5,{"keyphrase":null}]}' ) as $broken ) {
		$wpdb->update( $wpdb->prefix . 'aioseo_posts', array( 'keyphrases' => $broken, 'focus_keyword' => null, 'additional_keywords' => $broken ), array( 'post_id' => $post ) );
		do_action( 'ikes_fast_site_search_reindex', $post );
		end_request();

		expect( found( 'macadamia' ) )->toBe( array( $post ), $broken )->and( index()->failures )->toBe( array(), $broken );
	}
} );

it( 'keeps a number and other words with a # that somebody typed', function () {
	$post = a_post( 'Oak chair' );
	enter( $post, array( 'title' => 'Our #1 chair for #macadamia #post_title #custom_field-pistachio_colour #separator_sa #site_title', 'description' => '#cashewstool #author_name #current_year' ) );

	foreach ( array( '1 chair', 'macadamia', 'cashewstool' ) as $words ) {
		expect( found( $words ) )->toBe( array( $post ), $words );
	}

	foreach ( array( 'pistachio', 'separator', 'author', 'year', 'site' ) as $word ) {
		expect( found( $word ) )->toBe( array(), $word );
	}
} );

it( 'finds a post that goes by the default settings again, although noindex is still ticked for it', function () {
	global $wpdb;

	$post = a_post( 'Oak chair' );
	enter( $post, array( 'hidden' => true ) );
	expect( found( 'oak' ) )->toBe( array() )->and( found( '"oak chair"' ) )->toBe( array() );

	wp_set_current_user( 1 );
	rest( 'POST', '/aioseo/v1/post', array( 'id' => $post, 'default' => true, 'noindex' => true ) );
	wp_set_current_user( 0 );
	end_request();

	expect( $wpdb->get_row( "SELECT robots_default, robots_noindex FROM {$wpdb->prefix}aioseo_posts WHERE post_id = $post", ARRAY_N ) )->toBe( array( '1', '1' ) )
		->and( found( 'oak' ) )->toBe( array( $post ) )
		->and( found( '"oak chair"' ) )->toBe( array( $post ) );
} );

it( 'follows quick edit', function () {
	$post = a_post( 'Oak chair' );
	$save = fn ( array $fields ) => open_page( '/wp-admin/admin-ajax.php', $fields + array( 'action' => 'inline-save', 'post_type' => 'post', 'post_ID' => $post, 'post_title' => 'Oak chair', '_status' => 'publish', 'post_view' => 'list', 'screen' => 'edit-post', '_inline_edit' => 'x', 'aioseo-quick-robots-submitted' => '1' ), user: 1 );

	$save( array( 'aioseo-quick-robots-noindex' => '1' ) );
	expect( found( 'oak' ) )->toBe( array() )->and( found( '"oak chair"' ) )->toBe( array() );

	$save( array( 'aioseo-quick-robots-default' => '1' ) );
	expect( found( 'oak' ) )->toBe( array( $post ) )->and( found( '"oak chair"' ) )->toBe( array( $post ) );
} );

it( 'follows bulk edit', function () {
	$posts = array( a_post( 'Oak chair' ), a_post( 'Oak table' ), a_post( 'Oak shelf' ) );
	$save  = fn ( array $fields ) => open_page( '/wp-admin/edit.php?' . http_build_query( $fields + array( 'post_type' => 'post', 'action' => 'edit', 'action2' => '-1', 'bulk_edit' => 'Update', '_wpnonce' => 'x', '_status' => '-1', 'post' => array( $posts[0], $posts[2] ), 'aioseo-bulk-robots-submitted' => '1' ) ), user: 1 );

	$save( array( 'aioseo-bulk-robots-default' => 'custom', 'aioseo-bulk-robots-noindex' => '1' ) );
	expect( found( 'oak' ) )->toBe( array( $posts[1] ) );

	$save( array( 'aioseo-bulk-robots-default' => 'default' ) );
	expect( found( 'oak', array( 'orderby' => 'ID', 'order' => 'ASC' ) ) )->toBe( $posts );
} );

it( 'follows the texts that are typed right in the list of posts', function () {
	$post = a_post( 'Oak chair' );
	wp_set_current_user( 1 );
	$asked = asked_for( fn () => rest( 'POST', '/aioseo/v1/posts-list/update-details-column', array( 'postId' => $post, 'title' => 'Macadamia #post_title', 'description' => 'Pistachio colour' ) ) );
	wp_set_current_user( 0 );
	end_request();

	expect( $asked )->toBe( array( $post ) )
		->and( found( 'macadamia' ) )->toBe( array( $post ) )
		->and( found( 'pistachio' ) )->toBe( array( $post ) );
} );

it( 'follows keyphrases that are saved without the rest', function ( string $route, array $data ) {
	$post = a_post( 'Oak chair' );
	wp_set_current_user( 1 );
	rest( 'POST', str_replace( '{post}', (string) $post, $route ), array( 'postId' => $post ) + $data );
	wp_set_current_user( 0 );
	end_request();

	expect( found( 'hazelnut' ) )->toBe( array( $post ) )->and( found( 'cashew' ) )->toBe( array( $post ) );
} )->with( array(
	'as the old editor does it' => array( '/aioseo/v1/keyphrases', array( 'keyphrases' => array( 'focus' => array( 'keyphrase' => 'hazelnut stool' ), 'additional' => array( array( 'keyphrase' => 'cashew seat' ) ) ) ) ),
	'with a score'              => array( '/aioseo/v1/truseo/posts/{post}', array( 'focus_keyword' => 'hazelnut stool', 'additional_keywords' => array( array( 'word' => 'cashew seat' ) ), 'seo_score' => 50 ) ),
) );

it( 'follows when a keyphrase from an import is cleared without the rest', function ( string $route, array $data ) {
	global $wpdb;

	$post = a_post( 'Oak chair' );
	// An import leaves no copy of it in the custom fields.
	$wpdb->insert( $wpdb->prefix . 'aioseo_posts', array( 'post_id' => $post, 'focus_keyword' => 'hazelnut stool', 'keyphrases' => '{"focus":{"keyphrase":"hazelnut stool"}}', 'created' => '2026-01-01 00:00:00', 'updated' => '2026-01-01 00:00:00' ) );
	do_action( 'ikes_fast_site_search_reindex', $post );
	end_request();
	expect( found( 'hazelnut' ) )->toBe( array( $post ) );

	wp_set_current_user( 1 );
	rest( 'POST', str_replace( '{post}', (string) $post, $route ), array( 'postId' => $post ) + $data );
	wp_set_current_user( 0 );
	end_request();

	expect( found( 'hazelnut' ) )->toBe( array() );
} )->with( array(
	'as the old editor does it' => array( '/aioseo/v1/keyphrases', array( 'keyphrases' => array( 'focus' => array( 'keyphrase' => '' ), 'additional' => array() ) ) ),
	'with a score'              => array( '/aioseo/v1/truseo/posts/{post}', array( 'focus_keyword' => '', 'additional_keywords' => array(), 'seo_score' => 50 ) ),
) );

it( 'follows the setup wizard, which has a title and a description for the front page', function () {
	$page = a_post( 'Home', more: array( 'post_type' => 'page' ) );
	update_option( 'show_on_front', 'page' );
	update_option( 'page_on_front', $page );
	end_request();

	try {
		wp_set_current_user( 1 );
		rest( 'POST', '/aioseo/v1/wizard', array( 'section' => 'category', 'wizard' => array( 'category' => array( 'category' => 'blog', 'siteTitle' => 'Macadamia', 'metaDescription' => 'Pistachio colour' ) ) ) );
		end_request();

		expect( found( 'macadamia' ) )->toBe( array( $page ) )->and( found( 'pistachio' ) )->toBe( array( $page ) );
	} finally {
		wp_set_current_user( 0 );
		update_option( 'show_on_front', 'posts' );
		delete_option( 'page_on_front' );
	}
} );

it( 'follows an import from Yoast SEO, which it does in the background', function () {
	$shown  = a_post( 'Oak chair' );
	$hidden = a_post( 'Thank you for your walnut order' );
	update_post_meta( $shown, '_yoast_wpseo_title', '%%title%% Macadamia %%sep%% %%sitename%%' );
	update_post_meta( $shown, '_yoast_wpseo_metadesc', 'Pistachio colour' );
	update_post_meta( $shown, '_yoast_wpseo_focuskw', 'hazelnut' );
	update_post_meta( $hidden, '_yoast_wpseo_meta-robots-noindex', '1' );
	end_request();
	expect( found( 'walnut' ) )->toBe( array( $hidden ) );

	aioseo()->core->cache->update( 'import_post_meta_yoast_seo', time() + 1, WEEK_IN_SECONDS );
	do_scheduled( 'aioseo_import_post_meta_yoast_seo' );

	expect( found( 'macadamia' ) )->toBe( array( $shown ) )
		->and( found( 'pistachio' ) )->toBe( array( $shown ) )
		->and( found( 'hazelnut' ) )->toBe( array( $shown ) )
		->and( found( 'walnut' ) )->toBe( array() )
		->and( found( 'site' ) )->toBe( array() );
} );

it( 'follows an import from a file', function ( string $route ) {
	$post = a_post( 'Oak chair' );
	$file = wp_tempnam( 'import.json' );
	file_put_contents( $file, wp_json_encode( array( 'postOptions' => array( array( 'posts' => array( array( 'post_id' => $post, 'title' => 'Macadamia', 'robots_default' => true ) ) ) ) ) ) );

	try {
		wp_set_current_user( 1 );
		rest( 'POST', $route, array(), array( 'file' => array( 'name' => 'import.json', 'type' => 'application/json', 'tmp_name' => $file, 'error' => 0, 'size' => filesize( $file ) ) ) );
	} finally {
		wp_set_current_user( 0 );
		wp_delete_file( $file );
	}

	end_request();
	expect( found( 'macadamia' ) )->toBe( array( $post ) );
} )->with( array(
	'for this site'                      => array( '/aioseo/v1/settings/import' ),
	'for a site of a network, by number' => array( '/aioseo/v1/settings/import/1' ),
) );

it( 'takes the same one as the plugin when a post is in its table twice, as could happen before version 5.0.7', function () {
	global $wpdb;

	$table = $wpdb->prefix . 'aioseo_posts';
	$post  = a_post( 'Thank you for your walnut order' );
	$shown = a_post( 'A walnut order form' );
	enter( $post, array( 'hidden' => true, 'title' => 'Macadamia' ) );
	enter( $shown, array( 'hidden' => false, 'title' => 'Cashew' ) );
	$wpdb->query( "ALTER TABLE $table DROP INDEX ndx_aioseo_posts_post_id" );

	try {
		expect( $wpdb->insert( $table, array( 'post_id' => $post, 'title' => 'Pistachio', 'robots_default' => 1, 'created' => '2026-01-01 00:00:00', 'updated' => '2026-01-01 00:00:00' ) ) )->toBe( 1 );
		choose_unnoticed( $shown, true );
		do_action( 'ikes_fast_site_search_reindex', array( $post, $shown ) );
		end_request();

		expect( aioseo()->meta->title->getPostTitle( $post ) )->toContain( 'Macadamia' )
			->and( aioseo()->meta->title->getPostTitle( $shown ) )->toContain( 'Cashew' )
			->and( found( 'walnut' ) )->toBe( array( $shown ) )
			->and( found( '"walnut order"' ) )->toBe( array( $shown ) );
	} finally {
		$wpdb->query( "DELETE FROM $table" );
		$wpdb->query( "ALTER TABLE $table ADD UNIQUE KEY ndx_aioseo_posts_post_id (post_id)" );
	}
} );

it( 'takes a table that is not there yet for one in which nobody has entered anything', function () {
	global $wpdb;

	$table = $wpdb->prefix . 'aioseo_posts';
	$post  = a_post( 'Oak chair' );
	$wpdb->query( "RENAME TABLE $table TO {$table}_away" );

	try {
		do_action( 'ikes_fast_site_search_reindex', $post );
		end_request();

		expect( found( 'oak' ) )->toBe( array( $post ) )
			->and( found( '"oak chair"' ) )->toBe( array( $post ) )
			->and( index()->failures )->toBe( array() )
			// With another SEO plugin beside it that hides very many posts, WordPress's statement would ask for this, too.
			->and( ( new AllInOneSeo() )->select_hidden_posts() )->toBe( '' );
	} finally {
		$wpdb->query( "RENAME TABLE {$table}_away TO $table" );
	}
} );

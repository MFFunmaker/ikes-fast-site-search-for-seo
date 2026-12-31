<?php

beforeEach( fn () => seo_plugins() === array( 'rankmath' ) ? empty_seo_site() : $this->markTestSkipped( 'Only with Rank Math.' ) );

/**
 * What the editor sends when somebody ticks boxes for robots.
 */
function tick( int $post_id, string ...$robots ): void {
	wp_set_current_user( 1 );
	rest( 'POST', '/rankmath/v1/updateMeta', array( 'objectID' => $post_id, 'objectType' => 'post', 'meta' => array( 'rank_math_robots' => $robots ) ) );
	wp_set_current_user( 0 );
	end_request();
}

it( 'finds a post by each of its keyphrases', function () {
	$post = a_post( 'Oak chair' );
	enter( $post, array( 'keyphrases' => array( 'hazelnut stool', 'cashew seat', 'pecan' ) ) );

	foreach ( array( 'hazelnut', 'cashew seat', 'pecan' ) as $words ) {
		expect( found( $words ) )->toBe( array( $post ), $words );
	}
} );

it( 'follows the bulk editor', function () {
	$posts = array( a_post( 'Oak chair' ), a_post( 'Pine shelf' ) );
	$rows  = array(
		$posts[0] => array( 'title' => 'Macadamia %title%', 'focus_keyword' => 'hazelnut' ),
		$posts[1] => array( 'description' => 'Pistachio colour' ),
	);

	open_page( '/index.php?rest_route=/rankmath/v1/updateMetaBulk', array( 'rows' => $rows, 'objectType' => 'post' ), user: 1 );

	expect( found( 'macadamia' ) )->toBe( array( $posts[0] ) )
		->and( found( 'hazelnut' ) )->toBe( array( $posts[0] ) )
		->and( found( 'pistachio' ) )->toBe( array( $posts[1] ) );
} );

it( 'hides a post whatever else is ticked for it', function () {
	$post = a_post( 'Oak chair' );
	tick( $post, 'noindex', 'nofollow', 'noarchive' );
	expect( found( 'oak' ) )->toBe( array() )->and( found( '"oak chair"' ) )->toBe( array() );

	tick( $post, 'index', 'nofollow' );
	expect( found( 'oak' ) )->toBe( array( $post ) )->and( found( '"oak chair"' ) )->toBe( array( $post ) );
} );

it( 'takes no usual setting for a choice, although Rank Math copies it into the posts', function () {
	hide_all_posts();
	$post = a_post( 'Oak chair' );
	// The box for noindex is ticked already when the editor opens, and somebody ticks another one.
	tick( $post, 'noindex', 'nofollow' );

	expect( found( 'oak' ) )->toBe( array( $post ) )->and( found( '"oak chair"' ) )->toBe( array( $post ) );
} );

it( 'goes by the setting for the whole site as long as a type has none of its own', function () {
	$post = a_post( 'Oak chair' );
	$save = function ( string $site, string $type ): void {
		$titles = array( 'robots_global' => array( $site ), 'pt_post_custom_robots' => 'off', 'pt_post_robots' => array( $type ) );
		RankMath\Helper::update_all_settings( null, $titles + (array) get_option( 'rank-math-options-titles' ), null );
		end_request();
	};
	tick( $post, 'noindex', 'nofollow' );

	try {
		$save( 'noindex', 'index' );
		expect( found( 'oak' ) )->toBe( array( $post ) )->and( found( '"oak chair"' ) )->toBe( array( $post ) );

		$save( 'index', 'noindex' );
		expect( found( 'oak' ) )->toBe( array() )->and( found( '"oak chair"' ) )->toBe( array() );
	} finally {
		$save( 'index', 'index' );
	}
} );

it( 'follows when the usual setting changes', function () {
	hide_all_posts();
	$ticked = a_post( 'Oak chair' );
	$other  = a_post( 'Oak table' );
	tick( $ticked, 'noindex' );

	expect( asked_for( fn () => hide_all_posts( false ) ) )->toBe( array( $ticked ) );
	end_request();
	expect( found( 'oak' ) )->toBe( array( $other ) );

	expect( asked_for( fn () => hide_all_posts() ) )->toBe( array( $ticked ) );
	end_request();
	expect( found( 'oak', array( 'orderby' => 'ID', 'order' => 'ASC' ) ) )->toBe( array( $ticked, $other ) );
} );

it( 'has nothing read again when another setting changes', function () {
	enter( a_post( 'Oak chair' ), array( 'hidden' => true ) );

	expect( asked_for( fn () => RankMath\Helper::update_all_settings( null, array( 'title_separator' => '|' ) + get_option( 'rank-math-options-titles' ), null ) ) )->toBe( array() );
} );

it( 'follows an import from Yoast SEO', function () {
	$shown  = a_post( 'Oak chair' );
	$hidden = a_post( 'Thank you for your walnut order' );
	update_post_meta( $shown, '_yoast_wpseo_title', '%%title%% Macadamia %%sep%% %%sitename%%' );
	update_post_meta( $shown, '_yoast_wpseo_metadesc', 'Pistachio colour' );
	update_post_meta( $shown, '_yoast_wpseo_focuskw', 'hazelnut' );
	update_post_meta( $hidden, '_yoast_wpseo_meta-robots-noindex', '1' );
	end_request();

	// The step of the import that is about posts. What is around it reads the form past $_POST, and ends PHP.
	( fn () => $this->postmeta() )->call( new RankMath\Admin\Importers\Yoast( 'wordpress-seo/wp-seo.php' ) );
	end_request();

	expect( found( 'macadamia' ) )->toBe( array( $shown ) )
		->and( found( 'pistachio' ) )->toBe( array( $shown ) )
		->and( found( 'hazelnut' ) )->toBe( array( $shown ) )
		->and( found( 'walnut' ) )->toBe( array() )
		->and( found( 'sitename' ) )->toBe( array() );
} );

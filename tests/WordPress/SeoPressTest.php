<?php

beforeEach( fn () => seo_plugins() === array( 'seopress' ) ? empty_seo_site() : $this->markTestSkipped( 'Only with SEOPress.' ) );

it( 'finds a post by each of its keyphrases', function () {
	$post = a_post( 'Oak chair' );
	enter( $post, array( 'keyphrases' => array( 'hazelnut stool', 'cashew seat' ) ) );

	expect( found( 'hazelnut' ) )->toBe( array( $post ) )->and( found( 'cashew seat' ) )->toBe( array( $post ) );
} );

it( 'finds no post by the name of a custom field in a placeholder, which can have spaces', function () {
	$post = a_post( 'Oak chair' );
	enter( $post, array( 'title' => 'Macadamia %%_cf_book author%%', 'description' => '50%% off and 20%% more, %%_ucf_nick name%% pistachio' ) );

	foreach ( array( 'macadamia', 'off', 'more', 'pistachio' ) as $word ) {
		expect( found( $word ) )->toBe( array( $post ), $word );
	}

	expect( found( 'author' ) )->toBe( array() )->and( found( 'nick' ) )->toBe( array() );
} );

it( 'finds a post that is shown on purpose where all others are hidden', function () {
	hide_all_posts();
	$post = a_post( 'Oak chair' );
	wp_set_current_user( 1 );
	rest( 'PUT', "/seopress/v1/posts/$post/meta-robot-settings", array( '_seopress_robots_index' => 'index' ) );
	wp_set_current_user( 0 );
	end_request();

	expect( get_post_meta( $post, '_seopress_robots_index', true ) )->toBe( 'index' )
		->and( found( 'oak' ) )->toBe( array( $post ) )
		->and( found( '"oak chair"' ) )->toBe( array( $post ) );
} );

it( 'follows its actions in the list of posts', function () {
	$posts = array( a_post( 'Oak chair' ), a_post( 'Oak table' ), a_post( 'Oak shelf' ) );
	$do    = fn ( string $action ) => open_page( '/wp-admin/edit.php?' . http_build_query( array( 'post_type' => 'post', 'action' => $action, 'action2' => '-1', '_wpnonce' => 'x', 'post' => array( $posts[0], $posts[2] ) ) ), user: 1 );

	$do( 'seopress_noindex' );
	expect( found( 'oak' ) )->toBe( array( $posts[1] ) )->and( found( '"oak chair"' ) )->toBe( array() );

	$do( 'seopress_index' );
	expect( found( 'oak', array( 'orderby' => 'ID', 'order' => 'ASC' ) ) )->toBe( $posts );
} );

it( 'follows quick edit', function () {
	$post = a_post( 'Oak chair' );

	open_page(
		'/wp-admin/admin-ajax.php',
		array(
			'action'                    => 'inline-save',
			'post_type'                 => 'post',
			'post_ID'                   => $post,
			'post_title'                => 'Oak chair',
			'_status'                   => 'publish',
			'post_view'                 => 'list',
			'screen'                    => 'edit-post',
			'_inline_edit'              => 'x',
			'seopress_title_edit_nonce' => 'x',
			'seopress_title'            => 'Macadamia %%post_title%%',
			'seopress_desc'             => 'Pistachio colour',
			'seopress_tkw'              => 'hazelnut',
		),
		user: 1
	);

	foreach ( array( 'macadamia', 'pistachio', 'hazelnut' ) as $word ) {
		expect( found( $word ) )->toBe( array( $post ), $word );
	}
} );

it( 'follows an import from Yoast SEO', function () {
	$shown  = a_post( 'Oak chair' );
	$hidden = a_post( 'Thank you for your walnut order' );
	update_post_meta( $shown, '_yoast_wpseo_title', '%%title%% Macadamia %%sep%% %%sitename%%' );
	update_post_meta( $shown, '_yoast_wpseo_metadesc', 'Pistachio colour' );
	update_post_meta( $shown, '_yoast_wpseo_focuskw', 'hazelnut' );
	update_post_meta( $hidden, '_yoast_wpseo_meta-robots-noindex', '1' );
	end_request();

	// The posts are done in the second step.
	foreach ( array( '0', '200' ) as $offset ) {
		open_page( '/wp-admin/admin-ajax.php', array( 'action' => 'seopress_yoast_migration', '_ajax_nonce' => 'x', 'offset' => $offset ), user: 1 );
	}

	expect( found( 'macadamia' ) )->toBe( array( $shown ) )
		->and( found( 'pistachio' ) )->toBe( array( $shown ) )
		->and( found( 'hazelnut' ) )->toBe( array( $shown ) )
		->and( found( 'walnut' ) )->toBe( array() )
		->and( found( 'sitename' ) )->toBe( array() );
} );

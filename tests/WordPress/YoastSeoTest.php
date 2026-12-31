<?php

beforeEach( fn () => seo_plugins() === array( 'yoast' ) ? empty_seo_site() : $this->markTestSkipped( 'Only with Yoast SEO.' ) );

it( 'follows the bulk editor', function () {
	$post = a_post( 'Oak chair' );
	$save = fn ( string $what, string $text ) => open_page( '/wp-admin/admin-ajax.php', array( 'action' => "wpseo_save_$what", 'wpseo_post_id' => $post, 'new_value' => $text, 'existing_value' => '', '_ajax_nonce' => 'x' ), user: 1 );

	$save( 'title', 'Macadamia %%title%%' );
	$save( 'metadesc', 'Pistachio colour' );

	expect( found( 'macadamia' ) )->toBe( array( $post ) )
		->and( found( 'pistachio' ) )->toBe( array( $post ) );
} );

it( 'follows an import from another SEO plugin, which goes past WordPress', function () {
	$shown  = a_post( 'Oak chair' );
	$hidden = a_post( 'Thank you for your walnut order' );
	// What Rank Math has saved.
	update_post_meta( $shown, 'rank_math_title', '%title% Macadamia %sep% %sitename%' );
	update_post_meta( $shown, 'rank_math_description', '100% walnut & 50% off, in a pistachio colour' );
	update_post_meta( $shown, 'rank_math_focus_keyword', 'hazelnut' );
	update_post_meta( $hidden, 'rank_math_robots', array( 'noindex' ) );
	end_request();
	expect( found( 'walnut' ) )->toBe( array( $hidden ) );

	$page = open_page( '/wp-admin/admin.php?page=wpseo_tools&tool=import-export', array( 'import_external' => 'Import', 'import_external_plugin' => 'WPSEO_Import_RankMath', '_wpnonce' => 'x' ), user: 1 );

	expect( $page['html'] )->toContain( 'successfully imported' );

	foreach ( array( 'macadamia', 'walnut', 'pistachio', 'off', 'hazelnut' ) as $word ) {
		expect( found( $word ) )->toBe( array( $shown ), $word );
	}

	expect( found( 'sitename' ) )->toBe( array() )->and( found( 'title' ) )->toBe( array() );
} );

it( 'has nothing read again when somebody only looks at the page for imports', function () {
	enter( a_post( 'Oak chair' ), array( 'title' => 'Macadamia' ) );
	open_page( '/wp-admin/admin.php?page=wpseo_tools&tool=import-export', user: 1 );

	expect( wp_next_scheduled( 'ikes_fast_site_search_work' ) )->toBeFalse()
		->and( index()->waiting )->toBe( 0 );
} );

it( 'finds a post by all keyphrases that Yoast SEO Premium has for it', function ( string $saved ) {
	$post = a_post( 'Oak chair' );
	update_post_meta( $post, '_yoast_wpseo_focuskeywords', wp_slash( $saved ) );
	end_request();

	expect( found( 'hazelnut' ) )->toBe( array( $post ) )
		->and( found( 'cashew' ) )->toBe( array( $post ) )
		->and( found( 'keyword' ) )->toBe( array() )
		->and( found( 'bad' ) )->toBe( array() );
} )->with( array(
	'as Premium saves them'      => array( '[{"keyword":"hazelnut \"stool\"","score":"bad"},{"keyword":"cashew seat","score":0}]' ),
	'as an import has left them' => array( '["hazelnut stool","cashew seat"]' ),
) );

it( 'does not mind when what is saved there is broken', function () {
	$post = a_post( 'Oak chair' );
	update_post_meta( $post, '_yoast_wpseo_focuskeywords', '[{"keyword":["a"]},{"score":1},5' );
	end_request();
	update_post_meta( $post, '_yoast_wpseo_focuskeywords', '[{"keyword":["a"]},{"score":1},5]' );
	end_request();

	expect( found( 'oak' ) )->toBe( array( $post ) )->and( index()->failures )->toBe( array() );
} );

it( 'takes the same one as WordPress when a post has a field twice', function () {
	$post = a_post( 'Thank you for your walnut order' );
	add_post_meta( $post, '_yoast_wpseo_meta-robots-noindex', '1' );
	add_post_meta( $post, '_yoast_wpseo_meta-robots-noindex', '2' );
	end_request();

	expect( get_post_meta( $post, '_yoast_wpseo_meta-robots-noindex', true ) )->toBe( '1' )
		->and( found( 'walnut' ) )->toBe( array() );
} );

it( 'finds a post that is shown on purpose where all others are hidden', function () {
	hide_all_posts();
	$post = a_post( 'Oak chair' );
	WPSEO_Meta::set_value( 'meta-robots-noindex', '2', $post );
	end_request();

	expect( get_post_meta( $post, '_yoast_wpseo_meta-robots-noindex', true ) )->toBe( '2' )
		->and( found( 'oak' ) )->toBe( array( $post ) );
} );

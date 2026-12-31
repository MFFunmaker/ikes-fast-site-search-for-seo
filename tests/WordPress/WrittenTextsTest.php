<?php

beforeEach( fn () => empty_seo_site() );

it( 'finds a post by its keyphrases', function () {
	$post = a_post( 'Oak chair' );
	enter( $post, array( 'keyphrases' => array( 'hazelnut stool' ) ) );

	expect( found( 'hazelnut' ) )->toBe( array( $post ) );

	enter( $post, array( 'keyphrases' => array( 'pecan seat' ) ) );

	expect( found( 'hazelnut' ) )->toBe( array() )
		->and( found( 'pecan' ) )->toBe( array( $post ) );

	enter( $post, array( 'keyphrases' => array( '' ) ) );

	expect( found( 'pecan' ) )->toBe( array() );
} )->skip( fn () => ! has_keyphrases(), 'The SEO Framework has no keyphrases.' );

it( 'finds a post by the title and the description that it has for search engines', function () {
	$post = a_post( 'Pine shelf' );
	enter( $post, array( 'title' => 'Macadamia board', 'description' => 'Shelves with a pistachio colour, 100% wood & 50% off' ) );

	foreach ( array( 'macadamia', 'pistachio', 'wood', 'off' ) as $word ) {
		expect( found( $word ) )->toBe( array( $post ), $word );
	}

	enter( $post, array( 'title' => '', 'description' => '' ) );

	expect( found( 'macadamia' ) )->toBe( array() )
		->and( found( 'pistachio' ) )->toBe( array() );
} );

it( 'finds no post by what the SEO plugin fills in for each of them', function () {
	$post = a_post( 'Pine shelf' );
	enter( $post, array( 'title' => 'Macadamia {title} {site}', 'description' => 'Pistachio {site}' ) );

	expect( found( 'macadamia' ) )->toBe( array( $post ) )
		->and( found( 'pistachio' ) )->toBe( array( $post ) );

	foreach ( array( 'furniture', 'house', 'title', 'post', 'post_title', 'sitename', 'site', 'sep', 'separator' ) as $word ) {
		expect( found( $word ) )->toBe( array(), $word );
	}
} );

it( 'keeps the words after a placeholder that somebody has not closed', function () {
	$post  = a_post( 'Pine shelf' );
	$start = array( 'yoast' => '%%sep', 'rankmath' => '%customfield(wood', 'aioseo' => '#', 'seopress' => '%%sep', 'tsf' => '%%' )[ seo_plugins()[0] ];
	$texts = array(
		"Macadamia $start walnut"           => 'Pistachio colour ({site}), cashew wood',
		"Macadamia $start walnut, 50% less" => 'Pistachio colour, (up to 50)% off, cashew wood',
	);

	foreach ( $texts as $title => $description ) {
		enter( $post, array( 'title' => $title, 'description' => $description ) );

		foreach ( array( 'macadamia', 'walnut', 'pistachio', 'cashew' ) as $word ) {
			expect( found( $word ) )->toBe( array( $post ), "$word in $title, $description" );
		}
	}
} );

it( 'finds a post by keyphrases with quotes, umlauts and other signs', function () {
	$post = a_post( 'Oak chair' );
	enter( $post, array( 'keyphrases' => array( 'Müsli "groß"', "Tom's käse & <b>pecan</b> \\ walnut" ) ) );

	// The free version of Yoast SEO has only the first one.
	foreach ( array( 'müsli', 'groß', ...( seo_plugins()[0] === 'yoast' ? array() : array( 'tom', 'käse', 'pecan', 'walnut' ) ) ) as $word ) {
		expect( found( $word ) )->toBe( array( $post ), $word );
	}
} )->skip( fn () => ! has_keyphrases(), 'The SEO Framework has no keyphrases.' );

it( 'finds no post by the texts of one that visitors may not read', function () {
	$kinds = array(
		'with a password' => array( 'post_password' => 'secret' ),
		'private'         => array( 'post_status' => 'private' ),
		'a draft'         => array( 'post_status' => 'draft' ),
		'planned'         => array( 'post_status' => 'future', 'post_date' => '2040-01-01 00:00:00' ),
		'pending'         => array( 'post_status' => 'pending' ),
		'in the trash'    => array(),
	);
	$posts = array_map( fn ( array $more ) => a_post( 'Oak chair', '', $more ), $kinds );
	array_map( fn ( int $post ) => enter( $post, array( 'keyphrases' => array( 'hazelnut' ), 'title' => 'Macadamia', 'description' => 'Pistachio' ) ), $posts );
	expect( found( 'macadamia' ) )->toBe( array( $posts['in the trash'] ) );

	wp_trash_post( $posts['in the trash'] );
	end_request();

	foreach ( array( 'hazelnut', 'macadamia', 'pistachio' ) as $word ) {
		expect( found( $word ) )->toBe( array(), $word );
	}
} );

it( 'finds the word in a title before the same word in a keyphrase, and that one before a word in a description', function () {
	$description = a_post( 'Pine shelf' );
	$keyphrase   = a_post( 'Oak chair' );
	$title       = a_post( 'Walnut table' );
	enter( $description, array( 'description' => 'walnut' ) );
	enter( $keyphrase, array( 'keyphrases' => array( 'walnut' ) ) );

	expect( found( 'walnut' ) )->toBe( array( $title, $keyphrase, $description ) );
} )->skip( fn () => ! has_keyphrases(), 'The SEO Framework has no keyphrases.' );

it( 'leaves what another add-on gives to the index as it is', function () {
	$post = a_post( 'Oak chair' );
	enter( $post, array( 'description' => 'Pistachio' ) );
	$announce = fn ( array $fields ) => array( 'barcodes' => array( 'label' => 'Barcodes' ) ) + $fields;
	$add      = fn ( array $fields, array $post_ids ) => array_fill_keys( $post_ids, array( 'barcodes' => '4006381333931' ) ) + $fields;

	// Both before this plugin.
	with_filter(
		'ikes_fast_site_search_added_fields',
		$announce,
		fn () => with_filter(
			'ikes_fast_site_search_batch_fields',
			$add,
			function () use ( $post ) {
				hourly_check();

				expect( array_keys( apply_filters( 'ikes_fast_site_search_added_fields', array() ) ) )->toContain( 'barcodes', 'seo_descriptions' )
					->and( found( '4006381333931' ) )->toBe( array( $post ) )
					->and( found( 'pistachio' ) )->toBe( array( $post ) );
			},
			5
		),
		5
	);
} );

it( 'lets the owner set what the texts are worth', function () {
	enter( a_post( 'Pine shelf' ), array( 'description' => 'walnut' ) );

	$settings = open_page( '/wp-admin/options-general.php?page=ikes-fast-site-search', user: 1 )['html'];

	expect( $settings )->toContain( 'SEO titles and descriptions' );
	has_keyphrases()
		? expect( $settings )->toContain( 'SEO keyphrases' )
		: expect( $settings )->not->toContain( 'SEO keyphrases' );

	with_filter(
		'ikes_fast_site_search_weights',
		function ( array $weights ) {
			expect( $weights )->toMatchArray( array( 'seo_descriptions' => 1.0 ) + ( has_keyphrases() ? array( 'seo_keyphrases' => 3.0 ) : array() ) );
			return array( 'seo_descriptions' => 0 ) + $weights;
		},
		fn () => expect( found( 'walnut' ) )->toBe( array() )
	);
} );

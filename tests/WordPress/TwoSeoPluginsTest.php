<?php

/**
 * On the way from one SEO plugin to another both can be active for a while. Then both count.
 */

beforeEach( fn () => has_seo_plugin( 'yoast' ) && has_seo_plugin( 'rankmath' ) ? empty_seo_site() : $this->markTestSkipped( 'Only with both Yoast SEO and Rank Math.' ) );

it( 'lets nobody find a post that is hidden in one of them', function ( string $plugin ) {
	$shown  = a_post( 'A walnut order form' );
	$hidden = a_post( 'Thank you for your walnut order' );
	enter( $shown, array( 'hidden' => false ), 'yoast' );
	enter( $shown, array( 'hidden' => false ), 'rankmath' );
	enter( $hidden, array( 'hidden' => true ), $plugin );

	expect( found( 'walnut' ) )->toBe( array( $shown ) )->and( found( '"walnut order"' ) )->toBe( array( $shown ) );
} )->with( array( 'yoast', 'rankmath' ) );

it( 'looks up very many hidden posts of both once for a search, and not again for each post', function () {
	$shown = a_post( 'A walnut order form' );

	foreach ( array( 'yoast', 'rankmath' ) as $plugin ) {
		$hidden = a_post( 'Thank you for your walnut order' );
		enter( $hidden, array( 'hidden' => true ), $plugin );
		copy_post( $hidden, 11 );
	}

	$searches = array();
	$note     = function ( string $sql ) use ( &$searches ): string {
		if ( str_contains( $sql, '.ID NOT IN ( SELECT post_id' ) && str_contains( $sql, 'rank_math_robots' ) ) {
			$searches[] = $sql;
		}

		return $sql;
	};

	expect( with_filter( 'query', $note, fn () => found( '"walnut order"' ) ) )->toBe( array( $shown ) )->and( $searches )->toHaveCount( 1 );

	$plan = $GLOBALS['wpdb']->get_col( "EXPLAIN $searches[0]", 1 );
	expect( $plan )->not->toBe( array() )->not->toContain( 'DEPENDENT UNION' );
} );

it( 'finds a post by the texts of both', function () {
	$post = a_post( 'Oak chair' );
	enter( $post, array( 'keyphrases' => array( 'hazelnut stool' ), 'title' => 'Macadamia {title}' ), 'yoast' );
	enter( $post, array( 'keyphrases' => array( 'cashew seat' ), 'description' => 'Pistachio colour' ), 'rankmath' );

	foreach ( array( 'hazelnut', 'cashew', 'macadamia', 'pistachio' ) as $word ) {
		expect( found( $word ) )->toBe( array( $post ), $word );
	}
} );

it( 'moves with the site from one to the other', function () {
	$hidden = a_post( 'Thank you for your walnut order' );
	$other  = a_post( 'Walnut table' );
	$finds  = fn ( string $words, string ...$without ) => array_column( json_decode( open_page( '/index.php?' . http_build_query( array( 'rest_route' => '/wp/v2/posts', '_fields' => 'id', 'search' => $words ) ), without: $without )['html'], true ), 'id' );
	[ $rank_math, $yoast ] = seo_plugin_files();

	// The owner has Yoast SEO.
	enter( $hidden, array( 'hidden' => true ), 'yoast' );
	enter( $other, array( 'keyphrases' => array( 'hazelnut stool' ) ), 'yoast' );
	do_scheduled( 'ikes_fast_site_search_check', array( $rank_math ) );
	expect( $finds( 'walnut', $rank_math ) )->toBe( array( $other ) )->and( $finds( 'hazelnut', $rank_math ) )->toBe( array( $other ) );

	// Then also Rank Math, which takes over what is there.
	do_scheduled( 'ikes_fast_site_search_check' );
	( fn () => $this->postmeta() )->call( new RankMath\Admin\Importers\Yoast( 'wordpress-seo/wp-seo.php' ) );
	end_request();
	enter( $other, array( 'description' => 'Pistachio colour' ), 'yoast' );
	expect( $finds( 'walnut' ) )->toBe( array( $other ) )
		->and( $finds( 'hazelnut' ) )->toBe( array( $other ) )
		->and( $finds( 'pistachio' ) )->toBe( array( $other ) );

	// And then only that. The index is made anew without what only Yoast SEO has, and nothing appears in between.
	expect( $finds( 'walnut', $yoast ) )->toBe( array( $other ) )->and( $finds( '"walnut order"', $yoast ) )->toBe( array() );
	do_scheduled( 'ikes_fast_site_search_check', array( $yoast ) );
	expect( $finds( 'walnut', $yoast ) )->toBe( array( $other ) )
		->and( $finds( 'hazelnut', $yoast ) )->toBe( array( $other ) )
		->and( $finds( 'pistachio', $yoast ) )->toBe( array() );
} );

<?php

/**
 * Posts are read again when something changes that is in the index, and only then.
 */

beforeEach( fn () => empty_seo_site() );

/**
 * The custom field in which the SEO plugin keeps the description of a post.
 */
function description_field(): string {
	return array( 'yoast' => '_yoast_wpseo_metadesc', 'rankmath' => 'rank_math_description', 'seopress' => '_seopress_titles_desc', 'tsf' => '_genesis_description' )[ seo_plugins()[0] ];
}

it( 'has a post read again when something changes that is in the index', function ( array $entry ) {
	$post  = a_post( 'Oak chair' );
	$other = a_post( 'Pine shelf' );
	$none  = array_map( fn ( mixed $value ) => is_array( $value ) ? array( '' ) : ( is_string( $value ) ? '' : false ), $entry );

	expect( asked_for( fn () => enter( $post, $entry ) ) )->toBe( array( $post ) )
		->and( asked_for( fn () => enter( $post, $none ) ) )->toBe( array( $post ) );
} )->with( array(
	'whether it is hidden' => array( array( 'hidden' => true ) ),
	'its title'            => array( array( 'title' => 'Macadamia board' ) ),
	'its description'      => array( array( 'description' => 'Shelves with a pistachio colour' ) ),
) );

it( 'has a post read again when it gets a text that is only a 0', function () {
	$post = a_post( 'Oak chair' );

	expect( asked_for( fn () => enter( $post, array( 'description' => '0' ) ) ) )->toBe( array( $post ) );
} )->skip( fn () => has_seo_plugin( 'rankmath' ) || has_seo_plugin( 'aioseo' ), 'Rank Math and All in One SEO take a 0 for nothing.' );

it( 'has a post read again when its keyphrases change', function () {
	$post = a_post( 'Oak chair' );

	expect( asked_for( fn () => enter( $post, array( 'keyphrases' => array( 'hazelnut stool' ) ) ) ) )->toBe( array( $post ) )
		->and( asked_for( fn () => enter( $post, array( 'keyphrases' => array( 'pecan seat' ) ) ) ) )->toBe( array( $post ) )
		->and( asked_for( fn () => enter( $post, array( 'keyphrases' => array( '' ) ) ) ) )->toBe( array( $post ) );
} )->skip( fn () => ! has_keyphrases(), 'The SEO Framework has no keyphrases.' );

it( 'has nothing read again when the same is saved once more', function () {
	$post  = a_post( 'Oak chair' );
	$entry = array( 'hidden' => true, 'keyphrases' => array( 'hazelnut stool' ), 'title' => 'Macadamia {title}', 'description' => 'Pistachio' );
	enter( $post, $entry );

	expect( asked_for( fn () => enter( $post, $entry ) ) )->toBe( array() );
} );

it( 'has nothing read again for scores and other things that an SEO plugin saves', function () {
	$post = a_post( 'Oak chair' );
	enter( $post, array( 'keyphrases' => array( 'hazelnut stool' ), 'title' => 'Macadamia', 'description' => 'Pistachio' ) );

	expect( asked_for( fn () => save_something_else( $post, 77 ) ) )->toBe( array() )
		->and( asked_for( fn () => save_something_else( $post, 42 ) ) )->toBe( array() );
} );

it( 'has nothing read again when empty fields are saved for a post that has none yet', function () {
	$post = a_post( 'Oak chair' );

	expect( asked_for( fn () => enter( $post, array( 'keyphrases' => array( '' ), 'title' => '', 'description' => '' ) ) ) )->toBe( array() );
} );

it( 'has nothing read again for custom fields of others', function () {
	$post = a_post( 'Oak chair' );

	expect(
		asked_for(
			function () use ( $post ) {
				update_post_meta( $post, 'post_views_count', 5 );
				update_post_meta( $post, '_thumbnail_id', 3 );
				delete_post_meta( $post, 'post_views_count' );
				delete_post_meta_by_key( '_thumbnail_id' );
			}
		)
	)->toBe( array() );
} );

it( 'has the right posts read again when a field is deleted from all of them at once', function () {
	$hidden = a_post( 'Thank you for your walnut order' );
	$other  = a_post( 'Walnut table' );
	enter( $hidden, array( 'hidden' => true ) );
	enter( $other, array( 'description' => 'Pistachio colour' ) );
	$delete = fn ( string ...$keys ) => fn () => array_map( delete_post_meta_by_key( ... ), $keys );

	expect( asked_for( $delete( '_yoast_wpseo_meta-robots-noindex', 'rank_math_robots', '_seopress_robots_index', 'exclude_local_search' ) ) )->toBe( array( $hidden ) )
		->and( asked_for( $delete( '_yoast_wpseo_metadesc', 'rank_math_description', '_seopress_titles_desc', '_genesis_description' ) ) )->toBe( array( $other ) );

	end_request();
	expect( found( 'pistachio' ) )->toBe( array() );
} )->skip( fn () => seo_plugins() === array( 'aioseo' ), 'All in One SEO has a table of its own.' );

it( 'has the right posts read again when a field is deleted from all of them and WordPress names one', function () {
	$posts = array( a_post( 'Oak chair' ), a_post( 'Oak table' ), a_post( 'Oak shelf' ) );
	enter( $posts[1], array( 'description' => 'Pistachio colour' ) );
	enter( $posts[2], array( 'description' => 'Macadamia colour' ) );

	// WordPress takes no notice of the post then, and tells it nevertheless.
	expect( asked_for( fn () => delete_metadata( 'post', $posts[0], description_field(), '', true ) ) )->toEqualCanonicalizing( array( $posts[1], $posts[2] ) );

	end_request();
	expect( found( 'pistachio' ) )->toBe( array() )->and( found( 'macadamia' ) )->toBe( array() );
} )->skip( fn () => seo_plugins() === array( 'aioseo' ), 'All in One SEO has a table of its own.' );

it( 'asks in short statements for the posts from which a field is deleted', function () {
	[ $asked, $thrown_away ] = without_long_selects( fn () => asked_for( fn () => do_action( 'delete_post_meta', range( 1, 50_000 ), 0, description_field(), '' ) ) );

	expect( $thrown_away )->toBe( array() )->and( $asked )->toBeArray();
} )->skip( fn () => seo_plugins() === array( 'aioseo' ), 'All in One SEO has a table of its own.' );

// The database finds the field also by this name, and WordPress tells only the name that it was asked for.
it( 'has a post read again when the name of the field was written in capitals', function ( Closure $change, bool $has_another ) {
	$post = a_post( 'Oak chair' );
	enter( $post, array( 'description' => 'Pistachio colour' ) );

	expect( asked_for( fn () => $change( $post, strtoupper( description_field() ) ) ) )->toBe( array( $post ) );

	end_request();
	expect( found( 'pistachio' ) )->toBe( array() )->and( found( 'macadamia' ) )->toBe( $has_another ? array( $post ) : array() );
} )->with( array(
	'to change it'                => array( fn ( int $id, string $name ) => update_post_meta( $id, $name, 'Macadamia colour' ), true ),
	'to delete it'                => array( fn ( int $id, string $name ) => delete_post_meta( $id, $name ), false ),
	'to delete it from all posts' => array( fn ( int $id, string $name ) => delete_post_meta_by_key( $name ), false ),
) )->skip( fn () => seo_plugins() === array( 'aioseo' ), 'All in One SEO has a table of its own.' );

it( 'lets people save also when it cannot look up what that changes in the index', function () {
	$post = a_post( 'Oak chair' );
	enter( $post, array( 'title' => 'Macadamia', 'description' => 'Walnut colour' ) );

	while_failing(
		'/^SELECT post_id(, robots_default| FROM)/',
		function () use ( $post ) {
			enter( $post, array( 'title' => 'Pistachio' ) );
			array_map( delete_post_meta_by_key( ... ), array( '_yoast_wpseo_metadesc', 'rank_math_description', '_seopress_titles_desc', '_genesis_description' ) );
		}
	);
	do_action( 'ikes_fast_site_search_reindex', $post );
	end_request();

	expect( found( 'macadamia' ) )->toBe( array() )
		->and( found( 'pistachio' ) )->toBe( array( $post ) )
		// All in One SEO has its description in a table.
		->and( found( 'walnut' ) )->toBe( seo_plugins()[0] === 'aioseo' ? array( $post ) : array() );
} );

it( 'notices within the hour that a post is hidden when it was saved while a plugin was off for a moment', function ( Closure $plugins ) {
	$shown  = a_post( 'A walnut order form' );
	$hidden = a_post( 'Thank you for your walnut order' );
	enter( $hidden, array( 'hidden' => true ) );

	// This goes into the old index. A new one is made in the background, but only if the plugin is still off by then.
	open_page( "/index.php?rest_route=/wp/v2/posts/$hidden", array( 'title' => 'Thank you for your walnut order, dear visitor' ), user: 1, without: $plugins() );
	expect( get_the_title( $hidden ) )->toContain( 'dear visitor' );
	do_scheduled( 'ikes_fast_site_search_check' );

	expect( found( 'walnut' ) )->toBe( array( $shown ) );
} )->with( array(
	'this one'       => fn () => array( 'ikes-fast-site-search-for-seo/ikes-fast-site-search-for-seo.php' ),
	'the SEO plugin' => fn () => seo_plugin_files(),
) );

it( 'makes a new index in the background when the SEO plugin is turned off or on', function () {
	$hidden = a_post( 'Thank you for your walnut order' );
	$other  = a_post( 'Walnut table' );
	enter( $hidden, array( 'hidden' => true ) );
	enter( $other, array( 'description' => 'Pistachio colour' ) );
	$found = fn ( string $word, array $without ) => json_decode( open_page( "/index.php?rest_route=/wp/v2/posts&_fields=id&orderby=id&order=asc&search=$word", without: $without )['html'], true );
	$seo   = seo_plugin_files();

	do_scheduled( 'ikes_fast_site_search_check', $seo );
	expect( array_column( $found( 'walnut', $seo ), 'id' ) )->toBe( array( $hidden, $other ) )
		->and( $found( 'pistachio', $seo ) )->toBe( array() );

	do_scheduled( 'ikes_fast_site_search_check' );
	expect( array_column( $found( 'walnut', array() ), 'id' ) )->toBe( array( $other ) )
		->and( array_column( $found( 'pistachio', array() ), 'id' ) )->toBe( array( $other ) );
} );

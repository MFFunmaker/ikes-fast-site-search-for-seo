<?php

/**
 * What the plugin costs, in pages that are opened as a web server does it.
 */

const THIS_PLUGIN = 'ikes-fast-site-search-for-seo/ikes-fast-site-search-for-seo.php';

/**
 * @return list<string> The files of this plugin that a request has loaded.
 */
function own_files( array $page ): array {
	$folder = dirname( __DIR__, 2 ) . '/';

	return array_values( array_map( fn ( string $file ) => substr( $file, strlen( $folder ) ), array_filter( $page['files'], fn ( string $file ) => str_starts_with( $file, $folder ) && ! str_starts_with( $file, "{$folder}tests/" ) ) ) );
}

/**
 * @return list<string> The statements for which this plugin is the reason.
 */
function own_queries( array $page ): array {
	return array_column( array_filter( $page['queries'], fn ( array $query ) => str_contains( $query[1], 'IkesFastSiteSearchForSeo\\' ) ), 0 );
}

/**
 * @return list<string> Statements without what is different in each request. When WordPress has looked for updates, it only
 *     saves the time if that is another second than the last one. So this is left out.
 */
function kinds_of_queries( array $page ): array {
	$queries = preg_grep( '/^UPDATE .+_site_transient_/s', array_column( $page['queries'], 0 ), PREG_GREP_INVERT );
	$kinds   = array_map( fn ( string $sql ) => (string) preg_replace( array( "/'(?:[^'\\\\]|\\\\.)*'/", '/\d+/' ), '?', $sql ), $queries );
	sort( $kinds );

	return $kinds;
}

it( 'loads one class and asks the database for nothing on a page without a search', function ( string $address, int $user ) {
	empty_seo_site();
	$post = a_post( 'Oak chair', 'A chair.', array( 'post_category' => array( 1 ) ) );
	enter( $post, array( 'keyphrases' => array( 'hazelnut' ), 'title' => 'Macadamia', 'description' => 'Pistachio' ) );
	$links   = array( 'post' => get_permalink( $post ), 'category' => get_category_link( 1 ), 'feed' => get_feed_link() );
	$address = isset( $links[ $address ] ) ? wp_make_link_relative( $links[ $address ] ) : $address;

	// WordPress and the SEO plugins also do something of their own from time to time. So this looks again when there is another
	// difference: what this plugin costs would be there every time.
	for ( $try = 1; $try <= 5; $try++ ) {
		$with    = open_page( $address, user: $user );
		$without = open_page( $address, user: $user, without: array( THIS_PLUGIN ) );
		$files   = count( $with['files'] ) - count( $without['files'] );
		$queries = array( kinds_of_queries( $with ), kinds_of_queries( $without ) );

		expect( own_files( $with ) )->toBe( array( 'ikes-fast-site-search-for-seo.php', 'src/Plugin.php' ) )
			->and( own_files( $without ) )->toBe( array() )
			->and( own_queries( $with ) )->toBe( array() );

		if ( $files === 2 && $queries[0] === $queries[1] ) {
			break;
		}
	}

	expect( $files )->toBe( 2 )
		->and( $queries[0] )->toBe( $queries[1] )
		// Or this would compare two pages that failed. With Redis, a page can do without any query.
		->and( strlen( $with['html'] ) )->toBeGreaterThan( 500 )
		->and( count( $with['queries'] ) )->toBeGreaterThan( wp_using_ext_object_cache() ? -1 : 5 );
} )->with( array(
	'the front page'           => array( '/', 0 ),
	'a post'                   => array( 'post', 0 ),
	'a category'               => array( 'category', 0 ),
	'a page that is not there' => array( '/?p=999999', 0 ),
	'the feed'                 => array( 'feed', 0 ),
	'the login form'           => array( '/wp-login.php', 0 ),
	'posts through REST'       => array( '/index.php?rest_route=/wp/v2/posts', 0 ),
	'the dashboard'            => array( '/wp-admin/index.php', 1 ),
	'the list of posts'        => array( '/wp-admin/edit.php', 1 ),
	'the Plugins screen'       => array( '/wp-admin/plugins.php', 1 ),
) );

it( 'needs nothing more for a search that the index answers', function () {
	empty_seo_site();
	$post = a_post( 'Oak chair' );
	enter( $post, array( 'description' => 'Pistachio' ) );
	open_page( '/?s=pistachio' );

	$page = open_page( '/?s=pistachio' );

	expect( $page['html'] )->toContain( 'Oak chair' )
		->and( own_files( $page ) )->toBe( array( 'ikes-fast-site-search-for-seo.php', 'src/Plugin.php' ) )
		->and( own_queries( $page ) )->toBe( array() );
} );

it( 'loads only what is about the SEO plugin that is active', function () {
	empty_seo_site();
	enter( a_post( 'Thank you for your walnut order' ), array( 'hidden' => true ) );

	// WordPress answers a phrase itself, and this plugin has to look up what is hidden.
	$page  = open_page( '/?s=%22walnut%20order%22' );
	$names = array( 'yoast' => 'YoastSeo', 'rankmath' => 'RankMath', 'aioseo' => 'AllInOneSeo', 'seopress' => 'SeoPress', 'tsf' => 'TheSeoFramework' );
	$files = array_map( fn ( string $name ) => "src/Seo/Infrastructure/$name.php", $names );

	expect( array_values( array_intersect( $files, own_files( $page ) ) ) )->toBe( array_values( array_intersect_key( $files, array_flip( seo_plugins() ) ) ) );
} );

it( 'reads the posts of a batch with one query for each table of an SEO plugin', function () {
	empty_seo_site();
	$posts = array_map( fn ( int $number ) => a_post( "Oak chair $number" ), range( 1, 12 ) );
	array_walk( $posts, fn ( int $post, int $number ) => enter( $post, array( 'hidden' => $number % 3 === 0, 'description' => "Pistachio $number" ) ) );
	$statements_for = function ( array $posts, int $shown ) {
		$statements = array();
		with_filter(
			'query',
			function ( string $sql ) use ( &$statements ) {
				$statements[] = $sql;
				return $sql;
			},
			function () use ( $posts, $shown ) {
				$wanted = apply_filters( 'ikes_fast_site_search_post_ids', $posts );
				$fields = apply_filters( 'ikes_fast_site_search_batch_fields', array_fill_keys( $wanted, array() ), $wanted );

				expect( $wanted )->toHaveCount( $shown )->and( array_column( $fields, 'seo_descriptions' ) )->toHaveCount( $shown );
			}
		);

		return $statements;
	};

	$few    = $statements_for( array_slice( $posts, 0, 2 ), 1 );
	$many   = $statements_for( $posts, 8 );
	$tables = array_map( fn ( string $sql ) => preg_match( '/FROM `?(\w+)/', $sql, $found ) ? $found[1] : $sql, $many );

	expect( $many )->toHaveCount( count( $few ) )
		->and( max( array_count_values( $tables ) ) )->toBeLessThanOrEqual( count( seo_plugins() ) );
} );

it( 'says the same to the index in every kind of request', function () {
	empty_seo_site();
	enter( a_post( 'Oak chair' ), array( 'description' => 'Pistachio' ) );

	$pages = array_map(
		fn ( array $request ) => array_intersect_key( open_page( ...$request ), array( 'fields' => 1, 'hooks' => 1 ) ),
		array(
			'front'     => array( '/' ),
			'search'    => array( '/?s=chair' ),
			'admin'     => array( '/wp-admin/index.php', array(), 1 ),
			'Ajax'      => array( '/wp-admin/admin-ajax.php?action=heartbeat', array( 'action' => 'heartbeat' ), 1 ),
			'REST'      => array( '/index.php?rest_route=/wp/v2/posts' ),
			'cron'      => array( '/wp-cron.php' ),
			'login'     => array( '/wp-login.php' ),
			'a comment' => array( '/wp-comments-post.php', array( 'comment' => 'Hello' ) ),
		)
	);

	expect( array_keys( $pages['front']['fields'] ) )->toBe( has_keyphrases() ? array( 'seo_keyphrases', 'seo_descriptions' ) : array( 'seo_descriptions' ) )
		->and( $pages['front']['hooks'] )->toContain( 'ikes_fast_site_search_post_ids', 'ikes_fast_site_search_batch_fields', 'updated_post_meta' )
		->and( array_unique( $pages, SORT_REGULAR ) )->toHaveCount( 1 );
} );

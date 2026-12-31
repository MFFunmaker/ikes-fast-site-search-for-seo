<?php

beforeEach( fn () => empty_seo_site() );

/**
 * What a visitor finds, whoever answers: the index, or WordPress for a phrase, a word that must not be there, and any search
 * before there is an index.
 */
function expect_visitors_find( string $first_word, string $second_word, array $post_ids ): void {
	expect( found( "$first_word $second_word", array( 'orderby' => 'ID', 'order' => 'ASC' ) ) )->toBe( $post_ids )
		->and( found( "\"$first_word $second_word\"", array( 'orderby' => 'ID', 'order' => 'ASC' ) ) )->toBe( $post_ids )
		->and( found( "$first_word -lamp", array( 'orderby' => 'ID', 'order' => 'ASC' ) ) )->toBe( $post_ids )
		->and( found_by_wordpress( "$first_word $second_word", array( 'orderby' => 'ID', 'order' => 'ASC' ) ) )->toBe( $post_ids );
}

it( 'lets nobody find what is hidden from search engines', function ( string $type ) {
	$form   = a_post( 'A walnut order form', more: array( 'post_type' => $type ) );
	$thanks = a_post( 'Thank you for your walnut order', more: array( 'post_type' => $type ) );
	expect_visitors_find( 'walnut', 'order', array( $form, $thanks ) );

	enter( $thanks, array( 'hidden' => true ) );

	expect_visitors_find( 'walnut', 'order', array( $form ) );
} )->with( array( 'post', 'page' ) );

it( 'finds the post again when it is no longer hidden', function () {
	$post = a_post( 'Thank you for your walnut order' );
	enter( $post, array( 'hidden' => true ) );
	expect_visitors_find( 'walnut', 'order', array() );

	enter( $post, array( 'hidden' => false ) );

	expect_visitors_find( 'walnut', 'order', array( $post ) );
} );

it( 'lets nobody find a post that was hidden before it was published', function () {
	$post = a_post( 'Thank you for your walnut order', more: array( 'post_status' => 'draft' ) );
	enter( $post, array( 'hidden' => true ) );

	wp_publish_post( $post );
	end_request();

	expect_visitors_find( 'walnut', 'order', array() );
} );

it( 'counts the posts and their pages without those that are hidden', function () {
	$posts = array_map( fn ( int $number ) => a_post( "Cedar order $number" ), range( 1, 7 ) );
	enter( $posts[1], array( 'hidden' => true ) );
	enter( $posts[3], array( 'hidden' => true ) );

	foreach ( array( 'cedar order', '"cedar order"' ) as $search ) {
		$pages = array_map( fn ( int $page ) => new WP_Query( array( 's' => $search, 'posts_per_page' => 2, 'paged' => $page ) ), array( 1, 2, 3 ) );

		expect( array_map( fn ( WP_Query $query ) => $query->post_count, $pages ) )->toBe( array( 2, 2, 1 ) )
			->and( $pages[0]->found_posts )->toBe( 5 )
			->and( $pages[0]->max_num_pages )->toBe( 3 );
	}
} );

it( 'goes on finding posts when all posts are hidden from search engines, which is no choice for one of them', function () {
	hide_all_posts();
	$posts = array( a_post( 'A walnut order form' ), a_post( 'Another walnut order form' ) );
	enter( $posts[1], array( 'description' => 'Something else was entered' ) );
	check_everything();

	expect_visitors_find( 'walnut', 'order', $posts );
} );

it( 'still finds a hidden post for those who work on the site', function () {
	$post = a_post( 'Thank you for your walnut order' );
	enter( $post, array( 'hidden' => true ) );

	foreach ( array( 'walnut', '%22walnut%20order%22' ) as $search ) {
		$list = "/wp-admin/edit.php?s=$search";
		// The editor looks for posts to link to with REST.
		$links = "/index.php?rest_route=/wp/v2/search&search=$search";

		expect( open_page( $list, user: 1 )['html'] )->toContain( 'Thank you for your walnut order' )
			->and( array_column( json_decode( open_page( $links, user: 1 )['html'], true ), 'id' ) )->toBe( array( $post ) )
			->and( json_decode( open_page( $links )['html'], true ) )->toBe( array() );
	}
} );

it( 'still finds it for them when nobody says which page asks', function ( string $search, string $from ) {
	$post = a_post( 'Thank you for your walnut order' );
	enter( $post, array( 'hidden' => true ) );

	$found = open_page( "/index.php?rest_route=/wp/v2/posts&$search", user: 1, from: $from )['html'];

	expect( array_column( json_decode( $found, true ), 'id' ) )->toBe( array( $post ) );
} )->with( array(
	'in the editor, from a browser that only says which site' => array( 'context=edit&search=%22walnut%20order%22', '/' ),
	'in an app'                                              => array( 'status=publish,draft&search=walnut', '' ),
) )->skip( fn () => has_seo_plugin( 'tsf' ), 'The SEO Framework hides its posts itself then.' );

it( 'hides a post on the site itself, also from those who work on it', function () {
	$shown  = a_post( 'A walnut order form' );
	$hidden = a_post( 'Thank you for your walnut order' );
	enter( $hidden, array( 'hidden' => true ) );

	foreach ( array( 'walnut', '%22walnut%20order%22' ) as $search ) {
		// As a theme asks that shows results while somebody types.
		$results = open_page( "/index.php?rest_route=/wp/v2/search&search=$search", user: 1, from: '/' )['html'];

		expect( array_column( json_decode( $results, true ), 'id' ) )->toBe( array( $shown ) );
	}
} );

it( 'hides a post where a page of the admin answers a form of the site', function ( int $user ) {
	a_post( 'A walnut order form' );
	enter( a_post( 'Thank you for your walnut order' ), array( 'hidden' => true ) );

	$results = open_page( '/wp-admin/admin-post.php?action=find&words=walnut', user: $user, from: '/' )['html'];

	expect( $results )->toContain( 'A walnut order form' )->not->toContain( 'Thank you' );
} )->with( array(
	'for a visitor'             => 0,
	'for who works on the site' => 1,
) );

it( 'believes no visitor who says that the editor asks', function ( string $address, string $from ) {
	a_post( 'A walnut order form' );
	enter( a_post( 'Thank you for your walnut order' ), array( 'hidden' => true ) );

	expect( open_page( $address, from: $from )['html'] )->toContain( 'A walnut order form' )->not->toContain( 'Thank you' );
} )->with( array(
	'by naming its page'                 => array( '/index.php?rest_route=/wp/v2/search&search=%22walnut%20order%22', '/wp-admin/post.php' ),
	'by naming no page, as an app would' => array( '/index.php?rest_route=/wp/v2/search&search=%22walnut%20order%22', '' ),
	'by its address'                     => array( '/wp-admin/admin-post.php?action=find&words=walnut&context=edit', '/' ),
) );

it( 'keeps a hidden page out when somebody searches for nothing, which shows all others', function ( string $address ) {
	a_comment_on( a_post( 'A walnut order form', more: array( 'post_type' => 'page' ) ) );
	$hidden = a_post( 'Thank you for your walnut order', more: array( 'post_type' => 'page' ) );
	a_comment_on( $hidden );
	enter( $hidden, array( 'hidden' => true ) );

	expect( open_page( $address )['html'] )->toContain( 'A walnut order form' )->not->toContain( 'Thank you' );
} )->with( array(
	'on the page of results'                         => array( '/?s=' ),
	'in its feed'                                    => array( '/?s=&feed=rss2' ),
	'in the feed of comments'                        => array( '/?s=&feed=comments-rss2' ),
	'with a text that is too long, which is nothing' => array( '/index.php?rest_route=/wp/v2/search&search=' . str_repeat( 'zebra', 340 ) ),
) );

it( 'keeps a hidden post out of the feed of the comments on what a search finds', function () {
	$shown  = a_post( 'A walnut order form' );
	$hidden = a_post( 'Thank you for your walnut order' );
	array_map( a_comment_on( ... ), array( $shown, $hidden ) );
	enter( $hidden, array( 'hidden' => true ) );

	foreach ( array( 'walnut', '%22walnut%20order%22', 'walnut&cat=1' ) as $search ) {
		expect( open_page( "/?s=$search&feed=comments-rss2" )['html'] )->toContain( 'A walnut order form' )->not->toContain( 'Thank you' );
	}
} );

it( 'shows the comments on a single post also when its address has words to look for', function () {
	$shown = a_post( 'A walnut order form' );
	a_comment_on( $shown );
	enter( a_post( 'Thank you for your walnut order' ), array( 'hidden' => true ) );

	foreach ( array( 'walnut', '%22walnut%20order%22' ) as $search ) {
		$address = wp_make_link_relative( add_query_arg( 's', $search, get_post_comments_feed_link( $shown ) ) );
		expect( open_page( $address )['html'] )->toContain( 'Nice.' );
	}
} );

it( 'keeps a hidden post out of a search that looks for the words itself, as the Store API of WooCommerce does', function () {
	$shown  = a_post( 'A walnut order form' );
	$hidden = a_post( 'Thank you for your walnut order' );
	enter( $hidden, array( 'hidden' => true ) );

	with_filter(
		'posts_clauses',
		fn ( array $clauses ) => array( 'where' => $clauses['where'] . " AND post_title LIKE '%walnut%'" ) + $clauses,
		fn () => expect( ( new WP_Query( array( 'search' => 'walnut', 'fields' => 'ids' ) ) )->posts )->toBe( array( $shown ) )
	);
} );

it( 'keeps a hidden post out of a search that another plugin has changed', function ( string $hook, Closure $change ) {
	$shown  = a_post( 'A walnut order form' );
	$hidden = a_post( 'Thank you for your walnut order' );
	array_map( a_comment_on( ... ), array( $shown, $hidden ) );
	enter( $hidden, array( 'hidden' => true ) );

	with_filter(
		$hook,
		$change,
		function () use ( $shown ) {
			$with_comments = new WP_Query( array( 's' => 'walnut', 'feed' => 'comments-rss2' ) );

			expect( found( 'walnut' ) )->toBe( array( $shown ) )
				->and( array_map( intval( ... ), wp_list_pluck( $with_comments->comments, 'comment_post_ID' ) ) )->toBe( array( $shown ) );
		}
	);
} )->with( array(
	'to find only whole words'    => array( 'posts_search', fn () => " AND post_title REGEXP '(^| )walnut( |$)'" ),
	'to find something else, too' => array( 'posts_where', fn ( string $where ) => "$where OR ( post_status = 'publish' AND post_title = 'Oak' )" ),
) );

it( 'keeps a hidden post out when the same query runs once more and another plugin has changed it by then', function () {
	$shown  = a_post( 'A walnut order form' );
	$hidden = a_post( 'Thank you for your walnut order' );
	enter( $hidden, array( 'hidden' => true ) );
	$query = new WP_Query( array( 's' => 'walnut', 'fields' => 'ids' ) );
	expect( $query->posts )->toBe( array( $shown ) );

	with_filter( 'posts_search', fn () => " AND post_title REGEXP 'walnut'", fn () => expect( $query->get_posts() )->toBe( array( $shown ) ) );
} );

it( 'keeps a hidden post out when the index breaks and WordPress answers after all', function () {
	$shown  = a_post( 'A walnut order form' );
	$hidden = a_post( 'Thank you for your walnut order' );
	enter( $hidden, array( 'hidden' => true ) );

	while_failing( '/ikes_fast_site_search_\d/', fn () => expect( found( 'walnut' ) )->toBe( array( $shown ) ) );
} );

it( 'lets a site decide otherwise for a post', function () {
	$shown  = a_post( 'A walnut order form' );
	$hidden = a_post( 'Thank you for your walnut order' );
	enter( $hidden, array( 'hidden' => true ) );

	with_filter(
		'ikes_fast_site_search_for_seo_hidden_posts',
		fn ( array $post_ids ) => array( ...array_diff( $post_ids, array( $hidden ) ), $shown ),
		function () use ( $shown, $hidden ) {
			do_action( 'ikes_fast_site_search_reindex', array( $shown, $hidden ) );
			end_request();

			expect_visitors_find( 'walnut', 'order', array( $hidden ) );
		}
	);
} )->skip( fn () => has_seo_plugin( 'tsf' ), 'The SEO Framework hides its posts from WordPress\'s own search itself.' );

it( 'goes on hiding posts when a filter gives back nothing by mistake', function () {
	$shown  = a_post( 'A walnut order form' );
	$hidden = a_post( 'Thank you for your walnut order' );
	enter( $hidden, array( 'hidden' => true ) );

	with_filter(
		'ikes_fast_site_search_for_seo_hidden_posts',
		fn () => null,
		function () use ( $shown, $hidden ) {
			do_action( 'ikes_fast_site_search_reindex', array( $shown, $hidden ) );
			end_request();

			expect_visitors_find( 'walnut', 'order', array( $shown ) );
		}
	);
} );

it( 'hides nothing from lists of posts', function () {
	$post = a_post( 'Thank you for your walnut order' );
	update_post_meta( $post, 'wood', 'dark walnut' );
	enter( $post, array( 'hidden' => true ) );

	expect( found( '', array( 's' => null ) ) )->toBe( array( $post ) )
		->and( found( '', array( 's' => null, 'meta_query' => array( array( 'key' => 'wood', 'value' => 'walnut', 'compare' => 'LIKE' ) ) ) ) )->toBe( array( $post ) );

	// The list of another plugin, which always hands over what was typed. The SEO Framework itself takes that for a search.
	has_seo_plugin( 'tsf' ) || expect( found( '' ) )->toBe( array( $post ) );
} );

it( 'finds nothing rather than a hidden post when it cannot look up which are hidden', function () {
	$shown  = a_post( 'A walnut order form' );
	$hidden = a_post( 'Thank you for your walnut order' );
	enter( $hidden, array( 'hidden' => true ) );

	while_failing( '/^SELECT post_id FROM/', fn () => expect( found( '"walnut order"' ) )->toBe( array() ) );

	expect( found( '"walnut order"' ) )->toBe( array( $shown ) );
} );

it( 'keeps a hidden post out of the index when it cannot read what the SEO plugin has for it', function () {
	$hidden = a_post( 'Thank you for your walnut order' );
	$other  = a_post( 'Oak chair' );
	enter( $hidden, array( 'hidden' => true ) );

	while_failing(
		'/^SELECT post_id, (meta_key, meta_value FROM .+ AND meta_key IN|robots_default)/',
		function () use ( $hidden, $other ) {
			wp_update_post( array( 'ID' => $hidden, 'post_title' => 'Thank you for your cherry order' ) );
			wp_update_post( array( 'ID' => $other, 'post_title' => 'Cherry chair' ) );
			end_request();
		}
	);

	expect( found( 'cherry' ) )->toBe( array() );

	hourly_check();
	expect( found( 'cherry' ) )->toBe( array( $other ) );
} );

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

it( 'finds a hidden page in the admin for those who only work on pages, and not for those who only have an account', function () {
	$page = a_post( 'Thank you for your walnut order', more: array( 'post_type' => 'page' ) );
	enter( $page, array( 'hidden' => true ) );
	$search = fn () => found_by_wordpress( 'walnut order', array( 'post_type' => 'page' ) );
	$log_in = fn ( string $role ) => wp_set_current_user( wp_insert_user( array( 'user_login' => $role, 'user_pass' => 'x', 'user_email' => "$role@example.test", 'role' => $role ) ) );
	add_role( 'page_editor', 'Page editor', array( 'read' => true, 'edit_pages' => true ) );

	try {
		$log_in( 'page_editor' );
		expect( $search() )->toBe( array() );
		set_current_screen( 'edit-page' );
		expect( $search() )->toBe( array( $page ) );

		// Another plugin may have a search on a page of the admin that everybody can open who is logged in.
		$log_in( 'subscriber' );
		expect( $search() )->toBe( array() );
	} finally {
		unset( $GLOBALS['current_screen'] );
		remove_role( 'page_editor' );
	}
} )->skip( fn () => has_seo_plugin( 'tsf' ), 'The SEO Framework hides its posts itself then.' );

it( 'finds a hidden page to link to for those who only work on pages, and not on the site itself', function ( string $address ) {
	$page = a_post( 'Thank you for your walnut order', more: array( 'post_type' => 'page' ) );
	enter( $page, array( 'hidden' => true ) );
	add_role( 'page_editor', 'Page editor', array( 'read' => true, 'edit_pages' => true ) );
	$editor = wp_insert_user( array( 'user_login' => 'pages', 'user_pass' => 'x', 'user_email' => 'pages@example.test', 'role' => 'page_editor' ) );
	$found  = fn ( int $user, string $from ) => array_column( json_decode( open_page( $address, user: $user, from: $from )['html'], true ), 'id' );

	try {
		expect( $found( $editor, '/wp-admin/post.php' ) )->toBe( array( $page ) )
			->and( $found( $editor, '' ) )->toBe( array( $page ) )
			->and( $found( $editor, '/' ) )->toBe( array() )
			->and( $found( 0, '/wp-admin/post.php' ) )->toBe( array() );
	} finally {
		remove_role( 'page_editor' );
	}
} )->with( array(
	'with the search of the editor' => '/index.php?rest_route=/wp/v2/search&subtype=page&search=%22walnut%20order%22',
	'in the list of pages'          => '/index.php?rest_route=/wp/v2/pages&search=%22walnut%20order%22',
) )->skip( fn () => has_seo_plugin( 'tsf' ), 'The SEO Framework hides its posts itself then.' );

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

it( 'hides a post from visitors where a page of the admin answers a form of the site', function () {
	a_post( 'A walnut order form' );
	enter( a_post( 'Thank you for your walnut order' ), array( 'hidden' => true ) );
	$results = fn ( int $user ) => open_page( '/wp-admin/admin-post.php?action=find&words=walnut', user: $user, from: '/' )['html'];

	expect( $results( 0 ) )->toContain( 'A walnut order form' )->not->toContain( 'Thank you' );
	expect( $results( 1 ) )->toContain( 'Thank you' );
} );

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

it( 'looks up hidden posts for a search with a part of a custom field only when WordPress answers it', function () {
	$shown  = a_post( 'A walnut order form' );
	$hidden = a_post( 'Thank you for your walnut order' );
	update_post_meta( $shown, 'wood', 'dark walnut' );
	update_post_meta( $hidden, 'wood', 'dark walnut' );
	enter( $hidden, array( 'hidden' => true ) );
	$dark    = array( 'meta_query' => array( array( 'key' => 'wood', 'value' => 'dark', 'compare' => 'LIKE' ) ) );
	$lookups = 0;
	$count   = function ( array $post_ids ) use ( &$lookups ) {
		++$lookups;
		return $post_ids;
	};

	with_filter(
		'ikes_fast_site_search_for_seo_hidden_posts',
		$count,
		function () use ( $dark, $shown, &$lookups ) {
			expect( found( 'walnut', $dark ) )->toBe( array( $shown ) )->and( $lookups )->toBe( 0 )
				->and( found( '"walnut order"', $dark ) )->toBe( array( $shown ) )->and( $lookups )->toBe( 1 );

			while_failing( '/ikes_fast_site_search_\d/', fn () => expect( found( 'walnut', $dark ) )->toBe( array( $shown ) ) );
			expect( $lookups )->toBe( 2 );
		}
	);
} );

// Such as WP Engine, for statements with more than 16,384 bytes.
it( 'keeps very many hidden posts out also where the host throws long statements away', function ( string $remark, bool $is_type_hidden ) {
	// Then the plugin has to know the type of each post.
	hide_all_posts( $is_type_hidden );
	$shown  = a_post( 'A walnut order form', more: array( 'post_type' => 'page' ) );
	$hidden = a_post( 'Thank you for your walnut order', more: array( 'post_type' => 'page' ) );
	enter( $hidden, array( 'hidden' => true ) );
	copy_post( $hidden, 12 );

	[ $found, $thrown_away ] = without_long_selects(
		fn () => array( found( '"walnut order"' ), found( 'walnut -lamp' ), found_by_wordpress( 'walnut order' ) ),
		$remark
	);

	expect( $found )->toBe( array( array( $shown ), array( $shown ), array( $shown ) ) )->and( $thrown_away )->toBe( array() );
} )->with( array(
	'without a word'       => '',
	'and leaves a remark' => '/* From [example.test/] in [/index.php] */',
) )->with( array(
	'by a choice for each'                     => false,
	'while another type is hidden as a whole' => true,
) )->skip( fn () => has_seo_plugin( 'tsf' ), 'The SEO Framework then sends such a list itself. TheSeoFrameworkTest has the same.' );

it( 'keeps many hidden posts out of a search that is long itself where the host throws long statements away', function ( string $more_words, int $asked_for ) {
	$text   = "Walnut order $more_words";
	$shown  = a_post( 'A walnut order form', $text );
	$hidden = a_post( 'Thank you for your walnut order', $text, array( 'import_id' => 1_000_000 ) );
	$other  = a_post( 'Thank you for your other walnut order', $text, array( 'import_id' => 1_001_000 ) );

	foreach ( array( $hidden, $other ) as $post ) {
		enter( $post, array( 'hidden' => true ) );
		copy_post( $post, 8 );
	}

	$only = $asked_for ? array( 'post__in' => array( $shown, ...range( $hidden, $hidden + $asked_for ) ) ) : array();

	[ $found, $thrown_away ] = without_long_selects( fn () => found( trim( "\"walnut order\" $more_words" ), $only ) );

	expect( $found )->toBe( array( $shown ) )->and( $thrown_away )->toBe( array() );
} )->with( array(
	// WordPress also orders by the words, so each of them is in the statement many times.
	'with a long word'          => array( str_repeat( 'nut', 480 ), 0 ),
	'among the posts of a list' => array( '', 1300 ),
) )->skip( fn () => has_seo_plugin( 'tsf' ), 'The SEO Framework then sends such a list itself.' );

it( 'looks for an earlier choice only among those of the same post', function () {
	enter( a_post( 'Thank you for your walnut order' ), array( 'hidden' => true ) );
	$statements = array();
	$note       = function ( string $sql ) use ( &$statements ): string {
		if ( str_contains( $sql, ' AS earlier ' ) ) {
			$statements[] = $sql;
		}

		return $sql;
	};
	with_filter( 'query', $note, fn () => found( '"walnut order"' ) );
	expect( $statements )->not->toBe( array() );

	foreach ( $statements as $sql ) {
		$tables = array_filter( $GLOBALS['wpdb']->get_results( "EXPLAIN $sql", ARRAY_A ), fn ( array $table ) => $table['table'] === 'earlier' );

		// A database that could go by the name of the field would sometimes do so, and read those of all posts for each post.
		expect( $tables )->not->toBe( array() )->and( implode( ' ', array_column( $tables, 'possible_keys' ) ) )->toContain( 'post_id' )->not->toContain( 'meta_key' );
	}
} );

it( 'looks again when WordPress has kept what it found before', function ( int $copies ) {
	$shown  = a_post( 'A walnut order form' );
	$other  = a_post( 'Another walnut order form' );
	$hidden = a_post( 'Thank you for your walnut order' );
	enter( $hidden, array( 'hidden' => true ) );
	copy_post( $hidden, $copies );
	$found = fn () => found( '"order form"', array( 'orderby' => 'ID', 'order' => 'ASC' ) );
	expect( $found() )->toBe( array( $shown, $other ) );

	choose_unnoticed( $other, true );

	expect( $found() )->toBe( array( $shown ) );
} )->with( array(
	'with few hidden posts' => 1,
	'with very many'        => 11,
) );

it( 'goes by the first choice when a post has two, as the SEO plugin does', function () {
	$shown  = a_post( 'A walnut order form' );
	$hidden = a_post( 'Thank you for your walnut order' );
	choose_unnoticed( $shown, false );
	choose_unnoticed( $shown, true );
	choose_unnoticed( $hidden, true );
	choose_unnoticed( $hidden, false );
	do_action( 'ikes_fast_site_search_reindex', array( $shown, $hidden ) );
	end_request();

	expect_visitors_find( 'walnut', 'order', array( $shown ) );
} )->skip( fn () => has_seo_plugin( 'aioseo' ) || has_seo_plugin( 'tsf' ), 'AllInOneSeoTest has the same, and The SEO Framework itself goes by any of them.' );

it( 'goes by the field that the SEO plugin reads when a post has another one with the same name in capitals', function ( bool $is_hidden ) {
	$post = a_post( 'A walnut order form' );
	choose_unnoticed( $post, ! $is_hidden, in_capitals: true );
	choose_unnoticed( $post, $is_hidden );
	do_action( 'ikes_fast_site_search_reindex', $post );
	end_request();

	expect_visitors_find( 'walnut', 'order', $is_hidden ? array() : array( $post ) );
} )->with( array(
	'which hides it' => true,
	'which shows it' => false,
) )->skip( fn () => has_seo_plugin( 'aioseo' ) || has_seo_plugin( 'tsf' ), 'All in One SEO has a table of its own, and The SEO Framework itself goes by any of them.' );

it( 'takes only that for a choice which the SEO plugin takes for one, and not the same in capitals', function () {
	$post = a_post( 'A walnut order form' );
	choose_unnoticed( $post, true );
	$GLOBALS['wpdb']->query( "UPDATE {$GLOBALS['wpdb']->postmeta} SET meta_value = UPPER( meta_value ) WHERE post_id = $post" );
	wp_cache_flush();
	do_action( 'ikes_fast_site_search_reindex', $post );
	end_request();

	expect_visitors_find( 'walnut', 'order', array( $post ) );
} )->skip( fn () => ! in_array( seo_plugins()[0], array( 'rankmath', 'seopress' ), true ), 'The choices of the others are numbers.' );

it( 'lets a site decide otherwise for some of very many posts', function () {
	$shown = a_post( 'A walnut order form' );
	$other = a_post( 'Another walnut order form' );
	$first = a_post( 'Thank you for your walnut order' );
	enter( $first, array( 'hidden' => true ) );
	copy_post( $first, 12 );
	$change = fn ( array $post_ids ) => array( ...array_diff( $post_ids, array( $first, $first + 7 ) ), $other );
	$search = fn () => found_by_wordpress( 'walnut order', array( 'orderby' => 'ID', 'order' => 'ASC' ) );

	[ $found, $thrown_away ] = without_long_selects( fn () => with_filter( 'ikes_fast_site_search_for_seo_hidden_posts', $change, $search ) );

	expect( $found )->toBe( array( $shown, $first, $first + 7 ) )->and( $thrown_away )->toBe( array() );
} )->skip( fn () => has_seo_plugin( 'tsf' ), 'The SEO Framework hides its posts from WordPress\'s own search itself.' );

it( 'finds nothing rather than a hidden post when a site hides too many others for a host that throws long statements away', function () {
	a_post( 'A walnut order form' );
	$first = a_post( 'Thank you for your walnut order' );
	enter( $first, array( 'hidden' => true ) );
	copy_post( $first, 10 );
	$change = fn ( array $post_ids ) => array( ...$post_ids, ...range( $first + 5000, $first + 9000 ) );

	// WordPress then takes the rows of the statement before, which was for the hidden posts.
	[ $found ] = without_long_selects( fn () => with_filter( 'ikes_fast_site_search_for_seo_hidden_posts', $change, fn () => found_by_wordpress( 'walnut order' ) ) );

	expect( $found )->toBe( array() );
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

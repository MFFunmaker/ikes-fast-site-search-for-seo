<?php

/**
 * The same tests run with each SEO plugin. So these do what an owner does with whichever is active, through the functions or
 * the REST routes of that plugin.
 */

/**
 * @return list<string> The SEO plugins that are active.
 */
function seo_plugins(): array {
	return array_keys(
		array_filter(
			array(
				'yoast'    => defined( 'WPSEO_VERSION' ),
				'rankmath' => defined( 'RANK_MATH_VERSION' ),
				'aioseo'   => defined( 'AIOSEO_VERSION' ),
				'seopress' => defined( 'SEOPRESS_VERSION' ),
				'tsf'      => defined( 'THE_SEO_FRAMEWORK_VERSION' ),
			)
		)
	);
}

function has_seo_plugin( string $name ): bool {
	return in_array( $name, seo_plugins(), true );
}

/**
 * @return list<string> As WordPress names them on the Plugins screen.
 */
function seo_plugin_files(): array {
	$active = is_multisite() ? array_keys( get_site_option( 'active_sitewide_plugins' ) ) : get_option( 'active_plugins' );

	return array_values( array_filter( $active, fn ( string $file ) => ! str_starts_with( $file, 'ikes-fast-site-search' ) ) );
}

/**
 * The free version of The SEO Framework has none.
 */
function has_keyphrases(): bool {
	return seo_plugins() !== array( 'tsf' );
}

/**
 * In a real request Fast Site Search changes a search before this plugin does. new_request() turns that around, because it
 * gives Fast Site Search its hooks anew. Then this plugin would take hidden posts out of what the index finds, and nobody would
 * notice that they are in it.
 */
function put_our_part_last(): void {
	$is_ours = fn ( array $listener ) => $listener['function'] instanceof Closure
		&& str_starts_with( (string) ( new ReflectionFunction( $listener['function'] ) )->getClosureScopeClass()?->getName(), 'IkesFastSiteSearchForSeo\\' );

	uasort( $GLOBALS['wp_filter']['posts_clauses_request']->callbacks[ PHP_INT_MAX ], fn ( array $one, array $other ) => $is_ours( $one ) <=> $is_ours( $other ) );
}

/**
 * An empty site called Furniture House, with the usual settings of the SEO plugin.
 */
function empty_seo_site(): void {
	global $wpdb;

	if ( has_seo_plugin( 'aioseo' ) ) {
		$wpdb->query( "DELETE FROM {$wpdb->prefix}aioseo_posts" );
	}

	update_option( 'blogname', 'Furniture House' );
	hide_all_posts( false );
	empty_site();
}

/**
 * Enters something for a post in the SEO plugin, as somebody who may edit it.
 *
 * @param array{hidden?: bool, keyphrases?: list<string>, title?: string, description?: string} $entry  In a text, {title}
 *     is where the plugin puts the title of the post, and {site} is where it puts the name of the site.
 * @param string|null                                                                          $plugin The first one that
 *     is active, unless there are two.
 */
function enter( int $post_id, array $entry, ?string $plugin = null ): void {
	$user = get_current_user_id();
	wp_set_current_user( 1 );
	( 'enter_in_' . ( $plugin ?? seo_plugins()[0] ) )( $post_id, $entry );
	wp_set_current_user( $user );
	end_request();
}

function enter_in_yoast( int $post_id, array $entry ): void {
	$entry = with_placeholders( $entry, '%%title%% %%page%% %%sep%%', '%%sitename%%' );

	if ( isset( $entry['hidden'] ) ) {
		WPSEO_Meta::set_value( 'meta-robots-noindex', $entry['hidden'] ? '1' : '0', $post_id );
	}

	foreach ( array( 'focuskw' => $entry['keyphrases'][0] ?? null, 'title' => $entry['title'] ?? null, 'metadesc' => $entry['description'] ?? null ) as $key => $text ) {
		if ( $text !== null ) {
			WPSEO_Meta::set_value( $key, $text, $post_id );
		}
	}
}

function enter_in_rankmath( int $post_id, array $entry ): void {
	$entry = with_placeholders( $entry, '%title% %page% %sep%', '%sitename%' );

	rest(
		'POST',
		'/rankmath/v1/updateMeta',
		array(
			'objectID'   => $post_id,
			'objectType' => 'post',
			'meta'       => array_filter(
				array(
					'rank_math_robots'        => isset( $entry['hidden'] ) ? array( $entry['hidden'] ? 'noindex' : 'index' ) : null,
					'rank_math_focus_keyword' => isset( $entry['keyphrases'] ) ? implode( ',', $entry['keyphrases'] ) : null,
					'rank_math_title'         => $entry['title'] ?? null,
					'rank_math_description'   => $entry['description'] ?? null,
				),
				fn ( $value ) => $value !== null
			),
		)
	);
}

function enter_in_aioseo( int $post_id, array $entry ): void {
	$entry = with_placeholders( $entry, '#post_title #separator_sa', '#site_title' );
	$data  = array( 'id' => $post_id ) + array_intersect_key( $entry, array( 'title' => 1, 'description' => 1 ) );

	if ( isset( $entry['hidden'] ) ) {
		$data += array( 'default' => ! $entry['hidden'], 'noindex' => $entry['hidden'] );
	}

	if ( isset( $entry['keyphrases'] ) ) {
		$data += array(
			'focus_keyword'       => $entry['keyphrases'][0] ?? '',
			'additional_keywords' => array_map( fn ( string $word ) => array( 'word' => $word, 'score' => 0 ), array_slice( $entry['keyphrases'], 1 ) ),
		);
	}

	rest( 'POST', '/aioseo/v1/post', $data );
}

function enter_in_seopress( int $post_id, array $entry ): void {
	$entry = with_placeholders( $entry, '%%post_title%% %%sep%%', '%%sitetitle%%' );

	if ( isset( $entry['hidden'] ) ) {
		rest( 'PUT', "/seopress/v1/posts/$post_id/meta-robot-settings", array( '_seopress_robots_index' => $entry['hidden'] ? 'yes' : '' ) );
	}

	if ( isset( $entry['keyphrases'] ) ) {
		rest( 'PUT', "/seopress/v1/posts/$post_id/target-keywords", array( '_seopress_analysis_target_kw' => implode( ',', $entry['keyphrases'] ) ) );
	}

	if ( isset( $entry['title'] ) || isset( $entry['description'] ) ) {
		rest( 'PUT', "/seopress/v1/posts/$post_id/title-description-metas", array_intersect_key( $entry, array( 'title' => 1, 'description' => 1 ) ) );
	}
}

function enter_in_tsf( int $post_id, array $entry ): void {
	// It has no placeholders.
	$entry = with_placeholders( $entry, '', '' );

	foreach ( array( 'hidden' => 'exclude_local_search', 'title' => '_genesis_title', 'description' => '_genesis_description' ) as $name => $item ) {
		if ( isset( $entry[ $name ] ) ) {
			The_SEO_Framework\Data\Plugin\Post::update_single_meta_item( $item, $name === 'hidden' ? (int) $entry[ $name ] : trim( $entry[ $name ] ), $post_id );
		}
	}
}

/**
 * Writes a choice straight into the database, as a script does that tells nobody. So a post can also have two of them.
 *
 * @param bool $in_capitals Writes the name of the custom field in capitals. Most databases take it for the same one, but not
 *     the SEO plugins.
 */
function choose_unnoticed( int $post_id, bool $is_hidden, bool $in_capitals = false ): void {
	global $wpdb;

	if ( has_seo_plugin( 'aioseo' ) ) {
		$wpdb->insert( $wpdb->prefix . 'aioseo_posts', array( 'post_id' => $post_id, 'robots_default' => 0, 'robots_noindex' => (int) $is_hidden, 'created' => '2026-01-01 00:00:00', 'updated' => '2026-01-01 00:00:00' ) );
		return;
	}

	[ $key, $value ] = match ( seo_plugins()[0] ) {
		'yoast'    => array( '_yoast_wpseo_meta-robots-noindex', $is_hidden ? '1' : '2' ),
		'rankmath' => array( 'rank_math_robots', serialize( array( $is_hidden ? 'noindex' : 'index' ) ) ),
		'seopress' => array( '_seopress_robots_index', $is_hidden ? 'yes' : '' ),
		'tsf'      => array( 'exclude_local_search', $is_hidden ? '1' : '0' ),
	};
	$wpdb->insert( $wpdb->postmeta, array( 'post_id' => $post_id, 'meta_key' => $in_capitals ? strtoupper( $key ) : $key, 'meta_value' => $value ) );
}

/**
 * Copies the newest post as it is in the database, with all that was entered for it. That takes a second for thousands. The
 * copies aren't in the index after this.
 *
 * @param int $times How often to have twice as many of them.
 */
function copy_post( int $post_id, int $times ): void {
	global $wpdb;

	$tables = array( $wpdb->posts => 'ID', $wpdb->postmeta => 'post_id' ) + ( has_seo_plugin( 'aioseo' ) ? array( $wpdb->prefix . 'aioseo_posts' => 'post_id' ) : array() );

	foreach ( range( 1, $times ) as $time ) {
		$many = 2 ** ( $time - 1 );
		$last = $post_id + $many - 1;

		foreach ( $tables as $table => $key ) {
			$columns = array_diff( $wpdb->get_col( "DESCRIBE $table" ), array( 'meta_id', 'id' ) );
			$values  = array_map( fn ( string $column ) => $column === $key ? "`$column` + $many" : "`$column`", $columns );
			$wpdb->query( "INSERT INTO $table (`" . implode( '`,`', $columns ) . '`) SELECT ' . implode( ',', $values ) . " FROM $table WHERE `$key` BETWEEN $post_id AND $last" );
		}
	}

	wp_cache_flush();
}

/**
 * What these plugins save all the time beside what is in the index.
 */
function save_something_else( int $post_id, int $score ): void {
	wp_set_current_user( 1 );

	match ( seo_plugins()[0] ) {
		'yoast'    => array_map( fn ( string $key ) => WPSEO_Meta::set_value( $key, (string) $score, $post_id ), array( 'linkdex', 'content_score', 'canonical' ) ),
		'rankmath' => array(
			rest( 'POST', '/rankmath/v1/updateSeoScore', array( 'postScores' => array( $post_id => $score ) ) ),
			rest( 'POST', '/rankmath/v1/updateMeta', array( 'objectID' => $post_id, 'objectType' => 'post', 'meta' => array( 'rank_math_facebook_title' => "Score $score" ) ) ),
		),
		'aioseo'   => array(
			rest( 'POST', "/aioseo/v1/truseo/posts/$post_id", array( 'seo_score' => $score ) ),
			rest( 'POST', '/aioseo/v1/post', array( 'id' => $post_id, 'og_title' => "Score $score" ) ),
		),
		'seopress' => array(
			rest( 'POST', "/seopress/v1/posts/$post_id/content-analysis", array( 'score' => $score, 'internal_links' => array(), 'outbound_links' => array() ) ),
			rest( 'PUT', "/seopress/v1/posts/$post_id/social-settings", array( '_seopress_social_fb_title' => "Score $score" ) ),
		),
		'tsf'      => array_map( fn ( string $item ) => The_SEO_Framework\Data\Plugin\Post::update_single_meta_item( $item, $score, $post_id ), array( '_genesis_noindex', '_open_graph_title' ) ),
	};

	wp_set_current_user( 0 );
	end_request();
}

function with_placeholders( array $entry, string $title, string $site ): array {
	return array_map( fn ( mixed $value ) => is_string( $value ) ? strtr( $value, array( '{title}' => $title, '{site}' => $site ) ) : $value, $entry );
}

/**
 * Tells search engines not to show any post, as the usual setting for all of them.
 */
function hide_all_posts( bool $are_hidden = true ): void {
	if ( has_seo_plugin( 'yoast' ) ) {
		WPSEO_Options::set( 'noindex-post', $are_hidden );
	}

	if ( has_seo_plugin( 'rankmath' ) ) {
		$titles = array( 'pt_post_custom_robots' => $are_hidden ? 'on' : 'off', 'pt_post_robots' => array( $are_hidden ? 'noindex' : 'index' ) );
		RankMath\Helper::update_all_settings( null, $titles + (array) get_option( 'rank-math-options-titles' ), null );
	}

	if ( has_seo_plugin( 'aioseo' ) ) {
		aioseo()->dynamicOptions->searchAppearance->postTypes->post->advanced->robotsMeta->default = ! $are_hidden;
		aioseo()->dynamicOptions->searchAppearance->postTypes->post->advanced->robotsMeta->noindex = $are_hidden;
		aioseo()->dynamicOptions->save( true );
	}

	if ( has_seo_plugin( 'seopress' ) ) {
		$titles = (array) get_option( 'seopress_titles_option_name' );
		$titles['seopress_titles_single_titles']['post']['noindex'] = $are_hidden ? '1' : '';
		update_option( 'seopress_titles_option_name', $titles );
	}

	if ( has_seo_plugin( 'tsf' ) ) {
		The_SEO_Framework\Data\Plugin::update_option( 'noindex_post_types', $are_hidden ? array( 'post' => 1 ) : array() );
	}
}

function a_comment_on( int $post_id ): void {
	wp_insert_comment( array( 'comment_post_ID' => $post_id, 'comment_author' => 'Visitor', 'comment_content' => 'Nice.', 'comment_approved' => 1 ) );
}

/**
 * Asks a REST route of the site.
 */
function rest( string $method, string $route, array $params, array $files = array() ): mixed {
	$request = new WP_REST_Request( $method, $route );
	$request->set_header( 'Content-Type', 'application/json' );
	$request->set_body( wp_json_encode( $params ) );
	$request->set_file_params( $files );
	$response = rest_do_request( $request );

	if ( $response->is_error() || $response->get_status() >= 300 ) {
		throw new RuntimeException( "$method $route: " . wp_json_encode( $response->get_data() ) );
	}

	return $response->get_data();
}

/**
 * @return list<int> The posts that something has the index read again, for a reason that WordPress doesn't know of.
 */
function asked_for( Closure $work ): array {
	$asked = array();

	with_filter(
		'ikes_fast_site_search_reindex',
		function ( int|array $post_ids ) use ( &$asked ) {
			array_push( $asked, ...(array) $post_ids );
			return $post_ids;
		},
		$work
	);

	return array_values( array_unique( $asked ) );
}

/**
 * Opens an address of the site in a process of its own.
 *
 * @param array<string, mixed> $post    What a form sends.
 * @param int                  $user    Who is logged in.
 * @param list<string>         $without Plugins that aren't active in this request.
 * @param string|null          $from    The page that asks, or nothing for an app. Who is logged in usually works in the admin.
 *
 * @return array{html: string, files: list<string>, queries: list<array{string, string}>, fields: array<string, int>, hooks: list<string>} What
 *     the visitor sees, the files that were loaded, the statements and who asked for each, the fields that this plugin
 *     announces with their versions, and the hooks that it listens to.
 */
function open_page( string $address, array $post = array(), int $user = 0, array $without = array(), ?string $from = null ): array {
	$from  ??= $user ? '/wp-admin/post.php' : '/';
	$process = proc_open( array( PHP_BINARY, '-d', 'memory_limit=1G', '-d', 'display_errors=stderr', __DIR__ . '/request.php' ), array( array( 'pipe', 'r' ), array( 'pipe', 'w' ), STDERR ), $pipes );
	fwrite( $pipes[0], json_encode( array( 'site' => untrailingslashit( ABSPATH ), 'address' => $address, 'post' => $post, 'user' => $user, 'without' => $without, 'from' => $from ) ) );
	fclose( $pipes[0] );
	$answer = stream_get_contents( $pipes[1] );
	proc_close( $process );

	// It may have changed anything.
	wp_cache_flush();

	return json_decode( $answer, true ) ?? throw new RuntimeException( "$address gave no answer: $answer" );
}

/**
 * Has WordPress do scheduled work, in a process of its own.
 *
 * @param list<string> $without Plugins that aren't active then.
 */
function do_scheduled( string $hook, array $without = array() ): void {
	// On a new site WordPress may still be waiting for a call to itself, which nothing answers.
	delete_transient( 'doing_cron' );
	wp_schedule_single_event( time() - 60, $hook );
	open_page( '/wp-cron.php', without: $without );
}

/**
 * What a visitor finds, in a process of its own. Some SEO plugins remember for a whole request what they leave out.
 *
 * @param array<string, mixed> $more Other parts of the address, such as "paged".
 *
 * @return array{titles: list<string>, totals: string} The titles on this page of the results, and "6 found on 2 pages".
 */
function visitor_finds( string $search, array $more = array() ): array {
	$html = open_page( '/?' . http_build_query( array( 's' => $search, 'orderby' => 'ID', 'order' => 'ASC' ) + $more ) )['html'];
	preg_match_all( '/<h2>(.*?)<\/h2>/', $html, $titles );
	preg_match( '/\d+ found on \d+ pages/', $html, $totals );

	return array( 'titles' => $titles[1], 'totals' => $totals[0] );
}

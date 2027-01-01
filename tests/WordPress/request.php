<?php

/**
 * Opens an address of the test site in a process of its own, through the same files as a web server. open_page() in helpers.php
 * tells it which one, and gets back what the visitor sees and what it took.
 */

PHP_SAPI === 'cli' || exit;

$request = json_decode( stream_get_contents( STDIN ), true );
$site    = $request['site'];
$address = parse_url( $request['address'] );
$file    = str_ends_with( $address['path'], '.php' ) ? $address['path'] : '/index.php';

parse_str( $address['query'] ?? '', $_GET );
$_POST    = $request['post'];
$_REQUEST = $_GET + $_POST;
$_SERVER  = array(
	'HTTP_HOST'       => 'example.test',
	'HTTP_REFERER'    => $request['from'] ? 'http://example.test' . $request['from'] : '',
	'SERVER_NAME'     => 'example.test',
	'SERVER_PROTOCOL' => 'HTTP/1.1',
	'REMOTE_ADDR'     => '127.0.0.1',
	'REQUEST_METHOD'  => $_POST ? 'POST' : 'GET',
	'REQUEST_URI'     => $request['address'],
	'QUERY_STRING'    => $address['query'] ?? '',
	'SCRIPT_NAME'     => $file,
	'SCRIPT_FILENAME' => $site . $file,
	'PHP_SELF'        => $file,
) + $_SERVER;

define( 'SAVEQUERIES', true );
define( 'DISABLE_WP_CRON', true );
define( 'WP_HTTP_BLOCK_EXTERNAL', true );
define( 'RANK_MATH_REGISTRATION_SKIP', true );

// WordPress takes hooks from here that are set before it starts.
$listen    = static fn ( Closure $listener ) => array( 99 => array( array( 'accepted_args' => 1, 'function' => $listener ) ) );
// A search form as some themes have it, which wp-admin/admin-post.php answers.
$form      = $listen(
	static function (): void {
		query_posts( array( 's' => $_GET['words'] ) );
		require __DIR__ . '/template.php';
	}
);
$wp_filter = array(
	'option_active_plugins'                => $listen( static fn ( $plugins ) => array_values( array_diff( (array) $plugins, $request['without'] ) ) ),
	'site_option_active_sitewide_plugins'  => $listen( static fn ( $plugins ) => array_diff_key( (array) $plugins, array_flip( $request['without'] ) ) ),
	'template_include'                     => $listen( static fn () => __DIR__ . '/template.php' ),
	'admin_post_find'                      => $form,
	'admin_post_nopriv_find'               => $form,
);

if ( $request['user'] ) {
	$wp_filter['determine_current_user'] = $listen( static fn () => $request['user'] );

	// Whether somebody is logged in and has come from the right form is WordPress's own business. But a form that nobody has sent must
	// not look like one, or an SEO plugin saves its empty fields.
	function auth_redirect() {}

	function wp_verify_nonce( $nonce ) {
		return $nonce ? 1 : false;
	}
}

$html = '';
ob_start(
	static function ( string $output ) use ( &$html ): string {
		$html .= $output;
		return '';
	}
);

// WordPress does its last work when PHP ends. This runs before that, and what it registers now runs after it.
register_shutdown_function(
	static function () use ( &$html ): void {
		register_shutdown_function(
			static function () use ( &$html ): void {
				while ( ob_get_level() ) {
					ob_end_flush();
				}

				$is_ours = static fn ( array $listener ) => $listener['function'] instanceof Closure
					&& str_starts_with( (string) ( new ReflectionFunction( $listener['function'] ) )->getClosureScopeClass()?->getName(), 'IkesFastSiteSearchForSeo\\' );
				$hooks   = array_keys( array_filter( $GLOBALS['wp_filter'], static fn ( WP_Hook $hook ) => array_filter( array_merge( ...$hook->callbacks ), $is_ours ) ) );
				sort( $hooks );
				// Another add-on can be on this site too.
				$fields = array_filter( apply_filters( 'ikes_fast_site_search_added_fields', array() ), static fn ( string $name ) => str_starts_with( $name, 'seo_' ), ARRAY_FILTER_USE_KEY );

				echo json_encode(
					array(
						'html'    => $html,
						'files'   => get_included_files(),
						'queries' => array_map( static fn ( array $query ) => array( $query[0], $query[2] ), $GLOBALS['wpdb']->queries ?? array() ),
						'fields'  => array_map( static fn ( array $field ) => $field['version'], $fields ),
						'hooks'   => $hooks,
					),
					JSON_INVALID_UTF8_SUBSTITUTE
				);
			}
		);
	}
);

chdir( dirname( $site . $file ) );
require $site . $file;

<?php

namespace IkesFastSiteSearchForSeo;

use Closure;
use IkesFastSiteSearchForSeo\Seo\Domain\SeoPlugins;
use IkesFastSiteSearchForSeo\Seo\Infrastructure\AllInOneSeo;
use IkesFastSiteSearchForSeo\Seo\Infrastructure\RankMath;
use IkesFastSiteSearchForSeo\Seo\Infrastructure\SeoPress;
use IkesFastSiteSearchForSeo\Seo\Infrastructure\TheSeoFramework;
use IkesFastSiteSearchForSeo\Seo\Infrastructure\YoastSeo;
use IkesFastSiteSearchForSeo\Seo\WordPress\HiddenPosts;
use IkesFastSiteSearchForSeo\Seo\WordPress\IndexedPosts;
use IkesFastSiteSearchForSeo\Seo\WordPress\Notice;
use Throwable;
use WeakMap;
use WP_Query;
use WP_REST_Request;

/**
 * Connects Fast Site Search with the SEO plugin of the site.
 *
 * On most pages nothing has to be done, and then this is the only class that is loaded. So all hooks are here, and they load
 * the other classes when there is something to do.
 */
final readonly class Plugin {

	/** The first version of Fast Site Search that has the hooks for this. */
	private const string NEEDED_VERSION = '0.1.0';

	/** Who knows an SEO plugin, by the constant that shows that it is active. */
	private const array SEO_PLUGINS = array(
		'WPSEO_VERSION'             => YoastSeo::class,
		'RANK_MATH_VERSION'         => RankMath::class,
		'AIOSEO_VERSION'            => AllInOneSeo::class,
		'SEOPRESS_VERSION'          => SeoPress::class,
		'THE_SEO_FRAMEWORK_VERSION' => TheSeoFramework::class,
	);

	/** The custom fields of these plugins. All others need no further look. */
	private const string CUSTOM_FIELDS = '/^(?:_yoast_wpseo_|rank_math_|_seopress_|_genesis_|exclude_local_search$)/';

	public function boot(): void {
		// Not before all plugins are loaded.
		add_action( 'plugins_loaded', $this->start( ... ) );
	}

	private function start(): void {
		$active = array_filter( self::SEO_PLUGINS, defined( ... ), ARRAY_FILTER_USE_KEY );

		if ( ! defined( 'IkesFastSiteSearch\VERSION' ) || version_compare( \IkesFastSiteSearch\VERSION, self::NEEDED_VERSION, '<' ) ) {
			$this->say( fn () => Notice::about_fast_site_search( self::NEEDED_VERSION ) );
		} elseif ( ! $active ) {
			$this->say( Notice::about_seo_plugins( ... ) );
		} else {
			$this->connect( $active );
		}
	}

	/**
	 * @param Closure(): void $notice
	 */
	private function say( Closure $notice ): void {
		add_action( 'load-plugins.php', fn () => add_action( 'all_admin_notices', $notice ) );
	}

	/**
	 * @param non-empty-array<string, class-string> $active
	 */
	private function connect( array $active ): void {
		$plugins = array_map( fn ( string $class_name ) => self::once( fn () => new $class_name() ), $active );
		$seo     = self::once( fn () => new SeoPlugins( ...array_map( fn ( Closure $plugin ) => $plugin(), array_values( $plugins ) ) ) );
		$hidden  = self::once( fn () => new HiddenPosts( $seo() ) );
		$posts   = self::once( fn () => new IndexedPosts( $seo(), $hidden() ) );

		add_filter( 'ikes_fast_site_search_added_fields', fn ( mixed $fields ) => (array) $fields + self::fields( array_keys( $active ) ) );
		add_filter( 'ikes_fast_site_search_post_ids', fn ( mixed $post_ids ) => $posts()->among( (array) $post_ids ) );
		add_filter( 'ikes_fast_site_search_batch_fields', fn ( mixed $fields, mixed $post_ids ) => $posts()->with_texts( (array) $fields, (array) $post_ids ), 10, 2 );

		$this->hide( $hidden );

		$by_field = fn ( mixed $meta_ids, mixed $post_id, mixed $key ) => preg_match( self::CUSTOM_FIELDS, (string) $key ) ? $seo()->posts_changed_by( (string) $key, (int) $post_id ) : array();

		// Some plugins save empty fields for a post that has none yet.
		$this->follow( 'added_post_meta', fn ( mixed $meta_id, mixed $post_id, mixed $key, mixed $value ) => $value || is_numeric( $value ) ? $by_field( $meta_id, $post_id, $key ) : array() );
		$this->follow( 'updated_post_meta', $by_field );
		$this->follow( 'delete_post_meta', $by_field );
		// A field may be about to get another name. After that, WordPress tells only the new one.
		$this->follow(
			'update_post_metadata_by_mid',
			function ( mixed $check, mixed $meta_id, mixed $value, mixed $new_key ) use ( $by_field ): array {
				$field = is_string( $new_key ) ? get_metadata_by_mid( 'post', (int) $meta_id ) : false;

				return $field && $field->meta_key !== $new_key ? $by_field( $meta_id, $field->post_id, $field->meta_key ) : array();
			}
		);

		// Something may be hidden while nobody is watching: by a script that writes straight into the database, or while one of these
		// plugins is off for a moment. So once an hour all hidden posts are read again, which takes them out of the index.
		$this->follow( 'ikes_fast_site_search_check', fn () => $hidden()->all() );

		foreach ( $plugins as $constant => $plugin ) {
			foreach ( self::other_changes( self::SEO_PLUGINS[ $constant ], $plugin ) as $hook => $changed_posts ) {
				$this->follow( $hook, $changed_posts );
			}
		}
	}

	/**
	 * Leaves the hidden posts out of all searches that the index doesn't answer. It doesn't have these posts, but WordPress
	 * would find them.
	 *
	 * @param Closure(): HiddenPosts $hidden
	 */
	private function hide( Closure $hidden ): void {
		$by_index = new WeakMap();
		// The first of the conditions with which WordPress looks for the words itself.
		$word_in = new WeakMap();

		add_filter(
			'ikes_fast_site_search_answers',
			function ( mixed $answers, WP_Query $query ) use ( $by_index ): mixed {
				$by_index[ $query ] = (bool) $answers;

				return $answers;
			},
			PHP_INT_MAX,
			2
		);

		add_filter(
			'posts_search',
			function ( mixed $search, mixed $query ) use ( $word_in ): mixed {
				if ( $query instanceof WP_Query ) {
					$word_in[ $query ] = preg_match( '/[\w.]+ LIKE \'(?:[^\'\\\\]|\\\\.)*\'/', (string) $search, $first ) ? $first[0] : (string) $search;
				}

				return $search;
			},
			PHP_INT_MAX,
			2
		);

		$without_hidden = function ( mixed $where, mixed $query, array $clauses = array() ) use ( $by_index, $word_in, $hidden ): mixed {
			if ( ! $query instanceof WP_Query ) {
				return $where;
			}

			// The index may have failed after it was asked. Then WordPress still looks for the words.
			$is_by_index = ( $by_index[ $query ] ?? false ) && ! str_contains( (string) $where, $word_in[ $query ] ?? '' );
			// The same query can run again, and then maybe without the index.
			unset( $by_index[ $query ] );

			$words     = (string) $query->get( 's' );
			$is_search = match ( true ) {
				// Who searches for nothing gets everything, also pages that are in no list of the site. A text that is too long for
				// WordPress is nothing as well. But a list that hands over what was typed is no search as long as that is nothing.
				$words === '' && $query->is_search() && ( $query->is_main_query() || ! empty( $query->query['s'] ) ) => true,
				$is_by_index  => false,
				// WordPress looks for the words, or another plugin in its own way.
				$words !== '' => true,
				// WooCommerce's Store API gives them another name.
				default       => $query->get( 'search' ) !== '' && str_contains( (string) $where, ' LIKE ' ),
			};

			return $is_search ? $hidden()->left_out_of( (string) $where, $query, $clauses ) : $where;
		};

		// Fast Site Search does its part first, because it was there first.
		add_filter( 'posts_clauses_request', fn ( mixed $clauses, mixed $query ) => array( 'where' => $without_hidden( $clauses['where'] ?? '', $query, (array) $clauses ) ) + (array) $clauses, PHP_INT_MAX, 2 );
		// For the feed of the comments on what a search finds, WordPress looks for the words itself, before all that. The comments
		// on a single post come later, when that post was found, and their statement doesn't know the posts.
		add_filter( 'comment_feed_where', fn ( mixed $where, mixed $query ) => $query instanceof WP_Query && $query->is_singular() ? $where : $without_hidden( $where, $query ), PHP_INT_MAX, 2 );
	}

	/**
	 * The fields that Fast Site Search gets. With another SEO plugin they have another version, and so a new index is made.
	 *
	 * @param list<string> $active
	 *
	 * @return array<string, array{label: Closure(): string, weight: int, version: int}>
	 */
	private static function fields( array $active ): array {
		$version = crc32( implode( ' ', $active ) );
		$fields  = array(
			'seo_keyphrases'   => array(
				'label'   => fn () => __( 'SEO keyphrases', 'ikes-fast-site-search-for-seo' ),
				'weight'  => 3,
				'version' => $version,
			),
			'seo_descriptions' => array(
				'label'   => fn () => __( 'SEO titles and descriptions', 'ikes-fast-site-search-for-seo' ),
				'weight'  => 1,
				'version' => $version,
			),
		);

		// The SEO Framework has no keyphrases.
		return $active === array( 'THE_SEO_FRAMEWORK_VERSION' ) ? array( 'seo_descriptions' => $fields['seo_descriptions'] ) : $fields;
	}

	/**
	 * What else than a custom field changes the entry of a post.
	 *
	 * @param class-string $class_name
	 * @param Closure      $plugin     Gives the object of this class.
	 *
	 * @return array<string, Closure(mixed ...$args): list<int>> By hook: which posts have to be read again.
	 */
	private static function other_changes( string $class_name, Closure $plugin ): array {
		$start       = time();
		$since_start = fn () => $plugin()->posts_changed_since( $start );
		$goes_to     = fn ( string $routes, WP_REST_Request $request ) => preg_match( "#^/aioseo/v1/(?:$routes)#", $request->get_route() ) === 1;

		return match ( $class_name ) {
			YoastSeo::class => array(
				// Imports from most other plugins go past WordPress, straight into the database.
				'wpseo_handle_import' => fn ( mixed $import ) => $import ? $plugin()->posts_after_import() : array(),
			),
			RankMath::class => array(
				'update_option_rank-math-options-titles' => fn ( mixed $before, mixed $now ) => $plugin()->posts_changed_by_settings( $before, $now ),
			),
			TheSeoFramework::class => array(
				'update_option_autodescription-site-settings' => fn ( mixed $before, mixed $now ) => $plugin()->posts_changed_by_settings( $before, $now ),
			),
			AllInOneSeo::class => array(
				'aioseo_save_post'                  => fn ( mixed $data, mixed $post ) => $plugin()->will_save( (int) $post->post_id ),
				'aioseo_insert_post'                => fn ( mixed $post_id ) => $plugin()->posts_changed_by_saving( (int) $post_id ),
				// These are imports: from three other plugins, and from its own version 3.
				'aioseo_import_post_meta_yoast_seo' => $since_start,
				'aioseo_import_post_meta_rank_math' => $since_start,
				'aioseo_import_post_meta_seopress'  => $since_start,
				'aioseo_migrate_post_meta'          => $since_start,
				// Some of its REST routes have no hook of their own: two that save keyphrases, the import from a file, and the setup
				// wizard, which has a title and a description for the front page.
				'rest_request_before_callbacks'     => fn ( mixed $response, mixed $handler, WP_REST_Request $request ) => $goes_to( 'keyphrases|truseo/posts/', $request ) ? $plugin()->will_save( (int) $request['postId'] ) : array(),
				'rest_request_after_callbacks'      => fn ( mixed $response, mixed $handler, WP_REST_Request $request ) => match ( true ) {
					$goes_to( 'keyphrases|truseo/posts/', $request ) => $plugin()->posts_changed_by_saving( (int) $request['postId'] ),
					$goes_to( 'settings/import|wizard', $request )   => $since_start(),
					default                                          => array(),
				},
			),
			default => array(),
		};
	}

	/**
	 * Has posts read again after something has changed for them that WordPress or Fast Site Search don't know of.
	 *
	 * @param Closure(mixed ...$args): list<int> $changed_posts
	 */
	private function follow( string $hook, Closure $changed_posts ): void {
		add_filter(
			$hook,
			static function ( mixed ...$args ) use ( $changed_posts ): mixed {
				try {
					$post_ids = $changed_posts( ...$args );

					if ( $post_ids ) {
						do_action( 'ikes_fast_site_search_reindex', $post_ids ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Fast Site Search listens to it.
					}
				} catch ( Throwable $error ) {
					// What somebody is saving has to be saved, even if the search doesn't hear of it.
					wp_trigger_error( __CLASS__, $error->getMessage(), E_USER_WARNING );
				}

				// Some of these are filters, and this must not change anything.
				return $args[0] ?? null;
			},
			20,
			4
		);
	}

	/**
	 * @template T of object
	 *
	 * @param Closure(): T $make
	 *
	 * @return Closure(): T Makes it when it is needed for the first time, and gives the same one from then on.
	 */
	private static function once( Closure $make ): Closure {
		return static function () use ( $make ): object {
			static $made = null;

			return $made ??= $make();
		};
	}
}

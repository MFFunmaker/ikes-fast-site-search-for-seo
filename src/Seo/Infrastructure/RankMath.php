<?php

namespace IkesFastSiteSearchForSeo\Seo\Infrastructure;

use IkesFastSiteSearchForSeo\Seo\Domain\SeoEntry;
use IkesFastSiteSearchForSeo\Seo\Domain\SeoPlugin;

/**
 * Rank Math.
 *
 * It keeps the choices for a post in one list, such as "noindex" and "nofollow". When noindex is the usual setting for a
 * type of posts, it copies that into the list of a post as soon as anything else in it is changed, and its import from
 * Yoast SEO copies it into every post. So for posts of such a type noindex says nothing about what somebody wants for this
 * one, and it doesn't count.
 */
final readonly class RankMath implements SeoPlugin {

	/** The list of choices, serialized. */
	private const string ROBOTS = 'rank_math_robots';

	private const string NOINDEX     = '"noindex"';
	private const string HAS_NOINDEX = '%' . self::NOINDEX . '%';

	/** With commas between them. */
	private const string KEYPHRASES = 'rank_math_focus_keyword';

	private const string TITLE       = 'rank_math_title';
	private const string DESCRIPTION = 'rank_math_description';

	/** "%title%", "%customfield(name)%" and the like, as Rank Math looks for them. */
	private const string PLACEHOLDER = '/%(?:[a-z0-9_-]+\([^)]*\)|\S+)%/iu';

	private PostMeta $meta;

	public function __construct() {
		$this->meta = new PostMeta( array( self::ROBOTS, self::KEYPHRASES, self::TITLE, self::DESCRIPTION ) );
	}

	public function entries( array $post_ids ): array {
		$meta    = $this->meta->of( $post_ids );
		$noindex = array_keys( array_filter( $meta, fn ( array $of_post ) => str_contains( $of_post[ self::ROBOTS ], self::NOINDEX ) ) );
		$hidden  = array_flip( self::chosen( $noindex ) );
		$entries = array();

		foreach ( $meta as $post_id => $of_post ) {
			$entries[ $post_id ] = new SeoEntry(
				isset( $hidden[ $post_id ] ),
				$of_post[ self::KEYPHRASES ],
				Placeholders::taken_out( self::PLACEHOLDER, $of_post[ self::TITLE ], $of_post[ self::DESCRIPTION ] ),
			);
		}

		return $entries;
	}

	public function hidden_posts(): array {
		return Database::ids( $this->select_hidden_posts() );
	}

	public function select_hidden_posts(): string {
		return $this->meta->select( self::ROBOTS, self::HAS_NOINDEX, self::noindex_types( get_option( 'rank-math-options-titles' ) ) );
	}

	public function posts_changed_by( string $custom_field, int $post_id ): array {
		return $this->meta->posts_changed_by( $custom_field, $post_id );
	}

	/**
	 * @param mixed $before The option with the usual settings for all types.
	 * @param mixed $now    The same after it was changed.
	 *
	 * @return list<int> The posts that are hidden or shown because of this.
	 */
	public function posts_changed_by_settings( mixed $before, mixed $now ): array {
		return self::noindex_types( $before ) === self::noindex_types( $now ) ? array() : $this->noindex_posts();
	}

	/**
	 * @return list<int>
	 */
	private function noindex_posts(): array {
		return $this->meta->posts_with( self::ROBOTS, self::HAS_NOINDEX );
	}

	/**
	 * @param list<int> $post_ids Posts that have noindex in their list.
	 *
	 * @return list<int> Those for which it is a choice.
	 */
	private static function chosen( array $post_ids ): array {
		return Database::posts_of_other_types( $post_ids, self::noindex_types( get_option( 'rank-math-options-titles' ) ) );
	}

	/**
	 * @return list<string> The types of posts that are on noindex as a whole.
	 */
	private static function noindex_types( mixed $settings ): array {
		$settings = (array) $settings;

		return array_values(
			array_filter(
				get_post_types(),
				function ( string $type ) use ( $settings ): bool {
					$has_own = filter_var( $settings[ "pt_{$type}_custom_robots" ] ?? false, FILTER_VALIDATE_BOOLEAN );
					$robots  = $settings[ $has_own ? "pt_{$type}_robots" : 'robots_global' ] ?? array();

					return in_array( 'noindex', (array) $robots, true );
				}
			)
		);
	}
}

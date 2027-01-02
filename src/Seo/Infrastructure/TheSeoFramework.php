<?php

namespace IkesFastSiteSearchForSeo\Seo\Infrastructure;

use IkesFastSiteSearchForSeo\Seo\Domain\SeoEntry;
use IkesFastSiteSearchForSeo\Seo\Domain\SeoPlugin;

/**
 * The SEO Framework.
 *
 * It asks for the site's own search apart from search engines: "Exclude this page from all search queries on this site".
 * So that box is what counts here, and not its noindex. It has no keyphrases, and no placeholders in its texts.
 */
final readonly class TheSeoFramework implements SeoPlugin {

	/** "1" if the box is ticked. */
	private const string BOX = 'exclude_local_search';

	/** These two names are from the Genesis theme. */
	private const string TITLE       = '_genesis_title';
	private const string DESCRIPTION = '_genesis_description';

	private PostMeta $meta;

	public function __construct() {
		$this->meta = new PostMeta( array( self::BOX, self::TITLE, self::DESCRIPTION ) );
	}

	public function entries( array $post_ids ): array {
		$meta    = $this->meta->of( $post_ids );
		$ticked  = array_keys( array_filter( $meta, fn ( array $of_post ) => $of_post[ self::BOX ] === '1' ) );
		$hidden  = array_flip( self::left_out( $ticked ) );
		$entries = array();

		foreach ( $meta as $post_id => $of_post ) {
			$entries[ $post_id ] = new SeoEntry( isset( $hidden[ $post_id ] ), '', trim( $of_post[ self::TITLE ] . "\n" . $of_post[ self::DESCRIPTION ] ) );
		}

		return $entries;
	}

	public function hidden_posts(): array {
		$select = $this->select_hidden_posts();

		return $select === '' ? array() : Database::ids( $select );
	}

	public function select_hidden_posts(): string {
		[ $is_on, $excluded_types ] = self::rules( get_option( 'autodescription-site-settings' ) );

		return $is_on ? $this->meta->select( self::BOX, '1', $excluded_types ) : '';
	}

	public function posts_changed_by( string $custom_field, int $post_id ): array {
		return $this->meta->posts_changed_by( $custom_field, $post_id );
	}

	/**
	 * @param mixed $before The option with all settings.
	 * @param mixed $now    The same after it was changed.
	 *
	 * @return list<int> The posts that are hidden or shown because of this.
	 */
	public function posts_changed_by_settings( mixed $before, mixed $now ): array {
		return self::rules( $before ) === self::rules( $now ) ? array() : $this->ticked_posts();
	}

	/**
	 * @return list<int>
	 */
	private function ticked_posts(): array {
		return $this->meta->posts_with( self::BOX, '1' );
	}

	/**
	 * @param list<int> $post_ids Posts whose box is ticked.
	 *
	 * @return list<int> Those that the plugin leaves out of searches.
	 */
	private static function left_out( array $post_ids ): array {
		[ $is_on, $excluded_types ] = self::rules( get_option( 'autodescription-site-settings' ) );

		return $is_on ? Database::posts_of_other_types( $post_ids, $excluded_types ) : array();
	}

	/**
	 * @return array{bool, list<string>} Whether it leaves posts out of searches at all, which it does unless somebody has turned
	 *     that off, and the types of posts that it was told to leave alone.
	 */
	private static function rules( mixed $settings ): array {
		$settings = (array) $settings;

		return array(
			(bool) ( $settings['alter_search_query'] ?? true ),
			array_keys( array_filter( (array) ( $settings['disabled_post_types'] ?? array() ) ) ),
		);
	}
}

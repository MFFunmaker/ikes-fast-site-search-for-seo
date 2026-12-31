<?php

namespace IkesFastSiteSearchForSeo\Seo\WordPress;

use IkesFastSiteSearchForSeo\Seo\Domain\SeoEntry;
use IkesFastSiteSearchForSeo\Seo\Domain\SeoPlugin;

/**
 * Gives Fast Site Search what the SEO plugin has for the posts that it is reading.
 *
 * It first asks which of a batch of posts it may index, and then for more text of these. The database is asked only once
 * for both.
 */
final class IndexedPosts {

	/** @var array<int, SeoEntry> For the posts whose texts will be asked for next. */
	private array $entries = array();

	public function __construct(
		private readonly SeoPlugin $seo,
		private readonly HiddenPosts $hidden_posts,
	) {}

	/**
	 * @param array<int|string> $post_ids
	 *
	 * @return list<int> Those that visitors may find.
	 */
	public function among( array $post_ids ): array {
		$post_ids      = array_values( array_map( intval( ... ), $post_ids ) );
		$this->entries = $this->entries( $post_ids );
		$hidden        = array_keys( array_filter( $this->entries, fn ( SeoEntry $entry ) => $entry->is_hidden ) );

		return array_values( array_diff( $post_ids, $this->hidden_posts->as_the_site_wants( $hidden ) ) );
	}

	/**
	 * @param array<int, array<string, string>> $fields   Text by post ID and field.
	 * @param array<int|string>                 $post_ids
	 *
	 * @return array<int, array<string, string>>
	 */
	public function with_texts( array $fields, array $post_ids ): array {
		$post_ids = array_values( array_map( intval( ... ), $post_ids ) );
		$entries  = $this->entries + $this->entries( array_values( array_diff( $post_ids, array_keys( $this->entries ) ) ) );

		foreach ( $post_ids as $post_id ) {
			$texts = array(
				'seo_keyphrases'   => $entries[ $post_id ]->keyphrases,
				'seo_descriptions' => $entries[ $post_id ]->descriptions,
			);

			$fields[ $post_id ] = array_filter( $texts, fn ( string $text ) => $text !== '' ) + ( $fields[ $post_id ] ?? array() );
			unset( $this->entries[ $post_id ] );
		}

		return $fields;
	}

	/**
	 * @param list<int> $post_ids
	 *
	 * @return array<int, SeoEntry> One for each post.
	 */
	private function entries( array $post_ids ): array {
		return $post_ids ? $this->seo->entries( $post_ids ) + array_fill_keys( $post_ids, new SeoEntry() ) : array();
	}
}

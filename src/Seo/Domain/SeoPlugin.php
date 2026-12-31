<?php

namespace IkesFastSiteSearchForSeo\Seo\Domain;

/**
 * An SEO plugin, as far as this plugin has to know how it keeps what people enter for a post.
 */
interface SeoPlugin {

	/**
	 * @param non-empty-list<int> $post_ids
	 *
	 * @return array<int, SeoEntry> By post ID. Posts for which nothing was entered may be missing.
	 */
	public function entries( array $post_ids ): array;

	/**
	 * @return list<int> All posts whose entry is hidden.
	 */
	public function hidden_posts(): array;

	/**
	 * @param string $custom_field That was added, changed or is about to be deleted.
	 * @param int    $post_id      0 when it is about to be deleted from all posts at once.
	 *
	 * @return list<int> The posts whose entry changes with it.
	 */
	public function posts_changed_by( string $custom_field, int $post_id ): array;
}

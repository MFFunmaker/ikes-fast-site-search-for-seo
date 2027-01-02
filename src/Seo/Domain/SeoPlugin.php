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
	 * @return string The statement that gives these posts as post_id. It is short however many they are. Empty when none can be hidden.
	 */
	public function select_hidden_posts(): string;

	/**
	 * Whether it keeps something of an entry in this custom field.
	 */
	public function has_custom_field( string $name ): bool;
}

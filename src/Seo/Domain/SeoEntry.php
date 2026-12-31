<?php

namespace IkesFastSiteSearchForSeo\Seo\Domain;

/**
 * What somebody has entered for one post in an SEO plugin, as far as the site's own search uses it.
 */
final readonly class SeoEntry {

	/**
	 * @param bool   $is_hidden    Whether somebody has hidden this very post. A usual setting for all posts of a type, or for
	 *     the whole site, doesn't count.
	 * @param string $keyphrases   What people should find the post with.
	 * @param string $descriptions Its title and description for search engines, without what the SEO plugin fills in.
	 */
	public function __construct(
		public bool $is_hidden = false,
		public string $keyphrases = '',
		public string $descriptions = '',
	) {}

	/**
	 * What two SEO plugins have for the same post counts together.
	 */
	public function with( self $other ): self {
		return new self(
			$this->is_hidden || $other->is_hidden,
			self::together( $this->keyphrases, $other->keyphrases ),
			self::together( $this->descriptions, $other->descriptions ),
		);
	}

	/**
	 * After a move from one plugin to another both often have the same text, which is not worth more for that.
	 */
	private static function together( string $one, string $other ): string {
		return $one === $other ? $one : trim( "$one\n$other" );
	}
}

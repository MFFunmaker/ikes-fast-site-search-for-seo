<?php

namespace IkesFastSiteSearchForSeo\Seo\Infrastructure;

use IkesFastSiteSearchForSeo\Seo\Domain\SeoEntry;
use IkesFastSiteSearchForSeo\Seo\Domain\SeoPlugin;

/**
 * SEOPress.
 */
final readonly class SeoPress implements SeoPlugin {

	/** "yes" hides the post. Without a choice for the post there is nothing, or an empty text. */
	private const string NOINDEX = '_seopress_robots_index';

	private const string KEYPHRASES  = '_seopress_analysis_target_kw';
	private const string TITLE       = '_seopress_titles_title';
	private const string DESCRIPTION = '_seopress_titles_desc';

	/**
	 * "%%post_title%%" and the like. "%%_cf_book author%%" is a custom field, and such a name can have spaces inside. At the ends
	 * they don't count here, or "50%% off and 20%% more" would lose its middle.
	 */
	private const string PLACEHOLDER = '/%%(?!\s)[^%]+(?<!\s)%%/';

	private PostMeta $meta;

	public function __construct() {
		$this->meta = new PostMeta( array( self::NOINDEX, self::KEYPHRASES, self::TITLE, self::DESCRIPTION ) );
	}

	public function entries( array $post_ids ): array {
		return array_map(
			fn ( array $meta ) => new SeoEntry(
				$meta[ self::NOINDEX ] === 'yes',
				$meta[ self::KEYPHRASES ],
				Placeholders::taken_out( self::PLACEHOLDER, $meta[ self::TITLE ], $meta[ self::DESCRIPTION ] ),
			),
			$this->meta->of( $post_ids )
		);
	}

	public function hidden_posts(): array {
		return Database::ids( $this->select_hidden_posts() );
	}

	public function select_hidden_posts(): string {
		return $this->meta->select( self::NOINDEX, 'yes' );
	}

	public function posts_changed_by( string $custom_field, int $post_id ): array {
		return $this->meta->posts_changed_by( $custom_field, $post_id );
	}
}

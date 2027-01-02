<?php

namespace IkesFastSiteSearchForSeo\Seo\Infrastructure;

use IkesFastSiteSearchForSeo\Seo\Domain\SeoEntry;
use IkesFastSiteSearchForSeo\Seo\Domain\SeoPlugin;

/**
 * Yoast SEO.
 */
final readonly class YoastSeo implements SeoPlugin {

	/** "1" hides the post and "2" shows it. Without a choice for the post there is nothing. */
	private const string NOINDEX = '_yoast_wpseo_meta-robots-noindex';

	private const string KEYPHRASE   = '_yoast_wpseo_focuskw';
	private const string TITLE       = '_yoast_wpseo_title';
	private const string DESCRIPTION = '_yoast_wpseo_metadesc';

	/** The other keyphrases of Yoast SEO Premium, as JSON. */
	private const string MORE_KEYPHRASES = '_yoast_wpseo_focuskeywords';

	/**
	 * "%%title%%" and the like. Yoast SEO allows spaces inside. At the ends they don't count here, or "50%% off and 20%% more"
	 * would lose its middle. One that ends with a single "%" is a mistake, which Yoast SEO shows as it is, but its name is still
	 * not what the post is about.
	 */
	private const string PLACEHOLDER = '/%%(?!\s)(?:[^%]+(?:%%single)?(?<!\s)%%|[^%\s]+%)/';

	private PostMeta $meta;

	public function __construct() {
		$this->meta = new PostMeta( array( self::NOINDEX, self::KEYPHRASE, self::MORE_KEYPHRASES, self::TITLE, self::DESCRIPTION ) );
	}

	public function entries( array $post_ids ): array {
		return array_map(
			fn ( array $meta ) => new SeoEntry(
				$meta[ self::NOINDEX ] === '1',
				trim( $meta[ self::KEYPHRASE ] . "\n" . self::more_keyphrases( $meta[ self::MORE_KEYPHRASES ] ) ),
				Placeholders::taken_out( self::PLACEHOLDER, $meta[ self::TITLE ], $meta[ self::DESCRIPTION ] ),
			),
			$this->meta->of( $post_ids )
		);
	}

	public function hidden_posts(): array {
		return Database::ids( $this->select_hidden_posts() );
	}

	public function select_hidden_posts(): string {
		return $this->meta->select( self::NOINDEX, '1' );
	}

	public function posts_changed_by( string $custom_field, int $post_id ): array {
		return $this->meta->posts_changed_by( $custom_field, $post_id );
	}

	/**
	 * @return list<int> The posts that may have got something from an import.
	 */
	public function posts_after_import(): array {
		return $this->meta->posts_with_any();
	}

	private static function more_keyphrases( string $json ): string {
		$keyphrases = array_map( fn ( mixed $item ) => is_array( $item ) ? $item['keyword'] ?? '' : $item, (array) json_decode( $json, true ) );

		return implode( "\n", array_filter( $keyphrases, is_string( ... ) ) );
	}
}

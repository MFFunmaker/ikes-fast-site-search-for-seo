<?php

use IkesFastSiteSearchForSeo\Seo\Domain\SeoEntry;
use IkesFastSiteSearchForSeo\Seo\Domain\SeoPlugin;
use IkesFastSiteSearchForSeo\Seo\Domain\SeoPlugins;

/**
 * An SEO plugin in which this was entered.
 *
 * @param array<int, SeoEntry> $entries By post ID.
 */
function an_seo_plugin( array $entries, string $custom_field ): SeoPlugin {
	return new class( $entries, $custom_field ) implements SeoPlugin {

		public function __construct(
			private array $entries,
			private string $custom_field,
		) {}

		public function entries( array $post_ids ): array {
			return array_intersect_key( $this->entries, array_flip( $post_ids ) );
		}

		public function hidden_posts(): array {
			return array_keys( array_filter( $this->entries, fn ( SeoEntry $entry ) => $entry->is_hidden ) );
		}

		public function select_hidden_posts(): string {
			return $this->hidden_posts() ? "SELECT $this->custom_field" : '';
		}

		public function posts_changed_by( string $custom_field, int $post_id ): array {
			return $custom_field === $this->custom_field ? array( $post_id ) : array();
		}
	};
}

it( 'hides a post that is hidden in one of two plugins', function () {
	$plugins = new SeoPlugins(
		an_seo_plugin( array( 1 => new SeoEntry( true ), 2 => new SeoEntry() ), 'a' ),
		an_seo_plugin( array( 2 => new SeoEntry( true ), 3 => new SeoEntry() ), 'b' )
	);

	expect( array_map( fn ( SeoEntry $entry ) => $entry->is_hidden, $plugins->entries( array( 1, 2, 3 ) ) ) )->toBe( array( 1 => true, 2 => true, 3 => false ) )
		->and( $plugins->hidden_posts() )->toBe( array( 1, 2 ) )
		->and( $plugins->select_hidden_posts() )->toBe( 'SELECT a UNION SELECT b' );
} );

it( 'asks only the plugin that can hide posts', function () {
	$plugins = new SeoPlugins( an_seo_plugin( array( 1 => new SeoEntry() ), 'a' ), an_seo_plugin( array( 2 => new SeoEntry( true ) ), 'b' ) );

	expect( $plugins->select_hidden_posts() )->toBe( 'SELECT b' );
} );

it( 'has the texts of both, and the same text only once', function () {
	$plugins = new SeoPlugins(
		an_seo_plugin( array( 1 => new SeoEntry( keyphrases: 'walnut table', descriptions: 'Old description' ), 2 => new SeoEntry( keyphrases: 'oak chair' ) ), 'a' ),
		an_seo_plugin( array( 1 => new SeoEntry( keyphrases: 'walnut table', descriptions: 'New description' ), 3 => new SeoEntry( descriptions: 'Pine shelf' ) ), 'b' )
	);

	expect( $plugins->entries( array( 1, 2, 3 ) ) )->toEqual(
		array(
			1 => new SeoEntry( keyphrases: 'walnut table', descriptions: "Old description\nNew description" ),
			2 => new SeoEntry( keyphrases: 'oak chair' ),
			3 => new SeoEntry( descriptions: 'Pine shelf' ),
		)
	);
} );

it( 'follows the custom fields of both', function () {
	$plugins = new SeoPlugins( an_seo_plugin( array(), 'a' ), an_seo_plugin( array(), 'b' ) );

	expect( $plugins->posts_changed_by( 'a', 1 ) )->toBe( array( 1 ) )
		->and( $plugins->posts_changed_by( 'b', 2 ) )->toBe( array( 2 ) )
		->and( $plugins->posts_changed_by( 'c', 3 ) )->toBe( array() );
} );

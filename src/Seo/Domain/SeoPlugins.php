<?php

namespace IkesFastSiteSearchForSeo\Seo\Domain;

/**
 * All SEO plugins that are active. It should be one, but on the way from one to another it can be two. Then both count: a
 * post is hidden if it is hidden in one of them, and it is found by the texts of both.
 */
final readonly class SeoPlugins implements SeoPlugin {

	/** @var array<SeoPlugin> */
	private array $plugins;

	public function __construct( SeoPlugin ...$plugins ) {
		$this->plugins = $plugins;
	}

	public function entries( array $post_ids ): array {
		$entries = array();

		foreach ( $this->plugins as $plugin ) {
			foreach ( $plugin->entries( $post_ids ) as $post_id => $entry ) {
				$entries[ $post_id ] = isset( $entries[ $post_id ] ) ? $entries[ $post_id ]->with( $entry ) : $entry;
			}
		}

		return $entries;
	}

	public function hidden_posts(): array {
		return array_values( array_unique( array_merge( ...array_map( fn ( SeoPlugin $plugin ) => $plugin->hidden_posts(), array_values( $this->plugins ) ) ) ) );
	}

	public function select_hidden_posts(): string {
		$statements = array_filter( array_map( fn ( SeoPlugin $plugin ) => $plugin->select_hidden_posts(), $this->plugins ) );

		// As a table of their own, because a database that gets them after NOT IN looks up both again for each post of the site.
		return count( $statements ) > 1 ? 'SELECT post_id FROM ( ' . implode( ' UNION ALL ', $statements ) . ' ) AS hidden_posts' : implode( '', $statements );
	}

	public function has_custom_field( string $name ): bool {
		return (bool) array_filter( $this->plugins, fn ( SeoPlugin $plugin ) => $plugin->has_custom_field( $name ) );
	}
}

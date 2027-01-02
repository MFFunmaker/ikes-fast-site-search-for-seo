<?php

namespace IkesFastSiteSearchForSeo\Seo\Domain;

use Closure;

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
		return $this->posts( fn ( SeoPlugin $plugin ) => $plugin->hidden_posts() );
	}

	public function select_hidden_posts(): string {
		return implode( ' UNION ', array_filter( array_map( fn ( SeoPlugin $plugin ) => $plugin->select_hidden_posts(), $this->plugins ) ) );
	}

	public function posts_changed_by( string $custom_field, int $post_id ): array {
		return $this->posts( fn ( SeoPlugin $plugin ) => $plugin->posts_changed_by( $custom_field, $post_id ) );
	}

	/**
	 * @param Closure(SeoPlugin): list<int> $of
	 *
	 * @return list<int>
	 */
	private function posts( Closure $of ): array {
		return array_values( array_unique( array_merge( ...array_map( $of, array_values( $this->plugins ) ) ) ) );
	}
}

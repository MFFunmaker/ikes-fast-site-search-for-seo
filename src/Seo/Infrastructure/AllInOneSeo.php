<?php

namespace IkesFastSiteSearchForSeo\Seo\Infrastructure;

use IkesFastSiteSearchForSeo\Seo\Domain\SeoEntry;
use IkesFastSiteSearchForSeo\Seo\Domain\SeoPlugin;
use RuntimeException;

/**
 * All in One SEO. It has a table of its own, with one row for each post that was ever saved with it.
 */
final class AllInOneSeo implements SeoPlugin {

	/**
	 * The post itself says what to do, and not the usual settings, and it says noindex. The first entry counts here, too. The table is
	 * read once for that, as PostMeta::select() does it, and for the same reason.
	 */
	private const string HIDDEN = 'SELECT post_id FROM ( SELECT MIN( post_id ) AS post_id FROM %i GROUP BY post_id + 0'
		. ' HAVING MIN( id ) = MIN( IF( robots_default = 0 AND robots_noindex = 1, id, NULL ) ) ) AS chosen';

	/**
	 * "#post_title", "#custom_field-price" and the like. People write "#1" and "#cabinets" themselves, so only names that
	 * look like those of the plugin count: with an underscore, or one of the few without.
	 */
	private const string PLACEHOLDER = '/#(?:(?:custom_field|tax_name)-[\w-]+|[a-z]+_\w+|category|categories|description|permalink|tagline)\b/i';

	/** @var array<int, SeoEntry|null> What posts had when they were about to be saved. */
	private array $before = array();

	public function entries( array $post_ids ): array {
		$entries = array();
		$new     = $this->has_new_keyphrases() ? 'focus_keyword, additional_keywords,' : '';
		$rows    = $this->rows(
			"SELECT post_id, robots_default, robots_noindex, title, description, $new keyphrases FROM %i WHERE post_id IN (" . Database::marks( $post_ids, '%d' ) . ') ORDER BY id DESC',
			$post_ids
		);

		// The first one last, because it is the one that the plugin takes when a post has two of them.
		foreach ( $rows as $row ) {
			$entries[ (int) $row['post_id'] ] = new SeoEntry(
				! (int) $row['robots_default'] && (int) $row['robots_noindex'],
				self::keyphrases( $row ),
				Placeholders::taken_out( self::PLACEHOLDER, (string) $row['title'], (string) $row['description'] ),
			);
		}

		return $entries;
	}

	public function hidden_posts(): array {
		return self::ids( $this->rows( self::HIDDEN ) );
	}

	public function select_hidden_posts(): string {
		return self::has_table() ? $GLOBALS['wpdb']->prepare( self::HIDDEN, self::table() ) : ''; // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- It has only placeholders.
	}

	/**
	 * Its custom fields are only copies of what is in its table, for plugins that translate them.
	 */
	public function has_custom_field( string $name ): bool {
		return false;
	}

	/**
	 * Remembers what a post has before it is saved, because the plugin only says that it was saved, and that is often the
	 * case for something else.
	 *
	 * @return array{} Nothing has changed yet.
	 */
	public function will_save( int $post_id ): array {
		$this->before[ $post_id ] = $this->entries( array( $post_id ) )[ $post_id ] ?? null;

		return array();
	}

	/**
	 * @return list<int> The post, if it has something else now.
	 */
	public function posts_changed_by_saving( int $post_id ): array {
		$is_known = array_key_exists( $post_id, $this->before );
		$before   = $this->before[ $post_id ] ?? new SeoEntry();
		unset( $this->before[ $post_id ] );

		// Two entries are never the same object, and with "==" the keyphrase "00042" would be the same as "42".
		return $is_known && (array) $before === (array) ( $this->entries( array( $post_id ) )[ $post_id ] ?? new SeoEntry() ) ? array() : array( $post_id );
	}

	/**
	 * For imports and the setup wizard, which only leave the time in the rows that they change.
	 *
	 * @return list<int>
	 */
	public function posts_changed_since( int $time ): array {
		return self::ids( $this->rows( 'SELECT post_id FROM %i WHERE updated >= %s', array( gmdate( 'Y-m-d H:i:s', $time ) ) ) );
	}

	/**
	 * Keyphrases have two columns of their own since version 5. It still has the old one, and takes what is there when a new
	 * one is empty.
	 *
	 * @param array<string, string|null> $row
	 */
	private static function keyphrases( array $row ): string {
		$old        = json_decode( (string) $row['keyphrases'], true );
		$focus      = $row['focus_keyword'] ?? '';
		$additional = array_column( (array) json_decode( $row['additional_keywords'] ?? '', true ), 'word' );

		if ( $focus === '' ) {
			$focus = $old['focus']['keyphrase'] ?? '';
		}

		if ( ! $additional ) {
			$additional = array_column( (array) ( $old['additional'] ?? array() ), 'keyphrase' );
		}

		return implode( "\n", array_filter( array( $focus, ...$additional ), is_string( ... ) ) );
	}

	private function has_new_keyphrases(): bool {
		return version_compare( AIOSEO_VERSION, '5.0.0', '>=' );
	}

	/**
	 * @param string           $sql    With the table first.
	 * @param list<int|string> $values
	 *
	 * @return list<array<string, string|null>>
	 */
	private function rows( string $sql, array $values = array() ): array {
		try {
			return Database::rows( $sql, array( self::table(), ...$values ) );
		} catch ( RuntimeException $error ) {
			if ( self::has_table() ) {
				throw $error;
			}

			return array();
		}
	}

	/**
	 * @param list<array<string, string|null>> $rows
	 *
	 * @return list<int>
	 */
	private static function ids( array $rows ): array {
		return array_map( intval( ... ), array_column( $rows, 'post_id' ) );
	}

	/**
	 * Right after it was turned on it may not have made its table yet, and then nobody has entered anything. Each site of a
	 * network has one of its own.
	 */
	private static function has_table(): bool {
		return Database::rows( 'SHOW TABLES LIKE %s', array( $GLOBALS['wpdb']->esc_like( self::table() ) ) ) !== array();
	}

	private static function table(): string {
		return $GLOBALS['wpdb']->prefix . 'aioseo_posts';
	}
}

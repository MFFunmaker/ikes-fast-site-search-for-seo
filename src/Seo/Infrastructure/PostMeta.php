<?php

namespace IkesFastSiteSearchForSeo\Seo\Infrastructure;

/**
 * The custom fields in which most SEO plugins keep what people enter for a post.
 */
final readonly class PostMeta {

	/**
	 * @param non-empty-list<string> $keys Those that matter for the search.
	 */
	public function __construct(
		private array $keys,
	) {}

	/**
	 * @param non-empty-list<int> $post_ids
	 *
	 * @return array<int, array<string, string>> By post ID and key, for the posts that have any of them. What such a post
	 *     doesn't have is an empty text.
	 */
	public function of( array $post_ids ): array {
		global $wpdb;

		$values = array();
		// The first one last, because it is the one that WordPress takes when a post has two of them.
		$rows = Database::rows(
			'SELECT post_id, meta_key, meta_value FROM %i WHERE post_id IN (' . Database::marks( $post_ids, '%d' ) . ') AND meta_key IN (' . Database::marks( $this->keys, '%s' ) . ') ORDER BY meta_id DESC',
			array( $wpdb->postmeta, ...$post_ids, ...$this->keys )
		);

		foreach ( $rows as $row ) {
			$values[ (int) $row['post_id'] ][ $row['meta_key'] ] = (string) $row['meta_value'];
		}

		$none = array_fill_keys( $this->keys, '' );

		return array_map( fn ( array $of_post ) => $of_post + $none, $values );
	}

	/**
	 * When a post has the field twice, the first one counts, as in of(). And as there, only the very same name counts. For most
	 * databases one in capitals is the same, and WordPress only takes the one that it was asked for.
	 *
	 * @param string       $value       What to look for, with "%" for anything.
	 * @param list<string> $other_types Types of posts that don't count.
	 *
	 * @return string The statement that gives the posts whose field has this value.
	 */
	public function select( string $key, string $value, array $other_types = array() ): string {
		global $wpdb;

		// The first comparison of the name is for the index of the table. All fields of this name are read once, and not for each of them whether
		// there is an earlier one: with old statistics, a database may then read the whole table again each time. And "+ 0" keeps it from
		// reading all others as well, only because they are in the order of the posts.
		$sql    = 'SELECT post_id FROM ( SELECT MIN( post_id ) AS post_id FROM %i WHERE meta_key = %s AND CAST( meta_key AS BINARY ) = %s GROUP BY post_id + 0'
			. ' HAVING MIN( meta_id ) = MIN( IF( CAST( meta_value AS BINARY ) LIKE %s, meta_id, NULL ) ) ) AS chosen';
		$values = array( $wpdb->postmeta, $key, $key, $value );

		if ( $other_types ) {
			// With EXISTS, MariaDB reads the types of all posts.
			$sql   .= ' WHERE ( SELECT post_type FROM %i WHERE ID = chosen.post_id ) NOT IN (' . Database::marks( $other_types, '%s' ) . ')';
			$values = array( ...$values, $wpdb->posts, ...$other_types );
		}

		return $wpdb->prepare( $sql, $values ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql has only placeholders.
	}

	/**
	 * @param string $value What to look for, with "%" for anything.
	 *
	 * @return list<int> With a post twice if it has the field twice.
	 */
	public function posts_with( string $key, string $value = '%' ): array {
		global $wpdb;

		// Without DISTINCT, because MariaDB may then read all custom fields of the site.
		return array_map(
			intval( ... ),
			array_column( Database::rows( 'SELECT post_id FROM %i WHERE meta_key = %s AND meta_value LIKE %s', array( $wpdb->postmeta, $key, $value ) ), 'post_id' )
		);
	}

	/**
	 * @return list<int>
	 */
	public function posts_with_any(): array {
		return array_values( array_unique( array_merge( ...array_map( fn ( string $key ) => $this->posts_with( $key ), $this->keys ) ) ) );
	}

	/**
	 * Whether it is one of these. WordPress also finds it by its name in capitals, and then it tells that name.
	 */
	public function has( string $key ): bool {
		return in_array( strtolower( $key ), $this->keys, true );
	}

	/**
	 * @param list<int> $meta_ids Any custom fields.
	 *
	 * @return list<int> The posts that have them.
	 */
	public static function posts_of( array $meta_ids ): array {
		global $wpdb;

		$posts = array();

		// Some hosts throw long statements away.
		foreach ( array_chunk( $meta_ids, 1000 ) as $some ) {
			$rows   = Database::rows( 'SELECT DISTINCT post_id FROM %i WHERE meta_id IN (' . Database::marks( $some, '%d' ) . ')', array( $wpdb->postmeta, ...$some ) );
			$posts += array_column( $rows, 'post_id', 'post_id' );
		}

		return array_map( intval( ... ), array_values( $posts ) );
	}
}

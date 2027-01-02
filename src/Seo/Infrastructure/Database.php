<?php

namespace IkesFastSiteSearchForSeo\Seo\Infrastructure;

use RuntimeException;
use stdClass;

/**
 * Asks WordPress's database, where every failure is an exception.
 *
 * WordPress itself answers with nothing when a query fails. Then a post that is hidden would look like one that isn't.
 */
final class Database {

	/**
	 * @param string           $sql    With the placeholders of wpdb::prepare().
	 * @param list<int|string> $values
	 *
	 * @return list<array<string, string|null>>
	 */
	public static function rows( string $sql, array $values ): array {
		return self::read( $GLOBALS['wpdb']->prepare( $sql, $values ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql has only placeholders.
	}

	/**
	 * @param string $select A statement for posts that was prepared already.
	 *
	 * @return list<int>
	 */
	public static function ids( string $select ): array {
		return array_map( intval( ... ), array_column( self::read( $select ), 'post_id' ) );
	}

	/**
	 * Some hosts throw long statements away, such as WP Engine those with more than 16,384 bytes.
	 */
	public static function takes_long_ones(): bool {
		try {
			return self::read( 'SELECT 1 /*' . str_repeat( ' ', 17_000 ) . '*/' ) !== array();
		} catch ( RuntimeException ) {
			return false;
		}
	}

	/**
	 * @return list<array<string, string|null>>
	 */
	private static function read( string $sql ): array {
		global $wpdb;

		// When the host or another plugin throws the statement away, WordPress gives the rows of the one before. This is no row.
		$none              = array( new stdClass() );
		$wpdb->last_result = $none;
		// The exception says it, so it need not be printed as well.
		$is_quiet = $wpdb->suppress_errors();

		try {
			$rows = $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- It was prepared above, and WordPress has no function that reads the data of many posts without filling its cache.
		} finally {
			$wpdb->suppress_errors( $is_quiet );
		}

		// A remark that somebody has added may be left of it. MariaDB finds nothing for that.
		if ( $wpdb->last_result === $none || ( ! $rows && preg_match( '~^(?:\s|/\*.*?\*/)+$~s', (string) $wpdb->last_query ) ) ) {
			throw new RuntimeException( "Ike's Fast Site Search for SEO: another plugin or the host has kept a statement from the database" );
		}

		if ( $wpdb->last_error !== '' ) {
			throw new RuntimeException( "Ike's Fast Site Search for SEO: $wpdb->last_error" ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- It goes to the log, not to a page.
		}

		return (array) $rows;
	}

	/**
	 * @param list<int>    $post_ids
	 * @param list<string> $types
	 *
	 * @return list<int> Those of these posts that have another type than these.
	 */
	public static function posts_of_other_types( array $post_ids, array $types ): array {
		global $wpdb;

		if ( ! $post_ids || ! $types ) {
			return $post_ids;
		}

		return array_map(
			intval( ... ),
			array_column(
				self::rows(
					'SELECT ID FROM %i WHERE ID IN (' . self::marks( $post_ids, '%d' ) . ') AND post_type NOT IN (' . self::marks( $types, '%s' ) . ')',
					array( $wpdb->posts, ...$post_ids, ...$types )
				),
				'ID'
			)
		);
	}

	/**
	 * The placeholders for a list of values: "%d,%d,%d".
	 *
	 * @param array<mixed> $values
	 */
	public static function marks( array $values, string $mark ): string {
		return implode( ',', array_fill( 0, count( $values ), $mark ) );
	}
}

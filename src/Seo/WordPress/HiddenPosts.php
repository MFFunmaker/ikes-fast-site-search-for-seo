<?php

namespace IkesFastSiteSearchForSeo\Seo\WordPress;

use IkesFastSiteSearchForSeo\Seo\Domain\SeoPlugin;
use IkesFastSiteSearchForSeo\Seo\Infrastructure\Database;
use Throwable;
use WP_Post_Type;
use WP_Query;

/**
 * The posts that no visitor should find with the site's search.
 */
final readonly class HiddenPosts {

	/** With so many bytes, the conditions fit into a statement on every host. WP Engine throws those with more than 16,384 away. */
	private const int SHORT = 14_000;

	/** So many posts fit as a list. */
	private const int SHORT_LIST = 1000;

	public function __construct(
		private SeoPlugin $seo,
	) {}

	/**
	 * @param list<int> $hidden The posts that are hidden in the SEO plugin.
	 *
	 * @return list<int> Those that the site wants hidden.
	 */
	public function as_the_site_wants( array $hidden ): array {
		/**
		 * Filters the posts that the site's search doesn't find because somebody has hidden them in the SEO plugin. Take a
		 * post out, and visitors find it. Add one, and they don't.
		 *
		 * This runs whenever posts are read for the index, with the hidden ones among them, and when WordPress answers a
		 * search itself, with all of them. When your answer for a post changes, do_action( 'ikes_fast_site_search_reindex',
		 * $post_ids ) has it read again.
		 *
		 * @param list<int> $hidden Post IDs.
		 */
		$wanted = apply_filters( 'ikes_fast_site_search_for_seo_hidden_posts', $hidden );

		// A filter that gives back nothing by mistake must not show them all.
		return is_array( $wanted ) ? array_values( array_map( intval( ... ), $wanted ) ) : $hidden;
	}

	/**
	 * @return list<int> All of them.
	 */
	public function all(): array {
		return $this->as_the_site_wants( $this->seo->hidden_posts() );
	}

	/**
	 * For the searches that WordPress still answers itself, such as one for a phrase in quotation marks, or any of them before
	 * there is an index.
	 *
	 * @param string $where The conditions of WordPress's statement, with the word WHERE if it looks for comments.
	 *
	 * @return string These conditions, and that it is none of the hidden posts.
	 */
	public function left_out_of( string $where, WP_Query $query ): string {
		if ( self::is_for_editors( $query ) ) {
			return $where;
		}

		try {
			$condition = $this->none_of_them();
		} catch ( Throwable $error ) {
			// Better no results for once than one that nobody should see.
			wp_trigger_error( __METHOD__, $error->getMessage(), E_USER_WARNING );
			$condition = '1=0';
		}

		if ( $condition === '' ) {
			return $where;
		}

		$limited = self::together( $where, $condition );

		// When a host throws a statement away, WordPress gives the rows of the one before, and that was for the hidden posts.
		if ( strlen( $GLOBALS['wpdb']->remove_placeholder_escape( $limited ) ) > self::SHORT && ! Database::takes_long_ones() ) {
			wp_trigger_error( __METHOD__, "Ike's Fast Site Search for SEO: a search finds nothing, because its list of posts to leave out is too long for this host", E_USER_WARNING );

			return self::together( str_starts_with( $limited, 'WHERE' ) ? 'WHERE 1=1' : '', '1=0' );
		}

		return $limited;
	}

	/**
	 * @return string The condition for posts that aren't hidden, or an empty text when no post is.
	 */
	private function none_of_them(): string {
		$post   = "{$GLOBALS['wpdb']->posts}.ID";
		$hidden = $this->seo->hidden_posts();
		$wanted = $this->as_the_site_wants( $hidden );

		if ( count( $wanted ) <= self::SHORT_LIST ) {
			return $wanted ? "$post NOT IN (" . implode( ',', $wanted ) . ')' : '';
		}

		// Then the database looks them up again, and the statement only names those for which the site decides otherwise. WordPress keeps
		// results by their statement, so that has to be another one when other posts are hidden.
		$shown     = array_diff( $hidden, $wanted );
		$others    = array_diff( $wanted, $hidden );
		$condition = $hidden ? "$post NOT IN ( {$this->seo->select_hidden_posts()} ) /* " . md5( implode( ',', $hidden ) ) . ' */' : '1=1';
		$condition = $shown ? "( $condition OR $post IN (" . implode( ',', $shown ) . ') )' : $condition;

		return $others ? "$condition AND $post NOT IN (" . implode( ',', $others ) . ')' : $condition;
	}

	/**
	 * What was there gets parentheses, because another plugin may have added something with OR.
	 */
	private static function together( string $where, string $condition ): string {
		$where = preg_replace( '/^\s*WHERE\b/i', ' AND', $where, 1, $has_where );

		return ( $has_where ? 'WHERE 1=1' : '' ) . " AND (1=1 $where) AND $condition";
	}

	/**
	 * Who works on the site has to find these posts, to edit them or to link to them, in the admin or with an app. A page of
	 * the site itself can ask in the same ways, for example for results while somebody types. Then nobody finds them. Fast Site
	 * Search has the same rule for what the owner has left out.
	 */
	private static function is_for_editors( WP_Query $query ): bool {
		if ( ! is_user_logged_in() ) {
			return false;
		}

		// Some only work on pages, products or another type of their own, and may not edit posts.
		$types          = array_filter( array_map( get_post_type_object( ... ), (array) $query->get( 'post_type' ) ) );
		$can_edit_posts = current_user_can( 'edit_posts' );
		$can_edit_these = $can_edit_posts || array_filter( $types, fn ( WP_Post_Type $type ) => current_user_can( $type->cap->edit_posts ) );

		// Ajax, REST and the page for forms also answer the site itself.
		if ( ! wp_doing_ajax() && ! wp_is_serving_rest_request() && $GLOBALS['pagenow'] !== 'admin-post.php' ) {
			return is_admin() && $can_edit_these;
		}

		$page = (string) wp_get_raw_referer();

		// Some browsers only say which site asks. Then the editor still says that it edits.
		return ( $can_edit_posts && ( $page === '' || str_starts_with( "$page/", admin_url() ) ) )
			|| ( $can_edit_these && wp_is_serving_rest_request() && ( $_GET['context'] ?? '' ) === 'edit' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput -- It is only compared with a word, and only for who may edit.
	}
}

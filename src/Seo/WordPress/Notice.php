<?php

namespace IkesFastSiteSearchForSeo\Seo\WordPress;

/**
 * Says on the Plugins screen what is missing. Only there, because who sees that screen can change it, and only once to each
 * person, because it may be as they want it.
 */
final readonly class Notice {

	/** What a person was told last, with their other data. */
	private const string TOLD = 'ikes_fast_site_search_for_seo_told';

	/**
	 * @param string $needed_version Of Fast Site Search.
	 */
	public static function about_fast_site_search( string $needed_version ): void {
		self::tell(
			'ikes-fast-site-search',
			/* translators: %s: a version, such as 1.2.0 */
			sprintf( __( "Ike's Fast Site Search for SEO does nothing yet. It needs Ike's Fast Site Search %s or newer.", 'ikes-fast-site-search-for-seo' ), $needed_version )
		);
	}

	public static function about_seo_plugins(): void {
		self::tell(
			'seo-plugin',
			__( 'Ike\'s Fast Site Search for SEO does nothing yet. It works with Yoast SEO, Rank Math, All in One SEO, SEOPress and The SEO Framework, and none of them is active.', 'ikes-fast-site-search-for-seo' )
		);
	}

	private static function tell( string $subject, string $text ): void {
		$user = get_current_user_id();

		if ( get_user_meta( $user, self::TOLD, true ) === $subject ) {
			return;
		}

		wp_admin_notice(
			esc_html( $text ),
			array(
				'type'        => 'info',
				'dismissible' => true,
			)
		);
		update_user_meta( $user, self::TOLD, $subject );
	}
}

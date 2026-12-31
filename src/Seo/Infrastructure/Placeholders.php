<?php

namespace IkesFastSiteSearchForSeo\Seo\Infrastructure;

/**
 * What most SEO plugins fill in themselves, such as the title of the post or the name of the site.
 */
final class Placeholders {

	/**
	 * Each text on its own, as the SEO plugins do it. Otherwise a percent sign in the title and one in the description could look
	 * like the two ends of a placeholder, and all words between them would be gone.
	 *
	 * @param string $placeholder What one looks like, as a regular expression.
	 *
	 * @return string Only what somebody typed.
	 */
	public static function taken_out( string $placeholder, string $title, string $description ): string {
		return trim( implode( "\n", (array) preg_replace( $placeholder, ' ', array( $title, $description ) ) ) );
	}
}

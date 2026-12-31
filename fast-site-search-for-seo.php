<?php
/**
 * Plugin Name:       Fast Site Search for SEO
 * Description:       Keeps what you hide with your SEO plugin out of your site's search, and searches the keyphrases and descriptions you wrote there.
 * Version:           0.1.0
 * Requires at least: 6.5
 * Requires PHP:      8.3
 * Requires Plugins:  fast-site-search
 * Author:            Isaac Borup
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       fast-site-search-for-seo
 *
 * @package FastSiteSearchForSeo
 */

namespace FastSiteSearchForSeo;

defined( 'ABSPATH' ) || exit;

const VERSION = '0.1.0';

spl_autoload_register(
	static function ( string $class_name ): void {
		if ( ! str_starts_with( $class_name, __NAMESPACE__ . '\\' ) ) {
			return;
		}

		$file = __DIR__ . '/src/' . strtr( substr( $class_name, strlen( __NAMESPACE__ ) + 1 ), '\\', '/' ) . '.php';

		if ( is_file( $file ) ) {
			require $file;
		}
	}
);

( new Plugin() )->boot();

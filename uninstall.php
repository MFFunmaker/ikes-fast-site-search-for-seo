<?php
/**
 * Removes what the plugin has written when somebody deletes it: whom it has told that something is missing.
 *
 * @package IkesFastSiteSearchForSeo
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_metadata( 'user', 0, 'ikes_fast_site_search_for_seo_told', '', true );

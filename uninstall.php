<?php
/**
 * Clean uninstall (NFR-6.5): remove every option the plugin created.
 * No custom tables, no transients, no post meta — verse data lived in
 * static files, so deleting the plugin directory removes everything
 * else. Multisite: remove the per-site option on every site.
 *
 * The work happens inside a function so its variables are locals rather
 * than globals; a file-scope loop variable here would leak into the
 * global namespace.
 *
 * @package Prodigal_Verse
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

if ( ! function_exists( 'prodigal_verse_delete_options' ) ) {
	/**
	 * Deletes the plugin's options on the current site.
	 */
	function prodigal_verse_delete_options() {
		delete_option( 'prodigal_verse_settings' );
		delete_option( 'prodigal_verse_unknown_versions' );
	}
}

if ( ! function_exists( 'prodigal_verse_uninstall' ) ) {
	/**
	 * Removes plugin options everywhere, including across a network.
	 */
	function prodigal_verse_uninstall() {
		if ( is_multisite() ) {
			foreach ( get_sites( array( 'fields' => 'ids' ) ) as $site_id ) {
				switch_to_blog( $site_id );
				prodigal_verse_delete_options();
				restore_current_blog();
			}
			return;
		}
		prodigal_verse_delete_options();
	}
}

prodigal_verse_uninstall();

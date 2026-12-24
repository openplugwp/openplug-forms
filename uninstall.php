<?php
/**
 * Removes forms, entries, files and settings.
 *
 * @package OpenPlug\Forms
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require __DIR__ . '/includes/leave.php';

( static function () {
	$sites = is_multisite() ? get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) : array( 0 );
	foreach ( $sites as $site ) {
		$site && switch_to_blog( $site );
		global $wpdb;
		// phpcs:disable WordPress.DB
		foreach ( $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'openplug_form'" ) as $id ) {
			wp_delete_post( (int) $id, true );
		}
		// All together: one by one, thousands of entries would not end in time.
		$wpdb->query( "DELETE m FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE p.post_type = 'openplug_entry'" );
		$wpdb->query( "DELETE FROM {$wpdb->posts} WHERE post_type = 'openplug_entry'" );
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_openplug\_forms\_%' OR option_name LIKE '\_transient\_timeout\_openplug\_forms\_%'" );
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'openplug\_forms\_job\_%'" );
		$folder = wp_upload_dir()['basedir'] . '/openplug-forms';
		foreach ( is_dir( $folder ) ? scandir( $folder ) : array() as $name ) {
			if ( '.' !== $name && '..' !== $name ) {
				wp_delete_file( $folder . '/' . $name );
			}
		}
		if ( is_dir( $folder ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem() && $GLOBALS['wp_filesystem']->rmdir( $folder );
		}
		// phpcs:enable
		delete_option( 'openplug_forms' );
		delete_option( 'openplug_forms_tested' );
		delete_option( 'openplug_forms_secret' );
		wp_clear_scheduled_hook( 'openplug_forms_deliver' );
		wp_clear_scheduled_hook( 'openplug_forms_daily' );
		$site && restore_current_blog();
	}
	// Columns and boxes people chose in the dashboard.
	$GLOBALS['wpdb']->query( "DELETE FROM {$GLOBALS['wpdb']->usermeta} WHERE meta_key LIKE '%openplug\_form%' OR meta_key LIKE '%openplug\_entry%'" ); // phpcs:ignore WordPress.DB
} )();

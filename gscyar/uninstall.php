<?php
/**
 * Removes the plugin's table and options when the plugin is deleted.
 *
 * @package SearchConsoleYar
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;
$scyar_table = esc_sql( $wpdb->prefix . 'scyar_pages' );
$wpdb->query( "DROP TABLE IF EXISTS {$scyar_table}" ); // phpcs:ignore WordPress.DB
foreach ( array( 'scyar_key', 'scyar_meta', 'scyar_done', 'scyar_db_version', 'scyar_edits', 'scyar_digest', 'scyar_update_checked', 'scyar_activity' ) as $scyar_opt ) {
	delete_option( $scyar_opt );
}
delete_transient( 'scyar_push_site' );
delete_transient( 'scyar_gh_release' );
delete_transient( 'scyar_overview' );
delete_post_meta_by_key( '_scyar_edited' );
wp_clear_scheduled_hook( 'scyar_weekly_digest' );

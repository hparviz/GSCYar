<?php
/**
 * Loads the plugin: files, hooks, activation. The main file includes it only when no other
 * edition of the plugin is running.
 *
 * @package SearchConsoleYar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once SCYAR_DIR . 'includes/data.php';
require_once SCYAR_DIR . 'includes/rest.php';
require_once SCYAR_DIR . 'includes/edits.php';
require_once SCYAR_DIR . 'includes/digest.php';
require_once SCYAR_DIR . 'includes/adminbar.php';

// GitHub edition only. The WordPress.org edition is built without these files: it gets its
// translations from translate.wordpress.org and its updates from WordPress.org.
foreach ( array( 'i18n', 'updater' ) as $scyar_part ) {
	if ( file_exists( SCYAR_DIR . 'includes/' . $scyar_part . '.php' ) ) {
		require_once SCYAR_DIR . 'includes/' . $scyar_part . '.php';
	}
}
unset( $scyar_part );

if ( is_admin() ) {
	require_once SCYAR_DIR . 'includes/shell.php';
	require_once SCYAR_DIR . 'includes/admin.php';
	require_once SCYAR_DIR . 'includes/editor.php';
	require_once SCYAR_DIR . 'includes/columns.php';
	require_once SCYAR_DIR . 'includes/terms.php';
	require_once SCYAR_DIR . 'includes/dashboard.php';
	require_once SCYAR_DIR . 'includes/about.php';
	require_once SCYAR_DIR . 'includes/overview.php';
	require_once SCYAR_DIR . 'includes/tasks.php';
}

register_activation_hook( SCYAR_FILE, 'scyar_activate' );

/**
 * Creates the table and the connection key on activation.
 */
function scyar_activate() {
	scyar_install_table();
	if ( ! get_option( 'scyar_key' ) ) {
		add_option( 'scyar_key', scyar_new_key(), '', 'no' );
	}
}

register_deactivation_hook( SCYAR_FILE, 'scyar_deactivate' );

/**
 * Stops the weekly email event.
 */
function scyar_deactivate() {
	wp_clear_scheduled_hook( 'scyar_weekly_digest' );
}

add_action( 'plugins_loaded', 'scyar_maybe_upgrade' );

/**
 * Keeps the table schema current after plugin updates.
 */
function scyar_maybe_upgrade() {
	if ( get_option( 'scyar_db_version' ) !== SCYAR_DB_VERSION ) {
		scyar_install_table();
	}
}

<?php
/**
 * Plugin Name:       Search Console Yar
 * Plugin URI:        https://github.com/hparviz/GSCYar
 * Description:       Shows Search Console data and SEO tasks from the Search Console Yar sheet next to each post, page and product: clicks, rankings, queries missing from the content, cannibalization, internal link ideas and open tasks with a "done" button that syncs back to the sheet.
 * Version:           1.0.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            HamiD ParviZ
 * Author URI:        https://hparviz.ir/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       search-console-yar
 * Domain Path:       /languages
 *
 * @package SearchConsoleYar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SCYAR_VERSION', '1.0.0' );
define( 'SCYAR_DB_VERSION', '1' );
define( 'SCYAR_FILE', __FILE__ );
define( 'SCYAR_DIR', plugin_dir_path( __FILE__ ) );
define( 'SCYAR_URL', plugin_dir_url( __FILE__ ) );

require_once SCYAR_DIR . 'includes/data.php';
require_once SCYAR_DIR . 'includes/rest.php';

if ( is_admin() ) {
	require_once SCYAR_DIR . 'includes/admin.php';
	require_once SCYAR_DIR . 'includes/editor.php';
	require_once SCYAR_DIR . 'includes/columns.php';
}

register_activation_hook( __FILE__, 'scyar_activate' );

/**
 * Creates the table and the connection key on activation.
 */
function scyar_activate() {
	scyar_install_table();
	if ( ! get_option( 'scyar_key' ) ) {
		add_option( 'scyar_key', scyar_new_key(), '', 'no' );
	}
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

add_action( 'init', 'scyar_load_textdomain' );

/**
 * Loads bundled translations (translate.wordpress.org ones take priority when available).
 */
function scyar_load_textdomain() {
	load_plugin_textdomain( 'search-console-yar', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
}

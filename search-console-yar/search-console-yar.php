<?php
/**
 * Plugin Name:       Search Console Yar
 * Plugin URI:        https://github.com/hparviz/GSCYar
 * Description:       Shows Search Console data and SEO tasks from the Search Console Yar sheet next to each post, page and product: clicks, rankings, queries missing from the content, cannibalization, internal link ideas and open tasks with a "done" button that syncs back to the sheet.
 * Version:           1.1.1
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            HamiD ParviZ
 * Author URI:        https://hparviz.ir/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Update URI:        https://github.com/hparviz/GSCYar
 * Text Domain:       search-console-yar
 * Domain Path:       /languages
 *
 * @package SearchConsoleYar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The GitHub and the WordPress.org edition share their settings and names: only one of them can run.
// No function may be declared in this file, because PHP would do that before this check.
if ( defined( 'SCYAR_VERSION' ) ) {
	$scyar_this_file = __FILE__;
	require __DIR__ . '/includes/other-edition.php';
	return;
}

define( 'SCYAR_VERSION', '1.1.1' );
define( 'SCYAR_DB_VERSION', '1' );
define( 'SCYAR_FILE', __FILE__ );
define( 'SCYAR_DIR', plugin_dir_path( __FILE__ ) );
define( 'SCYAR_URL', plugin_dir_url( __FILE__ ) );
define( 'SCYAR_GITHUB_REPO', 'hparviz/GSCYar' );

require_once SCYAR_DIR . 'includes/plugin.php';

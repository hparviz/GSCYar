<?php
/**
 * GitHub edition only: sites that installed the plugin before 1.7 have search-console-yar.php as the
 * active plugin file. The main file is now gscyar.php: this file moves the active plugin entry over
 * and loads it, so the plugin stays active after the update. It has no plugin header, so WordPress
 * does not list it as a separate plugin.
 *
 * @package SearchConsoleYar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$scyar_old_file = plugin_basename( __FILE__ );
$scyar_new_file = dirname( $scyar_old_file ) . '/gscyar.php';
$scyar_active   = (array) get_option( 'active_plugins', array() );
$scyar_at       = array_search( $scyar_old_file, $scyar_active, true );
if ( false !== $scyar_at ) {
	$scyar_active[ $scyar_at ] = $scyar_new_file;
	update_option( 'active_plugins', array_values( array_unique( $scyar_active ) ) );
}
if ( is_multisite() ) {
	$scyar_network = (array) get_site_option( 'active_sitewide_plugins', array() );
	if ( isset( $scyar_network[ $scyar_old_file ] ) ) {
		$scyar_network[ $scyar_new_file ] = $scyar_network[ $scyar_old_file ];
		unset( $scyar_network[ $scyar_old_file ] );
		update_site_option( 'active_sitewide_plugins', $scyar_network );
	}
}
require_once __DIR__ . '/gscyar.php';

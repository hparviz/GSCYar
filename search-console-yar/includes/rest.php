<?php
/**
 * REST endpoints the sheet calls: ping, pending done marks, push.
 * Every endpoint needs the connection key shown on the plugin's settings page.
 *
 * @package SearchConsoleYar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'rest_api_init', 'scyar_register_routes' );

/**
 * Registers the routes.
 */
function scyar_register_routes() {
	$ns = 'scyar/v1';
	register_rest_route(
		$ns,
		'/ping',
		array(
			'methods'             => array( 'GET', 'POST' ),
			'callback'            => 'scyar_rest_ping',
			'permission_callback' => 'scyar_rest_auth',
		)
	);
	register_rest_route(
		$ns,
		'/pending',
		array(
			'methods'             => array( 'GET', 'POST' ),
			'callback'            => 'scyar_rest_pending',
			'permission_callback' => 'scyar_rest_auth',
		)
	);
	register_rest_route(
		$ns,
		'/push',
		array(
			'methods'             => 'POST',
			'callback'            => 'scyar_rest_push',
			'permission_callback' => 'scyar_rest_auth',
		)
	);
}

/**
 * Checks the connection key (header X-SCYAR-Key, or "key" in the JSON body).
 *
 * @param WP_REST_Request $req Request.
 * @return true|WP_Error
 */
function scyar_rest_auth( $req ) {
	$given = sanitize_text_field( (string) $req->get_header( 'x_scyar_key' ) );
	if ( '' === $given ) {
		$json  = $req->get_json_params();
		$given = is_array( $json ) && isset( $json['key'] ) && is_string( $json['key'] ) ? sanitize_text_field( $json['key'] ) : '';
	}
	$key = (string) get_option( 'scyar_key' );
	if ( '' === $key || '' === $given || ! hash_equals( $key, $given ) ) {
		return new WP_Error( 'scyar_bad_key', 'Invalid connection key.', array( 'status' => 401 ) );
	}
	return true;
}

/**
 * Connection test.
 *
 * @return array
 */
function scyar_rest_ping() {
	$meta = scyar_meta();
	return array(
		'ok'      => true,
		'plugin'  => SCYAR_VERSION,
		'home'    => home_url( '/' ),
		'synced'  => isset( $meta['synced'] ) ? (int) $meta['synced'] : 0,
		'pending' => count( scyar_done_marks() ),
		'edits'   => count( scyar_edits() ),
	);
}

/**
 * Tasks marked done in WordPress since the last sync.
 *
 * @return array
 */
function scyar_rest_pending() {
	$out = array();
	foreach ( scyar_done_marks() as $key => $m ) {
		$user  = ! empty( $m['u'] ) ? get_userdata( (int) $m['u'] ) : null;
		$out[] = array(
			'k'  => (string) $key,
			'd'  => isset( $m['d'] ) ? $m['d'] : '',
			'p'  => isset( $m['p'] ) ? $m['p'] : '',
			'by' => $user ? $user->display_name : '',
		);
	}
	$edits = array();
	foreach ( scyar_edits() as $key => $e ) {
		$user    = ! empty( $e['u'] ) ? get_userdata( (int) $e['u'] ) : null;
		$edits[] = array(
			'k'  => (string) $key,
			'd'  => isset( $e['d'] ) ? $e['d'] : '',
			'p'  => isset( $e['p'] ) ? $e['p'] : '',
			't'  => isset( $e['t'] ) ? $e['t'] : '',
			'n'  => isset( $e['n'] ) ? (int) $e['n'] : 1,
			'by' => $user ? $user->display_name : '',
		);
	}
	return array(
		'ok'    => true,
		'done'  => $out,
		'edits' => $edits,
	);
}

/**
 * One part of a data push. Body: batch, part, parts, site, pages, ack.
 *
 * @param WP_REST_Request $req Request.
 * @return array|WP_Error
 */
function scyar_rest_push( $req ) {
	$b     = $req->get_json_params();
	$b     = is_array( $b ) ? $b : array();
	$batch = isset( $b['batch'] ) ? preg_replace( '/[^A-Za-z0-9\-]/', '', (string) $b['batch'] ) : '';
	$part  = isset( $b['part'] ) ? (int) $b['part'] : -1;
	$parts = isset( $b['parts'] ) ? (int) $b['parts'] : 0;
	if ( '' === $batch || $part < 0 || $parts < 1 || $part >= $parts || ! isset( $b['pages'] ) || ! is_array( $b['pages'] ) ) {
		return new WP_Error( 'scyar_bad_body', 'Bad request body.', array( 'status' => 400 ) );
	}
	if ( 0 === $part ) {
		set_transient( 'scyar_push_site', isset( $b['site'] ) && is_array( $b['site'] ) ? scyar_clean( $b['site'] ) : array(), HOUR_IN_SECONDS );
		if ( ! empty( $b['ack'] ) && is_array( $b['ack'] ) ) {
			$marks = scyar_done_marks();
			$edits = scyar_edits();
			foreach ( $b['ack'] as $k ) {
				if ( is_string( $k ) ) {
					unset( $marks[ scyar_clean_ref( $k ) ], $edits[ scyar_clean_ref( $k ) ] );
				}
			}
			update_option( 'scyar_done', $marks, false );
			update_option( 'scyar_edits', $edits, false );
		}
	}
	$n    = scyar_import_pages( $batch, $b['pages'] );
	$done = false;
	if ( $part === $parts - 1 ) {
		scyar_finish_batch( $batch, get_transient( 'scyar_push_site' ), 'push' );
		delete_transient( 'scyar_push_site' );
		$done = true;
	}
	return array(
		'ok'    => true,
		'rows'  => $n,
		'final' => $done,
	);
}

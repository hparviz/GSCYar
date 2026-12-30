<?php
/**
 * Content edits log: when a published post or page that has Search Console data is edited, the date
 * is kept until the next sync. The sheet adds it to its Events tab ("Content update") so the effect
 * of the edit can be measured before and after. Loaded on every request, because the block editor
 * saves through the REST API.
 *
 * @package SearchConsoleYar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'post_updated', 'scyar_log_edit', 10, 3 );

/**
 * Edits waiting for the sheet: key => array( d => Y-m-d, p => path, t => title, u => user id, n => edits that day ).
 *
 * @return array
 */
function scyar_edits() {
	$e = get_option( 'scyar_edits' );
	return is_array( $e ) ? $e : array();
}

/**
 * Records a content edit of a published post that has data.
 *
 * @param int     $post_id Post id.
 * @param WP_Post $after   Post after the update.
 * @param WP_Post $before  Post before the update.
 */
function scyar_log_edit( $post_id, $after, $before ) {
	if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || 'publish' !== $after->post_status || 'publish' !== $before->post_status ) {
		return;
	}
	if ( ! in_array( $after->post_type, scyar_post_types(), true ) ) {
		return;
	}
	if ( $after->post_content === $before->post_content && $after->post_title === $before->post_title ) {
		return;
	}
	// Day of the last content edit, for the "effect of the last edit" box in the panel.
	update_post_meta( $post_id, '_scyar_edited', current_time( 'Y-m-d' ) );
	$row = scyar_row_for_post( $post_id );
	if ( ! $row ) {
		return;
	}
	$day   = current_time( 'Y-m-d' );
	$key   = 'e|' . $post_id . '|' . $day;
	$edits = scyar_edits();
	$n     = isset( $edits[ $key ]['n'] ) ? (int) $edits[ $key ]['n'] + 1 : 1;
	// One entry per post and day; at most 300 waiting entries.
	$edits[ $key ] = array(
		'd' => $day,
		'p' => $row->path,
		't' => wp_strip_all_tags( $after->post_title ),
		'u' => get_current_user_id(),
		'n' => $n,
	);
	if ( count( $edits ) > 300 ) {
		$edits = array_slice( $edits, -300, null, true );
	}
	update_option( 'scyar_edits', $edits, false );
	scyar_log_activity( 'edit', $key, $row->path );
}

/**
 * Post types that get the panel, the list columns and the edits log.
 *
 * @return string[]
 */
function scyar_post_types() {
	$types = get_post_types(
		array(
			'public'  => true,
			'show_ui' => true,
		)
	);
	unset( $types['attachment'] );
	return (array) apply_filters( 'scyar_post_types', array_values( $types ) );
}

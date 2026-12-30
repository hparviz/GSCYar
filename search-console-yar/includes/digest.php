<?php
/**
 * Weekly email to authors (off by default): each author gets only their own posts that have open
 * tasks or are dropping, with links to edit them. Turned on in Search Console Yar > Connection.
 *
 * @package SearchConsoleYar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'scyar_weekly_digest', 'scyar_send_digest' );
add_action( 'init', 'scyar_digest_schedule' );

/**
 * Keeps the weekly event in line with the setting.
 */
function scyar_digest_schedule() {
	$on   = (bool) get_option( 'scyar_digest' );
	$next = wp_next_scheduled( 'scyar_weekly_digest' );
	if ( $on && ! $next ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'weekly', 'scyar_weekly_digest' );
	} elseif ( ! $on && $next ) {
		wp_clear_scheduled_hook( 'scyar_weekly_digest' );
	}
}

/**
 * Posts with data that need attention, grouped by author id.
 *
 * @return array author id => rows (post_id, path, clicks, position, d_clicks, d_pos, trend, is_drop, open_tasks, task_gain).
 */
function scyar_digest_rows() {
	global $wpdb;
	$meta = scyar_meta();
	if ( empty( $meta['batch'] ) ) {
		return array();
	}
	$table = esc_sql( scyar_table() );
	$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, path, clicks, position, d_clicks, d_pos, trend, is_drop, open_tasks, task_gain FROM {$table} WHERE batch = %s AND post_id > 0 AND ( open_tasks > 0 OR is_drop = 1 ) ORDER BY task_gain DESC, d_clicks ASC LIMIT 2000", $meta['batch'] ) ); // phpcs:ignore WordPress.DB
	$pend  = scyar_done_by_path();
	$out   = array();
	foreach ( (array) $rows as $r ) {
		$post = get_post( (int) $r->post_id );
		if ( ! $post || 'publish' !== $post->post_status ) {
			continue;
		}
		$r->open_tasks = max( 0, (int) $r->open_tasks - ( isset( $pend[ $r->path ] ) ? $pend[ $r->path ] : 0 ) );
		if ( ! $r->open_tasks && ! $r->is_drop ) {
			continue;
		}
		$r->title                          = get_the_title( $post );
		$out[ (int) $post->post_author ][] = $r;
	}
	return $out;
}

/**
 * Sends the weekly email.
 *
 * @param int $only_user Send only this user's email (test from the settings page), to that user.
 * @return int Emails sent.
 */
function scyar_send_digest( $only_user = 0 ) {
	$by_author = scyar_digest_rows();
	$sent      = 0;
	if ( $only_user ) {
		// Test: the posts of all authors, or a note that nothing needs attention, to the current user.
		$all = array();
		foreach ( $by_author as $rows ) {
			$all = array_merge( $all, $rows );
		}
		$by_author = array( (int) $only_user => $all );
	}
	foreach ( $by_author as $author_id => $rows ) {
		$user = get_userdata( (int) $author_id );
		if ( ! $user || ! is_email( $user->user_email ) || ( ! $rows && ! $only_user ) ) {
			continue;
		}
		$switched = function_exists( 'switch_to_user_locale' ) && switch_to_user_locale( $user->ID );
		$site     = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		/* translators: %s: site name */
		$subject = sprintf( __( '[%s] Your posts in Google this week', 'search-console-yar' ), $site );
		$body    = scyar_digest_html( $user, array_slice( $rows, 0, 30 ) );
		if ( wp_mail( $user->user_email, $subject, $body, array( 'Content-Type: text/html; charset=UTF-8' ) ) ) {
			++$sent;
		}
		if ( $switched ) {
			restore_previous_locale();
		}
	}
	return $sent;
}

/**
 * Email body.
 *
 * @param WP_User  $user User.
 * @param object[] $rows Rows.
 * @return string HTML.
 */
function scyar_digest_html( $user, $rows ) {
	$dir = is_rtl() ? 'rtl' : 'ltr';
	$h   = '<div dir="' . $dir . '" style="font-family:Tahoma,Arial,sans-serif;font-size:14px;line-height:1.8;color:#1d2327">';
	/* translators: %s: user's display name */
	$h .= '<p>' . esc_html( sprintf( __( 'Hello %s,', 'search-console-yar' ), $user->display_name ) ) . '</p>';
	if ( ! $rows ) {
		$h .= '<p>' . esc_html__( 'None of your posts has open SEO tasks or a drop in Google this week.', 'search-console-yar' ) . '</p>';
	} else {
		$h .= '<p>' . esc_html__( 'These posts of yours have open SEO tasks or are losing clicks from Google. Open a post to see the tasks and the details below the editor.', 'search-console-yar' ) . '</p>';
		$h .= '<table cellpadding="6" style="border-collapse:collapse;width:100%"><tr style="background:#f0f0f1"><th align="start">' . esc_html__( 'Post', 'search-console-yar' ) . '</th><th>' . esc_html__( 'Clicks', 'search-console-yar' ) . '</th><th>' . esc_html__( 'Position', 'search-console-yar' ) . '</th><th>' . esc_html__( 'Open tasks', 'search-console-yar' ) . '</th></tr>';
		foreach ( $rows as $r ) {
			$link  = get_edit_post_link( (int) $r->post_id, 'raw' );
			$trend = $r->is_drop ? ' <span style="color:#c62828">' . esc_html( $r->trend ) . '</span>' : '';
			$h    .= '<tr style="border-bottom:1px solid #eee"><td><a href="' . esc_url( $link ? $link . '#scyar-panel' : home_url( $r->path ) ) . '">' . esc_html( $r->title ) . '</a>' . $trend . '</td>';
			$h    .= '<td align="center">' . esc_html( number_format_i18n( (int) $r->clicks ) ) . '</td><td align="center">' . esc_html( $r->position ? number_format_i18n( (float) $r->position, 1 ) : '–' ) . '</td><td align="center">' . esc_html( number_format_i18n( (int) $r->open_tasks ) ) . '</td></tr>';
		}
		$h .= '</table>';
	}
	$h .= '<p style="color:#777;font-size:12px">' . esc_html__( 'Sent by the Search Console Yar plugin. An administrator can turn this email off in Search Console Yar > Connection.', 'search-console-yar' ) . '</p></div>';
	return $h;
}

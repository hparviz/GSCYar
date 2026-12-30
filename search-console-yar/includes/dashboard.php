<?php
/**
 * Dashboard widget: last sync, dropping pages and pages with the most open work.
 *
 * @package SearchConsoleYar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'wp_dashboard_setup', 'scyar_dashboard_setup' );

/**
 * Registers the widget for users who can edit posts.
 */
function scyar_dashboard_setup() {
	if ( current_user_can( 'edit_posts' ) ) {
		wp_add_dashboard_widget( 'scyar_dashboard', __( 'Search Console Yar', 'search-console-yar' ), 'scyar_render_dashboard' );
	}
}

/**
 * Widget body.
 */
function scyar_render_dashboard() {
	global $wpdb;
	$meta = scyar_meta();
	echo '<div class="scyar-dash">';
	if ( empty( $meta['batch'] ) ) {
		echo '<p>' . esc_html__( 'No data yet. Connect the Search Console Yar sheet to this site first.', 'search-console-yar' ) . '</p></div>';
		return;
	}
	$table = esc_sql( scyar_table() );
	$sum   = $wpdb->get_row( $wpdb->prepare( "SELECT SUM(clicks) AS cl, SUM(open_tasks) AS t, SUM(is_drop) AS dr, COUNT(*) AS n FROM {$table} WHERE batch = %s", $meta['batch'] ) ); // phpcs:ignore WordPress.DB
	$drops = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE batch = %s AND is_drop = 1 ORDER BY d_clicks ASC LIMIT 5", $meta['batch'] ) ); // phpcs:ignore WordPress.DB
	$work  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE batch = %s AND open_tasks > 0 ORDER BY task_gain DESC LIMIT 5", $meta['batch'] ) ); // phpcs:ignore WordPress.DB
	$pend  = count( scyar_done_marks() );

	echo '<div class="scyar-dash-kpis">';
	scyar_kpi( __( 'Clicks', 'search-console-yar' ), number_format_i18n( (int) $sum->cl ), '' );
	scyar_kpi( __( 'Open tasks', 'search-console-yar' ), number_format_i18n( max( 0, (int) $sum->t - $pend ) ), '' );
	scyar_kpi( __( 'Dropping pages', 'search-console-yar' ), number_format_i18n( (int) $sum->dr ), '' );
	echo '</div>';
	echo '<p class="scyar-muted">' . esc_html( scyar_sync_text() ) . '</p>';

	if ( $drops ) {
		echo '<h3>' . esc_html__( 'Dropping pages', 'search-console-yar' ) . '</h3><ul class="scyar-dash-list">';
		foreach ( $drops as $r ) {
			echo '<li>' . wp_kses_post( scyar_page_link( $r ) . ' ' . scyar_delta( $r->d_clicks, false ) ) . '</li>';
		}
		echo '</ul>';
	}
	if ( $work ) {
		echo '<h3>' . esc_html__( 'Most extra clicks from open tasks', 'search-console-yar' ) . '</h3><ul class="scyar-dash-list">';
		foreach ( $work as $r ) {
			/* translators: %s: clicks per month */
			echo '<li>' . wp_kses_post( scyar_page_link( $r ) ) . ' <span class="scyar-muted">' . esc_html( sprintf( __( '+%s clicks/month possible', 'search-console-yar' ), number_format_i18n( (float) $r->task_gain ) ) ) . '</span></li>';
		}
		echo '</ul>';
	}
	if ( $pend ) {
		/* translators: %s: number of tasks */
		echo '<p class="scyar-muted">' . esc_html( sprintf( __( '%s tasks marked done here are waiting for the next sync to reach the sheet.', 'search-console-yar' ), number_format_i18n( $pend ) ) ) . '</p>';
	}
	echo '<p><a class="button" href="' . esc_url( admin_url( 'admin.php?page=scyar-tasks' ) ) . '">' . esc_html__( 'All open tasks', 'search-console-yar' ) . '</a></p>';
	echo '</div>';
}

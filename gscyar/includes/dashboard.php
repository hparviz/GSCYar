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
		wp_add_dashboard_widget( 'scyar_dashboard', __( 'Search Console Yar', 'gscyar' ), 'scyar_render_dashboard' );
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
		echo '<p>' . esc_html__( 'No data yet. Connect the Search Console Yar sheet to this site first.', 'gscyar' ) . '</p></div>';
		return;
	}
	$table = esc_sql( scyar_table() );
	if ( ! current_user_can( 'edit_others_posts' ) ) {
		scyar_render_dashboard_author( $meta, $table );
		return;
	}
	$sum   = $wpdb->get_row( $wpdb->prepare( "SELECT SUM(clicks) AS cl, SUM(open_tasks) AS t, SUM(is_drop) AS dr, COUNT(*) AS n FROM {$table} WHERE batch = %s", $meta['batch'] ) ); // phpcs:ignore WordPress.DB
	$drops = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE batch = %s AND is_drop = 1 ORDER BY d_clicks ASC LIMIT 5", $meta['batch'] ) ); // phpcs:ignore WordPress.DB
	$work  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE batch = %s AND open_tasks > 0 ORDER BY task_gain DESC LIMIT 5", $meta['batch'] ) ); // phpcs:ignore WordPress.DB
	$pend  = count( scyar_done_marks() );

	$st    = function_exists( 'scyar_overview_stats' ) ? scyar_overview_stats() : null;
	$daily = isset( $meta['daily'] ) && is_array( $meta['daily'] ) ? $meta['daily'] : array();
	$chg   = '';
	if ( count( $daily ) >= 56 ) {
		$cur  = array_sum( wp_list_pluck( array_slice( $daily, -28 ), 1 ) );
		$prev = array_sum( wp_list_pluck( array_slice( $daily, -56, 28 ), 1 ) );
		if ( $prev ) {
			$chg = scyar_delta( 100 * ( $cur - $prev ) / $prev, false );
		}
	}

	echo '<div class="scyar-dash-kpis">';
	scyar_kpi( __( 'Clicks', 'gscyar' ), number_format_i18n( (int) $sum->cl ), '' );
	scyar_kpi( __( 'Open tasks', 'gscyar' ), number_format_i18n( max( 0, (int) $sum->t - $pend ) ), '' );
	scyar_kpi( __( 'Dropping pages', 'gscyar' ), number_format_i18n( (int) $sum->dr ), '' );
	echo '</div>';
	echo '<p class="scyar-muted">' . esc_html( scyar_sync_text() ) . '</p>';

	if ( count( $daily ) > 1 && function_exists( 'scyar_svg_line' ) ) {
		$pts = array();
		foreach ( array_slice( $daily, -90 ) as $d ) {
			$pts[] = array( $d[0], $d[1] );
		}
		echo '<div class="scyar-dash-chart"><h3>' . esc_html__( 'Clicks per day', 'gscyar' );
		if ( $chg ) {
			/* translators: %s: percent change, already formatted */
			echo ' <span class="scyar-dash-chg">' . wp_kses_post( sprintf( __( '%s%% in the last 28 days', 'gscyar' ), $chg ) ) . '</span>';
		}
		echo '</h3>';
		echo scyar_svg_line( $pts, '#1a73e8', false, 0, 640 ); // phpcs:ignore WordPress.Security.EscapeOutput -- built and escaped in scyar_svg_line().
		echo '</div>';
	}

	if ( $st ) {
		$lv = $st['level'];
		scyar_stack(
			__( 'Open tasks by priority', 'gscyar' ),
			array(
				array( __( 'High', 'gscyar' ), isset( $lv['high'] ) ? $lv['high'] : 0, '#ef4444' ),
				array( __( 'Medium', 'gscyar' ), isset( $lv['mid'] ) ? $lv['mid'] : 0, '#f59e0b' ),
				array( __( 'Low', 'gscyar' ), isset( $lv['low'] ) ? $lv['low'] : 0, '#eab308' ),
			)
		);
		scyar_stack(
			__( 'Growing and dropping pages', 'gscyar' ),
			array(
				array( __( 'Growing', 'gscyar' ), $st['move'][0], '#22c55e' ),
				array( __( 'Steady', 'gscyar' ), $st['move'][1], '#cbd5e1' ),
				array( __( 'Dropping', 'gscyar' ), $st['move'][2], '#ef4444' ),
			)
		);
	}

	if ( $drops ) {
		echo '<h3>' . esc_html__( 'Dropping pages', 'gscyar' ) . '</h3><ul class="scyar-dash-list">';
		foreach ( $drops as $r ) {
			echo '<li>' . wp_kses_post( scyar_page_link( $r ) . ' ' . scyar_delta( $r->d_clicks, false ) ) . '</li>';
		}
		echo '</ul>';
	}
	if ( $work ) {
		echo '<h3>' . esc_html__( 'Most extra clicks from open tasks', 'gscyar' ) . '</h3><ul class="scyar-dash-list">';
		foreach ( $work as $r ) {
			/* translators: %s: clicks per month */
			echo '<li>' . wp_kses_post( scyar_page_link( $r ) ) . ' <span class="scyar-muted">' . esc_html( sprintf( __( '+%s clicks/month possible', 'gscyar' ), number_format_i18n( (float) $r->task_gain ) ) ) . '</span></li>';
		}
		echo '</ul>';
	}
	if ( $pend ) {
		/* translators: %s: number of tasks */
		echo '<p class="scyar-muted">' . esc_html( sprintf( __( '%s tasks marked done here are waiting for the next sync to reach the sheet.', 'gscyar' ), number_format_i18n( $pend ) ) ) . '</p>';
	}
	echo '<p class="scyar-dash-actions"><a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=scyar' ) ) . '">' . esc_html__( 'Dashboard and charts', 'gscyar' ) . '</a> <a class="button" href="' . esc_url( admin_url( 'admin.php?page=scyar-tasks' ) ) . '">' . esc_html__( 'All open tasks', 'gscyar' ) . '</a></p>';
	echo '</div>';
}

/**
 * One stacked bar with its legend.
 *
 * @param string $title Title.
 * @param array  $parts List of [label, value, color].
 */
function scyar_stack( $title, $parts ) {
	$tot = array_sum( wp_list_pluck( $parts, 1 ) );
	if ( ! $tot ) {
		return;
	}
	echo '<div class="scyar-stack"><h3>' . esc_html( $title ) . '</h3><div class="scyar-stack-bar">';
	foreach ( $parts as $p ) {
		if ( $p[1] ) {
			echo '<i style="width:' . esc_attr( round( 100 * $p[1] / $tot, 2 ) ) . '%;background:' . esc_attr( $p[2] ) . '" title="' . esc_attr( $p[0] . ': ' . number_format_i18n( $p[1] ) ) . '"></i>';
		}
	}
	echo '</div><ul class="scyar-legend scyar-legend-inline">';
	foreach ( $parts as $p ) {
		echo '<li><i style="background:' . esc_attr( $p[2] ) . '"></i>' . esc_html( $p[0] ) . ' <b>' . esc_html( number_format_i18n( $p[1] ) ) . '</b></li>';
	}
	echo '</ul></div>';
}

/**
 * Widget for authors: only their own posts.
 *
 * @param array  $meta  Sync meta.
 * @param string $table Table name (escaped).
 */
function scyar_render_dashboard_author( $meta, $table ) {
	global $wpdb;
	$uid   = get_current_user_id();
	$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT t.* FROM {$table} t INNER JOIN {$wpdb->posts} p ON p.ID = t.post_id WHERE t.batch = %s AND p.post_author = %d ORDER BY t.task_gain DESC", $meta['batch'], $uid ) ); // phpcs:ignore WordPress.DB
	$marks = scyar_done_marks();
	$cl    = 0;
	$open  = 0;
	$drops = array();
	$work  = array();
	foreach ( (array) $rows as $r ) {
		$cl += (int) $r->clicks;
		if ( $r->is_drop ) {
			$drops[] = $r;
		}
		if ( $r->open_tasks ) {
			$p = json_decode( $r->data, true );
			$n = 0;
			foreach ( isset( $p['t'] ) && is_array( $p['t'] ) ? $p['t'] : array() as $t ) {
				$key = isset( $t['k'] ) ? (string) $t['k'] : '';
				if ( ! scyar_is_closed( isset( $t['s'] ) ? $t['s'] : '' ) && ! isset( $marks[ $key ] ) ) {
					++$n;
				}
			}
			$open += $n;
			if ( $n ) {
				$work[] = array( $r, $n );
			}
		}
	}
	echo '<p class="scyar-muted">' . esc_html__( 'Your posts only.', 'gscyar' ) . '</p>';
	echo '<div class="scyar-dash-kpis">';
	scyar_kpi( __( 'Clicks', 'gscyar' ), number_format_i18n( $cl ), '' );
	scyar_kpi( __( 'Open tasks', 'gscyar' ), number_format_i18n( $open ), '' );
	scyar_kpi( __( 'Dropping pages', 'gscyar' ), number_format_i18n( count( $drops ) ), '' );
	echo '</div>';
	echo '<p class="scyar-muted">' . esc_html( scyar_sync_text() ) . '</p>';
	if ( ! $rows ) {
		echo '<p>' . esc_html__( 'None of your posts has Search Console data yet.', 'gscyar' ) . '</p>';
	}
	if ( $work ) {
		echo '<h3>' . esc_html__( 'Your posts with open tasks', 'gscyar' ) . '</h3><ul class="scyar-dash-list">';
		foreach ( array_slice( $work, 0, 8 ) as $w ) {
			$link = get_edit_post_link( (int) $w[0]->post_id );
			/* translators: %s: number of tasks */
			echo '<li>' . wp_kses_post( scyar_page_link( $w[0] ) ) . ' <span class="scyar-muted">' . esc_html( sprintf( _n( '%s task', '%s tasks', $w[1], 'gscyar' ), number_format_i18n( $w[1] ) ) ) . '</span>';
			if ( $link ) {
				echo ' <a href="' . esc_url( $link . '#scyar-panel' ) . '">' . esc_html__( 'Open the panel', 'gscyar' ) . '</a>';
			}
			echo '</li>';
		}
		echo '</ul>';
	}
	if ( $drops ) {
		echo '<h3>' . esc_html__( 'Your dropping pages', 'gscyar' ) . '</h3><ul class="scyar-dash-list">';
		foreach ( array_slice( $drops, 0, 5 ) as $r ) {
			echo '<li>' . wp_kses_post( scyar_page_link( $r ) . ' ' . scyar_delta( $r->d_clicks, false ) ) . '</li>';
		}
		echo '</ul>';
	}
	echo '<p class="scyar-dash-actions"><a class="button" href="' . esc_url( admin_url( 'admin.php?page=scyar-tasks&scyar_author=' . $uid ) ) . '">' . esc_html__( 'All my open tasks', 'gscyar' ) . '</a></p>';
	echo '</div>';
}

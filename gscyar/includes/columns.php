<?php
/**
 * Columns and filters on the posts, pages and products lists.
 *
 * @package SearchConsoleYar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_init', 'scyar_register_columns' );

/**
 * Hooks the columns into every supported post type.
 */
function scyar_register_columns() {
	$meta = scyar_meta();
	if ( empty( $meta['batch'] ) ) {
		return;
	}
	foreach ( scyar_post_types() as $type ) {
		add_filter( "manage_{$type}_posts_columns", 'scyar_columns' );
		add_action( "manage_{$type}_posts_custom_column", 'scyar_column_cell', 10, 2 );
		add_filter( "manage_edit-{$type}_sortable_columns", 'scyar_sortable' );
	}
	add_action( 'restrict_manage_posts', 'scyar_filter_dropdown' );
	add_action( 'pre_get_posts', 'scyar_filter_query' );
	add_filter( 'posts_clauses', 'scyar_sort_clauses', 10, 2 );
}

/**
 * Adds the columns.
 *
 * @param array $cols Columns.
 * @return array
 */
function scyar_columns( $cols ) {
	$cols['scyar_clicks'] = __( 'Search clicks', 'gscyar' );
	$cols['scyar_tasks']  = __( 'SEO tasks', 'gscyar' );
	return $cols;
}

/**
 * Sortable columns.
 *
 * @param array $cols Columns.
 * @return array
 */
function scyar_sortable( $cols ) {
	$cols['scyar_clicks'] = 'scyar_clicks';
	$cols['scyar_tasks']  = 'scyar_tasks';
	return $cols;
}

/**
 * Cell content. Rows for the whole screen are loaded once.
 *
 * @param string $col     Column.
 * @param int    $post_id Post id.
 */
function scyar_column_cell( $col, $post_id ) {
	static $rows = null, $pending = null;
	if ( 'scyar_clicks' !== $col && 'scyar_tasks' !== $col ) {
		return;
	}
	if ( null === $rows ) {
		global $wp_query;
		$ids     = $wp_query && ! empty( $wp_query->posts ) ? wp_list_pluck( $wp_query->posts, 'ID' ) : array( $post_id );
		$rows    = scyar_rows_for_posts( $ids );
		$pending = scyar_done_by_path();
	}
	$r = isset( $rows[ $post_id ] ) ? $rows[ $post_id ] : null;
	if ( ! $r ) {
		echo '<span class="scyar-muted">–</span>';
		return;
	}
	if ( 'scyar_clicks' === $col ) {
		echo '<strong>' . esc_html( number_format_i18n( $r->clicks ) ) . '</strong> ' . wp_kses( scyar_delta( $r->d_clicks, false ), array( 'span' => array( 'class' => array() ) ) );
		echo '<br><span class="scyar-muted">' . esc_html__( 'pos.', 'gscyar' ) . ' ' . esc_html( $r->position ? number_format_i18n( $r->position, 1 ) : '–' ) . '</span> ' . wp_kses( scyar_delta( $r->d_pos, true ), array( 'span' => array( 'class' => array() ) ) );
		if ( $r->is_drop ) {
			echo '<br><span class="scyar-down">' . esc_html( $r->trend ) . '</span>';
			$mod = get_post_field( 'post_modified', $post_id );
			if ( $mod && strtotime( $mod ) < scyar_stale_before() ) {
				/* translators: %s: time since the last update, like "8 months" */
				echo '<br><span class="scyar-stale" title="' . esc_attr( sprintf( __( 'Losing clicks and not updated for %s. A content refresh is the usual fix.', 'gscyar' ), human_time_diff( strtotime( $mod ) ) ) ) . '">' . esc_html__( 'Old and dropping', 'gscyar' ) . '</span>';
			}
		}
		return;
	}
	$open = max( 0, (int) $r->open_tasks - ( isset( $pending[ $r->path ] ) ? $pending[ $r->path ] : 0 ) );
	if ( $open ) {
		/* translators: %s: number of tasks */
		echo '<a href="' . esc_url( get_edit_post_link( $post_id ) ) . '#scyar-panel">' . esc_html( sprintf( _n( '%s open task', '%s open tasks', $open, 'gscyar' ), number_format_i18n( $open ) ) ) . '</a>';
	} else {
		echo '<span class="scyar-muted">✓</span>';
	}
}

/**
 * Filter dropdown above the list.
 *
 * @param string $post_type Post type.
 */
function scyar_filter_dropdown( $post_type ) {
	if ( ! in_array( $post_type, scyar_post_types(), true ) ) {
		return;
	}
	$cur  = isset( $_GET['scyar_f'] ) ? sanitize_key( wp_unslash( $_GET['scyar_f'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	$opts = array(
		''      => __( 'Search Console: all', 'gscyar' ),
		'drop'  => __( 'Dropping', 'gscyar' ),
		'stale' => __( 'Old and dropping', 'gscyar' ),
		'tasks' => __( 'Has open tasks', 'gscyar' ),
		'top'   => __( 'Most clicks', 'gscyar' ),
		'none'  => __( 'No search data', 'gscyar' ),
	);
	echo '<select name="scyar_f">';
	foreach ( $opts as $v => $label ) {
		echo '<option value="' . esc_attr( $v ) . '"' . selected( $cur, $v, false ) . '>' . esc_html( $label ) . '</option>';
	}
	echo '</select>';
}

/**
 * Applies the filter.
 *
 * @param WP_Query $q Query.
 */
function scyar_filter_query( $q ) {
	global $wpdb;
	if ( ! is_admin() || ! $q->is_main_query() ) {
		return;
	}
	$f = isset( $_GET['scyar_f'] ) ? sanitize_key( wp_unslash( $_GET['scyar_f'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	if ( '' === $f ) {
		return;
	}
	$meta  = scyar_meta();
	$table = esc_sql( scyar_table() );
	if ( 'top' === $f ) {
		$q->set( 'orderby', 'scyar_clicks' );
		$q->set( 'order', 'DESC' );
		return;
	}
	if ( 'none' === $f ) {
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$table} WHERE batch = %s AND post_id > 0", $meta['batch'] ) ); // phpcs:ignore WordPress.DB
		$q->set( 'post__not_in', array_map( 'intval', $ids ) );
		return;
	}
	if ( 'stale' === $f ) {
		$q->set(
			'date_query',
			array(
				array(
					'column' => 'post_modified',
					'before' => gmdate( 'Y-m-d H:i:s', scyar_stale_before() ),
				),
			)
		);
		$q->set( 'orderby', 'modified' );
		$q->set( 'order', 'ASC' );
	}
	if ( 'tasks' === $f ) {
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$table} WHERE batch = %s AND post_id > 0 AND open_tasks > 0", $meta['batch'] ) ); // phpcs:ignore WordPress.DB
	} else {
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$table} WHERE batch = %s AND post_id > 0 AND is_drop = 1", $meta['batch'] ) ); // phpcs:ignore WordPress.DB
	}
	$q->set( 'post__in', $ids ? array_map( 'intval', $ids ) : array( 0 ) );
}

/**
 * Sorting by clicks or open tasks.
 *
 * @param array    $clauses Clauses.
 * @param WP_Query $q       Query.
 * @return array
 */
function scyar_sort_clauses( $clauses, $q ) {
	global $wpdb;
	$by = $q->get( 'orderby' );
	if ( ! is_admin() || ! $q->is_main_query() || ! in_array( $by, array( 'scyar_clicks', 'scyar_tasks' ), true ) ) {
		return $clauses;
	}
	$meta               = scyar_meta();
	$table              = esc_sql( scyar_table() );
	$order              = 'ASC' === strtoupper( (string) $q->get( 'order' ) ) ? 'ASC' : 'DESC';
	$col                = 'scyar_clicks' === $by ? 'clicks' : 'open_tasks';
	$clauses['join']   .= $wpdb->prepare( " LEFT JOIN (SELECT post_id AS scyar_pid, MAX({$col}) AS scyar_v FROM {$table} WHERE batch = %s AND post_id > 0 GROUP BY post_id) scyar_s ON scyar_s.scyar_pid = {$wpdb->posts}.ID", $meta['batch'] ); // phpcs:ignore WordPress.DB
	$clauses['orderby'] = "COALESCE(scyar_s.scyar_v, -1) {$order}, {$wpdb->posts}.post_date DESC";
	return $clauses;
}

/**
 * Posts last updated before this time count as old (default 6 months; filter scyar_stale_days).
 *
 * @return int Timestamp.
 */
function scyar_stale_before() {
	$days = (int) apply_filters( 'scyar_stale_days', 180 );
	return time() - max( 30, $days ) * DAY_IN_SECONDS;
}

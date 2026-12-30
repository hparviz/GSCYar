<?php
/**
 * Open tasks: filters (type, priority, author, search) and CSV export.
 *
 * @package SearchConsoleYar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_post_scyar_export', 'scyar_export_tasks' );

/**
 * Priority group of a task level: high, mid or low.
 *
 * @param string $lv Level from the sheet (emoji and text).
 * @return string
 */
function scyar_task_level( $lv ) {
	$lv = (string) $lv;
	if ( false !== strpos( $lv, '🔴' ) ) {
		return 'high';
	}
	return false !== strpos( $lv, '🟠' ) ? 'mid' : 'low';
}

/**
 * Filters from the request.
 *
 * @return array type, level, author, s.
 */
function scyar_task_filters() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters of a list.
	$f = array(
		'type'   => isset( $_GET['scyar_type'] ) ? sanitize_text_field( wp_unslash( $_GET['scyar_type'] ) ) : '',
		'level'  => isset( $_GET['scyar_level'] ) ? sanitize_key( wp_unslash( $_GET['scyar_level'] ) ) : '',
		'author' => isset( $_GET['scyar_author'] ) ? absint( $_GET['scyar_author'] ) : 0,
		's'      => isset( $_GET['scyar_s'] ) ? sanitize_text_field( wp_unslash( $_GET['scyar_s'] ) ) : '',
	);
	// phpcs:enable
	if ( ! in_array( $f['level'], array( 'high', 'mid', 'low' ), true ) ) {
		$f['level'] = '';
	}
	return $f;
}

/**
 * Pages with open tasks that match the filters.
 *
 * @param array $f     Filters from scyar_task_filters().
 * @param int   $limit Most pages to return.
 * @return array List of array( row, tasks, author id ).
 */
function scyar_filtered_tasks( $f, $limit = 100 ) {
	global $wpdb;
	$meta = scyar_meta();
	if ( empty( $meta['batch'] ) ) {
		return array();
	}
	$table  = esc_sql( scyar_table() );
	$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE batch = %s AND open_tasks > 0 ORDER BY task_gain DESC LIMIT 2000", $meta['batch'] ) ); // phpcs:ignore WordPress.DB
	$ids    = array_filter( array_map( 'intval', wp_list_pluck( (array) $rows, 'post_id' ) ) );
	$owners = array();
	if ( $ids ) {
		$ids = implode( ',', array_map( 'intval', array_unique( $ids ) ) );
		foreach ( (array) $wpdb->get_results( "SELECT ID, post_author, post_title FROM {$wpdb->posts} WHERE ID IN ({$ids})" ) as $p ) { // phpcs:ignore WordPress.DB
			$owners[ (int) $p->ID ] = array( (int) $p->post_author, (string) $p->post_title );
		}
	}
	$needle = '' !== $f['s'] ? scyar_norm_text( $f['s'] ) : '';
	$out    = array();
	foreach ( (array) $rows as $row ) {
		$pid    = (int) $row->post_id;
		$author = isset( $owners[ $pid ] ) ? $owners[ $pid ][0] : 0;
		if ( $f['author'] && $author !== $f['author'] ) {
			continue;
		}
		$p     = json_decode( $row->data, true );
		$title = isset( $owners[ $pid ] ) ? $owners[ $pid ][1] : '';
		$page  = scyar_norm_text( $title . ' ' . rawurldecode( $row->path ) );
		$keep  = array();
		foreach ( isset( $p['t'] ) && is_array( $p['t'] ) ? $p['t'] : array() as $t ) {
			if ( scyar_is_closed( isset( $t['s'] ) ? $t['s'] : '' ) ) {
				continue;
			}
			if ( '' !== $f['type'] && ( isset( $t['ty'] ) ? (string) $t['ty'] : '' ) !== $f['type'] ) {
				continue;
			}
			if ( '' !== $f['level'] && scyar_task_level( isset( $t['lv'] ) ? $t['lv'] : '' ) !== $f['level'] ) {
				continue;
			}
			if ( '' !== $needle ) {
				$hay = $page . scyar_norm_text( ( isset( $t['ty'] ) ? $t['ty'] : '' ) . ' ' . ( isset( $t['q'] ) ? $t['q'] : '' ) . ' ' . ( isset( $t['d'] ) ? $t['d'] : '' ) );
				if ( false === strpos( $hay, trim( $needle ) ) ) {
					continue;
				}
			}
			$keep[] = $t;
		}
		if ( $keep ) {
			$out[] = array( $row, $keep, $author );
			if ( count( $out ) >= $limit ) {
				break;
			}
		}
	}
	return $out;
}

/**
 * Filter bar above the open tasks.
 *
 * @param array $f Current filters.
 */
function scyar_render_task_filters( $f ) {
	$s     = scyar_overview_stats();
	$types = $s && ! empty( $s['types'] ) ? array_keys( $s['types'] ) : array();
	$users = get_users(
		array(
			'has_published_posts' => scyar_post_types(),
			'fields'              => array( 'ID', 'display_name' ),
			'number'              => 200,
		)
	);
	echo '<form method="get" class="scyar-filters"><input type="hidden" name="page" value="scyar-tasks">';
	echo '<input type="search" name="scyar_s" value="' . esc_attr( $f['s'] ) . '" placeholder="' . esc_attr__( 'Search page, query or task', 'gscyar' ) . '">';
	echo '<select name="scyar_type"><option value="">' . esc_html__( 'All types', 'gscyar' ) . '</option>';
	foreach ( $types as $ty ) {
		echo '<option value="' . esc_attr( $ty ) . '"' . selected( $f['type'], $ty, false ) . '>' . esc_html( $ty ) . '</option>';
	}
	echo '</select><select name="scyar_level"><option value="">' . esc_html__( 'All priorities', 'gscyar' ) . '</option>';
	foreach ( array(
		'high' => __( 'High', 'gscyar' ),
		'mid'  => __( 'Medium', 'gscyar' ),
		'low'  => __( 'Low', 'gscyar' ),
	) as $v => $label ) {
		echo '<option value="' . esc_attr( $v ) . '"' . selected( $f['level'], $v, false ) . '>' . esc_html( $label ) . '</option>';
	}
	echo '</select><select name="scyar_author"><option value="0">' . esc_html__( 'All authors', 'gscyar' ) . '</option>';
	foreach ( $users as $u ) {
		echo '<option value="' . esc_attr( (string) $u->ID ) . '"' . selected( $f['author'], (int) $u->ID, false ) . '>' . esc_html( $u->display_name ) . '</option>';
	}
	echo '</select> <button class="button">' . esc_html__( 'Filter', 'gscyar' ) . '</button>';
	if ( array_filter( $f ) ) {
		echo ' <a class="button-link" href="' . esc_url( admin_url( 'admin.php?page=scyar-tasks' ) ) . '">' . esc_html__( 'Clear', 'gscyar' ) . '</a>';
	}
	$export = wp_nonce_url(
		add_query_arg(
			array(
				'action'       => 'scyar_export',
				'scyar_type'   => $f['type'],
				'scyar_level'  => $f['level'],
				'scyar_author' => $f['author'],
				'scyar_s'      => $f['s'],
			),
			admin_url( 'admin-post.php' )
		),
		'scyar_export'
	);
	echo ' <a class="button scyar-export" href="' . esc_url( $export ) . '"><span class="dashicons dashicons-download" aria-hidden="true"></span> ' . esc_html__( 'Download CSV', 'gscyar' ) . '</a>';
	echo '</form>';
}

/**
 * Sends the filtered open tasks as a CSV file (opens in Excel and Google Sheets).
 */
function scyar_export_tasks() {
	if ( ! current_user_can( 'edit_posts' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'gscyar' ) );
	}
	check_admin_referer( 'scyar_export' );
	$list = scyar_filtered_tasks( scyar_task_filters(), 2000 );
	$lv   = array(
		'high' => __( 'High', 'gscyar' ),
		'mid'  => __( 'Medium', 'gscyar' ),
		'low'  => __( 'Low', 'gscyar' ),
	);
	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename=scyar-open-tasks-' . gmdate( 'Y-m-d' ) . '.csv' );
	$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
	fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- UTF-8 mark so Excel reads Persian text.
	fputcsv( $out, array( __( 'Page', 'gscyar' ), __( 'Address', 'gscyar' ), __( 'Author', 'gscyar' ), __( 'Priority', 'gscyar' ), __( 'Type', 'gscyar' ), __( 'Query', 'gscyar' ), __( 'Extra clicks per month', 'gscyar' ), __( 'What to do', 'gscyar' ), __( 'Status', 'gscyar' ) ) );
	$names = array();
	foreach ( $list as $item ) {
		list( $row, $tasks, $author ) = $item;
		if ( $author && ! isset( $names[ $author ] ) ) {
			$u                = get_userdata( $author );
			$names[ $author ] = $u ? $u->display_name : '';
		}
		$title = $row->post_id ? get_the_title( (int) $row->post_id ) : '';
		foreach ( $tasks as $t ) {
			fputcsv(
				$out,
				array_map(
					'scyar_csv_cell',
					array(
						$title ? $title : rawurldecode( $row->path ),
						$row->url ? $row->url : home_url( $row->path ),
						$author ? $names[ $author ] : '',
						$lv[ scyar_task_level( isset( $t['lv'] ) ? $t['lv'] : '' ) ],
						isset( $t['ty'] ) ? $t['ty'] : '',
						isset( $t['q'] ) ? $t['q'] : '',
						isset( $t['g'] ) ? round( (float) $t['g'] ) : '',
						isset( $t['d'] ) ? $t['d'] : '',
						isset( $t['s'] ) ? $t['s'] : '',
					)
				)
			);
		}
	}
	fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
	exit;
}

/**
 * Keeps a CSV cell from being read as a formula by spreadsheet apps.
 *
 * @param mixed $v Value.
 * @return string
 */
function scyar_csv_cell( $v ) {
	$v = html_entity_decode( (string) $v, ENT_QUOTES, 'UTF-8' );
	return preg_match( '/^[=+\-@\t\r]/', $v ) ? "'" . $v : $v;
}

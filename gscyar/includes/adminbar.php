<?php
/**
 * Toolbar item on the front end: clicks, position and open tasks of the page being viewed.
 *
 * @package SearchConsoleYar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_bar_menu', 'scyar_admin_bar', 85 );
add_action( 'wp_enqueue_scripts', 'scyar_admin_bar_style' );

/**
 * Row and edit link of the page being viewed, when the user may edit it.
 *
 * @return array|null array( row or null, edit link ).
 */
function scyar_front_row() {
	static $done = false, $out = null;
	if ( $done ) {
		return $out;
	}
	$done = true;
	if ( is_admin() || ! is_user_logged_in() || ! current_user_can( 'edit_posts' ) ) {
		return null;
	}
	$meta = scyar_meta();
	if ( empty( $meta['batch'] ) ) {
		return null;
	}
	$row  = null;
	$edit = '';
	if ( is_singular() ) {
		$id = (int) get_queried_object_id();
		if ( ! $id || ! current_user_can( 'edit_post', $id ) ) {
			return null;
		}
		$row  = scyar_row_for_post( $id );
		$edit = get_edit_post_link( $id, 'raw' );
	} elseif ( is_category() || is_tag() || is_tax() ) {
		$term = get_queried_object();
		if ( ! $term || empty( $term->term_id ) || ! current_user_can( 'edit_term', (int) $term->term_id ) ) {
			return null;
		}
		$row  = scyar_row_for_term( (int) $term->term_id );
		$edit = get_edit_term_link( $term );
	} elseif ( current_user_can( 'edit_others_posts' ) ) {
		global $wpdb;
		$uri   = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		$table = esc_sql( scyar_table() );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE batch = %s AND path_hash = %s LIMIT 1", $meta['batch'], md5( scyar_norm_path( $uri ) ) ) ); // phpcs:ignore WordPress.DB
	} else {
		return null;
	}
	$out = array( $row, $edit ? $edit . '#scyar-panel' : '' );
	return $out;
}

/**
 * Adds the toolbar item.
 *
 * @param WP_Admin_Bar $bar Toolbar.
 */
function scyar_admin_bar( $bar ) {
	$front = scyar_front_row();
	if ( ! $front ) {
		return;
	}
	list( $row, $link ) = $front;
	if ( ! $row ) {
		if ( ! $link ) {
			return;
		}
		$bar->add_node(
			array(
				'id'    => 'scyar',
				'title' => '<span class="ab-icon" aria-hidden="true"></span><span class="ab-label">' . esc_html__( 'No search data', 'gscyar' ) . '</span>',
				'href'  => $link,
				'meta'  => array( 'title' => __( 'Search Console has no data for this page yet.', 'gscyar' ) ),
			)
		);
		return;
	}
	$p     = json_decode( $row->data, true );
	$p     = is_array( $p ) ? $p : array();
	$marks = scyar_done_marks();
	$open  = array();
	foreach ( isset( $p['t'] ) && is_array( $p['t'] ) ? $p['t'] : array() as $t ) {
		$key = isset( $t['k'] ) ? (string) $t['k'] : '';
		if ( ! scyar_is_closed( isset( $t['s'] ) ? $t['s'] : '' ) && ! isset( $marks[ $key ] ) ) {
			$open[] = $t;
		}
	}
	$label = sprintf(
		/* translators: 1: clicks, 2: average position */
		__( '%1$s clicks · position %2$s', 'gscyar' ),
		number_format_i18n( $row->clicks ),
		$row->position ? number_format_i18n( $row->position, 1 ) : '–'
	);
	if ( $open ) {
		/* translators: %s: number of open tasks */
		$label .= ' · ' . sprintf( _n( '%s task', '%s tasks', count( $open ), 'gscyar' ), number_format_i18n( count( $open ) ) );
	}
	$bar->add_node(
		array(
			'id'    => 'scyar',
			'title' => '<span class="ab-icon" aria-hidden="true"></span><span class="ab-label">' . esc_html( $label ) . '</span>' . ( $open ? '<span class="scyar-ab-dot"></span>' : '' ),
			'href'  => $link ? $link : admin_url( 'admin.php?page=scyar' ),
		)
	);
	$items = array(
		/* translators: 1: clicks, 2: impressions */
		'kpi'   => sprintf( __( 'Clicks %1$s · Impressions %2$s', 'gscyar' ), number_format_i18n( $row->clicks ), number_format_i18n( $row->impressions ) ),
		/* translators: %s: CTR percent */
		'ctr'   => sprintf( __( 'CTR %s%%', 'gscyar' ), $row->impressions ? number_format_i18n( 100 * $row->clicks / $row->impressions, 1 ) : '0' ),
		'trend' => $row->trend ? (string) $row->trend : '',
	);
	if ( ! empty( $p['q'][0][0] ) ) {
		/* translators: %s: query */
		$items['query'] = sprintf( __( 'Top query: %s', 'gscyar' ), (string) $p['q'][0][0] );
	}
	foreach ( $items as $id => $text ) {
		if ( '' !== $text ) {
			$bar->add_node(
				array(
					'parent' => 'scyar',
					'id'     => 'scyar-' . $id,
					'title'  => esc_html( $text ),
				)
			);
		}
	}
	foreach ( array_slice( $open, 0, 5 ) as $i => $t ) {
		$bar->add_node(
			array(
				'parent' => 'scyar',
				'id'     => 'scyar-task-' . $i,
				'title'  => esc_html( trim( ( isset( $t['lv'] ) ? $t['lv'] . ' ' : '' ) . ( isset( $t['ty'] ) ? $t['ty'] : '' ) . ( ! empty( $t['q'] ) ? ': ' . $t['q'] : '' ) ) ),
				'href'   => $link ? $link : false,
			)
		);
	}
	if ( $link ) {
		$bar->add_node(
			array(
				'parent' => 'scyar',
				'id'     => 'scyar-panel',
				'title'  => esc_html__( 'Open the page panel', 'gscyar' ),
				'href'   => $link,
			)
		);
	}
	$bar->add_node(
		array(
			'parent' => 'scyar',
			'id'     => 'scyar-dash',
			'title'  => esc_html__( 'Search Console Yar dashboard', 'gscyar' ),
			'href'   => admin_url( 'admin.php?page=scyar' ),
		)
	);
}

/**
 * Icon of the toolbar item.
 */
function scyar_admin_bar_style() {
	if ( ! is_admin_bar_showing() || ! scyar_front_row() ) {
		return;
	}
	wp_add_inline_style( 'admin-bar', '#wpadminbar #wp-admin-bar-scyar .ab-icon:before{content:"\f179";top:2px}#wpadminbar .scyar-ab-dot{display:inline-block;width:8px;height:8px;border-radius:50%;background:#f59e0b;margin-inline-start:6px;vertical-align:middle}' );
}

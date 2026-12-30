<?php
/**
 * Categories, tags, product categories and other public taxonomies: the same panel on the term
 * edit screen and a Search clicks column in the terms list.
 *
 * @package SearchConsoleYar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_init', 'scyar_register_term_hooks' );

/**
 * Hooks for every public taxonomy with an admin screen.
 */
function scyar_register_term_hooks() {
	$taxes = (array) apply_filters(
		'scyar_taxonomies',
		get_taxonomies(
			array(
				'public'  => true,
				'show_ui' => true,
			)
		)
	);
	foreach ( $taxes as $tax ) {
		add_action( $tax . '_edit_form', 'scyar_render_term_panel', 20 );
		add_filter( 'manage_edit-' . $tax . '_columns', 'scyar_term_columns' );
		add_filter( 'manage_' . $tax . '_custom_column', 'scyar_term_column_cell', 10, 3 );
	}
}

/**
 * Panel below the term edit form.
 *
 * @param WP_Term $term Term.
 */
function scyar_render_term_panel( $term ) {
	$row = scyar_row_for_term( (int) $term->term_id );
	echo '<div id="scyar-panel" class="postbox scyar-term-box"><div class="postbox-header"><h2>' . esc_html__( 'Search Console Yar', 'search-console-yar' ) . '</h2></div><div class="inside">';
	if ( ! $row ) {
		echo '<p>' . esc_html__( 'This page has no Search Console data yet. New or unindexed pages show up here after Google starts showing them.', 'search-console-yar' ) . '</p>';
		echo '<p class="scyar-muted">' . esc_html( scyar_sync_text() ) . '</p>';
	} else {
		scyar_render_row_panel(
			$row,
			array(
				'post_id' => 0,
				'text'    => $term->name . ' ' . $term->description,
				'content' => $term->description,
			)
		);
	}
	echo '</div></div>';
}

/**
 * Adds the column.
 *
 * @param array $cols Columns.
 * @return array
 */
function scyar_term_columns( $cols ) {
	$cols['scyar_clicks'] = __( 'Search clicks', 'search-console-yar' );
	return $cols;
}

/**
 * Column cell.
 *
 * @param string $out     Output.
 * @param string $col     Column.
 * @param int    $term_id Term id.
 * @return string
 */
function scyar_term_column_cell( $out, $col, $term_id ) {
	static $rows = null;
	if ( 'scyar_clicks' !== $col ) {
		return $out;
	}
	if ( null === $rows ) {
		$ids = array();
		global $wp_list_table;
		if ( $wp_list_table && ! empty( $wp_list_table->items ) ) {
			$ids = wp_list_pluck( $wp_list_table->items, 'term_id' );
		}
		$rows = scyar_rows_for_terms( $ids ? $ids : array( $term_id ) );
	}
	if ( ! isset( $rows[ $term_id ] ) ) {
		$single = scyar_rows_for_terms( array( $term_id ) );
		if ( ! $single ) {
			return '<span class="scyar-muted">–</span>';
		}
		$rows[ $term_id ] = $single[ $term_id ];
	}
	$r     = $rows[ $term_id ];
	$html  = '<strong>' . esc_html( number_format_i18n( $r->clicks ) ) . '</strong> ' . scyar_delta( $r->d_clicks, false );
	$html .= '<br><span class="scyar-muted">' . esc_html__( 'pos.', 'search-console-yar' ) . ' ' . esc_html( $r->position ? number_format_i18n( $r->position, 1 ) : '–' ) . '</span>';
	if ( $r->open_tasks ) {
		/* translators: %s: number of tasks */
		$html .= '<br><a href="' . esc_url( get_edit_term_link( (int) $term_id ) ) . '#scyar-panel">' . esc_html( sprintf( _n( '%s open task', '%s open tasks', (int) $r->open_tasks, 'search-console-yar' ), number_format_i18n( (int) $r->open_tasks ) ) ) . '</a>';
	}
	return wp_kses_post( $html );
}

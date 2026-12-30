<?php
/**
 * The panel under the post editor (block and classic editors).
 *
 * @package SearchConsoleYar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Post types that get the panel and the list columns.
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

add_action( 'add_meta_boxes', 'scyar_add_meta_box' );

/**
 * Registers the panel.
 */
function scyar_add_meta_box() {
	foreach ( scyar_post_types() as $type ) {
		add_meta_box( 'scyar-panel', __( 'Search Console Yar', 'search-console-yar' ), 'scyar_render_panel', $type, 'normal', 'high' );
	}
}

/**
 * Renders the panel.
 *
 * @param WP_Post $post Post.
 */
function scyar_render_panel( $post ) {
	$meta = scyar_meta();
	if ( empty( $meta['batch'] ) ) {
		echo '<p>' . esc_html__( 'No data yet. Connect the Search Console Yar sheet to this site first.', 'search-console-yar' ) . '</p>';
		if ( current_user_can( 'manage_options' ) ) {
			echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=scyar-settings' ) ) . '">' . esc_html__( 'Connection settings', 'search-console-yar' ) . '</a></p>';
		}
		return;
	}
	$row = scyar_row_for_post( $post->ID );
	if ( ! $row ) {
		echo '<p>' . esc_html__( 'This page has no Search Console data yet. New or unindexed pages show up here after Google starts showing them.', 'search-console-yar' ) . '</p>';
		echo '<p class="scyar-muted">' . esc_html( scyar_sync_text() ) . '</p>';
		return;
	}
	$p     = json_decode( $row->data, true );
	$p     = is_array( $p ) ? $p : array();
	$marks = scyar_done_marks();
	$norm  = scyar_norm_text( $post->post_title . ' ' . $post->post_content . ' ' . $post->post_excerpt );
	$days  = ! empty( $meta['days'] ) ? (int) $meta['days'] : 0;

	echo '<div class="scyar-panel">';

	// KPIs.
	echo '<div class="scyar-kpis">';
	scyar_kpi( __( 'Clicks', 'search-console-yar' ), number_format_i18n( $row->clicks ), scyar_delta( $row->d_clicks, false ) );
	scyar_kpi( __( 'Impressions', 'search-console-yar' ), number_format_i18n( $row->impressions ), '' );
	scyar_kpi( __( 'CTR', 'search-console-yar' ), $row->impressions ? number_format_i18n( 100 * $row->clicks / $row->impressions, 1 ) . '%' : '–', '' );
	scyar_kpi( __( 'Avg. position', 'search-console-yar' ), $row->position ? number_format_i18n( $row->position, 1 ) : '–', scyar_delta( $row->d_pos, true ) );
	echo '</div>';
	echo '<p class="scyar-meta">';
	if ( $row->trend ) {
		echo '<span class="scyar-pill">' . esc_html( $row->trend ) . '</span>';
	}
	if ( $days ) {
		/* translators: %s: number of days */
		echo '<span>' . esc_html( sprintf( __( 'Last %s days. Changes are per month compared with the period before.', 'search-console-yar' ), number_format_i18n( $days ) ) ) . '</span>';
	}
	echo '<span>' . esc_html( scyar_sync_text() ) . '</span></p>';

	// Open tasks.
	if ( ! empty( $p['t'] ) ) {
		echo '<h3>' . esc_html__( 'Open tasks for this page', 'search-console-yar' ) . '</h3>';
		scyar_render_tasks( $p['t'], $row->path, $post->ID, $marks, true );
	}

	// Cannibalization.
	if ( ! empty( $p['c'] ) ) {
		echo '<div class="scyar-box scyar-bad"><h3>' . esc_html__( 'Cannibalization: other pages compete for these queries', 'search-console-yar' ) . '</h3><ul>';
		foreach ( $p['c'] as $c ) {
			$others = isset( $c['o'] ) ? (array) $c['o'] : array();
			echo '<li><strong>' . esc_html( isset( $c['q'] ) ? $c['q'] : '' ) . '</strong> ';
			if ( ! empty( $c['lv'] ) ) {
				echo '<span class="scyar-muted">' . esc_html( $c['lv'] ) . '</span> ';
			}
			echo ( is_rtl() ? '← ' : '→ ' ) . implode( '، ', array_map( 'scyar_path_link', $others ) ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</ul></div>';
	}

	// Queries.
	if ( ! empty( $p['q'] ) ) {
		$missing = array();
		echo '<h3>' . esc_html__( 'Queries that bring visitors', 'search-console-yar' ) . '</h3>';
		echo '<table class="widefat striped scyar-table"><thead><tr><th>' . esc_html__( 'Query', 'search-console-yar' ) . '</th><th>' . esc_html__( 'Clicks', 'search-console-yar' ) . '</th><th>' . esc_html__( 'Impressions', 'search-console-yar' ) . '</th><th>' . esc_html__( 'Position', 'search-console-yar' ) . '</th><th>' . esc_html__( 'In the text', 'search-console-yar' ) . '</th></tr></thead><tbody>';
		foreach ( $p['q'] as $i => $q ) {
			$text = isset( $q[0] ) ? (string) $q[0] : '';
			$in   = scyar_query_in( $text, $norm );
			if ( ! $in && count( $missing ) < 12 ) {
				$missing[] = $text;
			}
			if ( $i >= 15 ) {
				continue;
			}
			$badge = 2 === $in ? '<span class="scyar-ok">✓ ' . esc_html__( 'exact', 'search-console-yar' ) . '</span>' : ( 1 === $in ? '<span class="scyar-mid">◐ ' . esc_html__( 'words only', 'search-console-yar' ) . '</span>' : '<span class="scyar-no">✗ ' . esc_html__( 'missing', 'search-console-yar' ) . '</span>' );
			echo '<tr><td>' . esc_html( $text ) . '</td><td>' . esc_html( number_format_i18n( isset( $q[1] ) ? $q[1] : 0 ) ) . '</td><td>' . esc_html( number_format_i18n( isset( $q[2] ) ? $q[2] : 0 ) ) . '</td><td>' . esc_html( isset( $q[3] ) && '' !== $q[3] ? number_format_i18n( (float) $q[3], 1 ) : '–' ) . '</td><td>' . $badge . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</tbody></table>';
		if ( $missing ) {
			echo '<div class="scyar-box scyar-warn"><h3>' . esc_html__( 'Queries with impressions that are not in the text', 'search-console-yar' ) . '</h3><p>' . esc_html__( 'Google shows this page for these searches, but the words are not in the title or content. Use the relevant ones in a heading, paragraph or FAQ.', 'search-console-yar' ) . '</p><p>';
			foreach ( $missing as $m ) {
				echo '<span class="scyar-chip">' . esc_html( $m ) . '</span> ';
			}
			echo '</p></div>';
		}
	}

	// Quick wins.
	if ( ! empty( $p['qk'] ) ) {
		echo '<h3>' . esc_html__( 'Quick wins: close to page one', 'search-console-yar' ) . '</h3><ul class="scyar-list">';
		foreach ( $p['qk'] as $q ) {
			/* translators: 1: query, 2: position, 3: clicks */
			echo '<li>' . esc_html( sprintf( __( '%1$s, position %2$s, about +%3$s clicks/month if it moves up', 'search-console-yar' ), isset( $q[0] ) ? $q[0] : '', number_format_i18n( isset( $q[1] ) ? (float) $q[1] : 0, 1 ), number_format_i18n( isset( $q[2] ) ? (float) $q[2] : 0 ) ) ) . '</li>';
		}
		echo '</ul>';
	}

	// Outgoing link ideas.
	if ( ! empty( $p['lo'] ) ) {
		echo '<h3>' . esc_html__( 'Internal links to add in this page', 'search-console-yar' ) . '</h3><ul class="scyar-links">';
		foreach ( $p['lo'] as $l ) {
			$html = isset( $l['h'] ) ? (string) $l['h'] : '';
			echo '<li><div><strong>' . esc_html( isset( $l['a'] ) ? $l['a'] : '' ) . '</strong> ' . ( is_rtl() ? '←' : '→' ) . ' ' . scyar_path_link( isset( $l['to'] ) ? $l['to'] : '' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput
			$present = '' !== $html && false !== strpos( rawurldecode( $post->post_content ), rawurldecode( scyar_href_of( $html ) ) );
			if ( $present ) {
				echo '<div class="scyar-ok">✓ ' . esc_html__( 'Already linked in the text', 'search-console-yar' ) . '</div>';
			}
			if ( ! empty( $l['s'] ) ) {
				echo '<div class="scyar-muted">' . esc_html( $l['s'] ) . '</div>';
			}
			if ( '' !== $html && ! $present ) {
				echo '<code class="scyar-copy-src">' . esc_html( $html ) . '</code> <button type="button" class="button button-small scyar-copy">' . esc_html__( 'Copy HTML', 'search-console-yar' ) . '</button>';
			}
			echo '</li>';
		}
		echo '</ul>';
	}

	// Incoming link ideas.
	if ( ! empty( $p['li'] ) ) {
		echo '<h3>' . esc_html__( 'Pages that should link here', 'search-console-yar' ) . '</h3><ul class="scyar-list">';
		foreach ( $p['li'] as $l ) {
			echo '<li>' . scyar_path_link( isset( $l['from'] ) ? $l['from'] : '' ) . ' — ' . esc_html__( 'anchor:', 'search-console-yar' ) . ' <strong>' . esc_html( isset( $l['a'] ) ? $l['a'] : '' ) . '</strong></li>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</ul>';
	}

	echo '</div>';
}

/**
 * One KPI tile.
 *
 * @param string $label Label.
 * @param string $value Value (plain text).
 * @param string $delta Delta HTML from scyar_delta().
 */
function scyar_kpi( $label, $value, $delta ) {
	echo '<div class="scyar-kpi"><b>' . esc_html( $value ) . '</b> ' . wp_kses( $delta, array( 'span' => array( 'class' => array() ) ) ) . '<span>' . esc_html( $label ) . '</span></div>';
}

/**
 * Link to a site path: edit link when it is a post, otherwise the public URL.
 *
 * @param string $path Path from the sheet.
 * @return string HTML.
 */
function scyar_path_link( $path ) {
	$path = (string) $path;
	if ( '' === $path ) {
		return '';
	}
	$url = preg_match( '#^https?://#i', $path ) ? $path : home_url( $path );
	$id  = url_to_postid( $url );
	if ( $id && current_user_can( 'edit_post', $id ) ) {
		return '<a href="' . esc_url( get_edit_post_link( $id ) ) . '">' . esc_html( get_the_title( $id ) ) . '</a>';
	}
	return '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html( rawurldecode( $path ) ) . '</a>';
}

/**
 * Extracts the href path from a ready-made link HTML, for the "already linked" check.
 *
 * @param string $html Link HTML.
 * @return string
 */
function scyar_href_of( $html ) {
	if ( preg_match( '/href=["\']([^"\']+)["\']/i', $html, $m ) ) {
		$path = rtrim( preg_replace( '#^https?://[^/]+#i', '', $m[1] ), '/' );
		return '' === $path ? "\0" : $path;
	}
	return "\0";
}

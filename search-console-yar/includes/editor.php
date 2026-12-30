<?php
/**
 * The panel under the post editor (block and classic editors).
 *
 * @package SearchConsoleYar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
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
		scyar_render_keyword_check( $post );
		echo '<p class="scyar-muted">' . esc_html( scyar_sync_text() ) . '</p>';
		return;
	}
	scyar_render_row_panel(
		$row,
		array(
			'post_id' => $post->ID,
			'text'    => $post->post_title . ' ' . $post->post_content . ' ' . $post->post_excerpt,
			'content' => $post->post_content,
		)
	);
}

/**
 * Cannibalization check for pages without data (drafts and new posts): which pages of the site
 * already get impressions for the focus keyword.
 *
 * @param WP_Post $post Post.
 */
function scyar_render_keyword_check( $post ) {
	$kw = '';
	foreach ( array( '_yoast_wpseo_focuskw', 'rank_math_focus_keyword', '_aioseo_keyphrases' ) as $mk ) {
		$v = get_post_meta( $post->ID, $mk, true );
		if ( is_string( $v ) && '' !== $v ) {
			$kw = '_aioseo_keyphrases' === $mk ? '' : strtok( $v, ',' );
			break;
		}
	}
	if ( '' === $kw ) {
		$kw = $post->post_title;
	}
	echo '<div class="scyar-box scyar-kwcheck" data-post="' . esc_attr( (string) $post->ID ) . '">';
	echo '<h3>' . esc_html__( 'Before you publish: is this keyword already taken?', 'search-console-yar' ) . '</h3>';
	echo '<p class="scyar-muted">' . esc_html__( 'Shows pages of your site that Google already shows for this keyword. Writing a new page for it can split the clicks (cannibalization); updating the existing page is often better.', 'search-console-yar' ) . '</p>';
	echo '<p><input type="text" class="regular-text scyar-kw" value="' . esc_attr( $kw ) . '" placeholder="' . esc_attr__( 'Focus keyword', 'search-console-yar' ) . '"> <button type="button" class="button scyar-kw-go">' . esc_html__( 'Check', 'search-console-yar' ) . '</button></p>';
	echo '<div class="scyar-kw-out"></div></div>';
}

/**
 * The panel for one data row (post or taxonomy term).
 *
 * @param object $row Data row.
 * @param array  $ctx post_id (0 for terms), text (title and content for the "in the text" check), content (HTML).
 */
function scyar_render_row_panel( $row, $ctx ) {
	$meta    = scyar_meta();
	$post_id = isset( $ctx['post_id'] ) ? (int) $ctx['post_id'] : 0;
	$content = isset( $ctx['content'] ) ? (string) $ctx['content'] : '';
	$p       = json_decode( $row->data, true );
	$p       = is_array( $p ) ? $p : array();
	$marks   = scyar_done_marks();
	$norm    = scyar_norm_text( isset( $ctx['text'] ) ? $ctx['text'] : '' );
	$days    = ! empty( $meta['days'] ) ? (int) $meta['days'] : 0;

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
		scyar_render_tasks( $p['t'], $row->path, $post_id, $marks, true );
	}

	// Title and meta description ideas (pages in the top 10 with a low CTR).
	if ( ! empty( $p['ti'] ) && is_array( $p['ti'] ) ) {
		scyar_render_title_ideas( $p['ti'], $post_id );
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
			echo wp_kses_post( ( is_rtl() ? '← ' : '→ ' ) . implode( '، ', array_map( 'scyar_path_link', $others ) ) . '</li>' );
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
			echo wp_kses_post( '<tr><td>' . esc_html( $text ) . '</td><td>' . esc_html( number_format_i18n( isset( $q[1] ) ? $q[1] : 0 ) ) . '</td><td>' . esc_html( number_format_i18n( isset( $q[2] ) ? $q[2] : 0 ) ) . '</td><td>' . esc_html( isset( $q[3] ) && '' !== $q[3] ? number_format_i18n( (float) $q[3], 1 ) : '–' ) . '</td><td>' . $badge . '</td></tr>' );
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
			echo wp_kses_post( '<li><div><strong>' . esc_html( isset( $l['a'] ) ? $l['a'] : '' ) . '</strong> ' . ( is_rtl() ? '←' : '→' ) . ' ' . scyar_path_link( isset( $l['to'] ) ? $l['to'] : '' ) . '</div>' );
			$href    = scyar_href_of( $html );
			$present = '' !== $html && '' !== $href && false !== strpos( rawurldecode( $content ), rawurldecode( $href ) );
			if ( $present ) {
				echo '<div class="scyar-ok">✓ ' . esc_html__( 'Already linked in the text', 'search-console-yar' ) . '</div>';
			}
			if ( ! empty( $l['s'] ) ) {
				echo '<div class="scyar-muted">' . esc_html( $l['s'] ) . '</div>';
			}
			if ( '' !== $html && ! $present ) {
				echo '<code class="scyar-copy-src">' . esc_html( $html ) . '</code> <button type="button" class="button button-small scyar-copy">' . esc_html__( 'Copy HTML', 'search-console-yar' ) . '</button>';
				if ( $post_id && '' !== $href && ! empty( $l['a'] ) ) {
					echo ' <button type="button" class="button button-small button-primary scyar-insert-link" data-href="' . esc_attr( $href ) . '" data-anchor="' . esc_attr( $l['a'] ) . '">' . esc_html__( 'Insert in the text', 'search-console-yar' ) . '</button>';
				}
			}
			echo '</li>';
		}
		echo '</ul>';
	}

	// Incoming link ideas.
	if ( ! empty( $p['li'] ) ) {
		echo '<h3>' . esc_html__( 'Pages that should link here', 'search-console-yar' ) . '</h3><ul class="scyar-list">';
		foreach ( $p['li'] as $l ) {
			echo wp_kses_post( '<li>' . scyar_path_link( isset( $l['from'] ) ? $l['from'] : '' ) . ' — ' . esc_html__( 'anchor:', 'search-console-yar' ) . ' <strong>' . esc_html( isset( $l['a'] ) ? $l['a'] : '' ) . '</strong></li>' );
		}
		echo '</ul>';
	}

	echo '</div>';
}

/**
 * Title and meta description ideas from the sheet's CTR analysis.
 *
 * @param array $ti      Ideas: ideas (titles), meta, ctr, exp (expected CTR), lost (clicks/month).
 * @param int   $post_id Post id (0 for terms).
 */
function scyar_render_title_ideas( $ti, $post_id ) {
	$ideas = isset( $ti['ideas'] ) ? array_filter( array_map( 'strval', (array) $ti['ideas'] ) ) : array();
	$metas = isset( $ti['meta'] ) ? array_filter( array_map( 'strval', (array) $ti['meta'] ) ) : array();
	if ( ! $ideas && ! $metas ) {
		return;
	}
	echo '<div class="scyar-box scyar-warn scyar-titles"><h3>' . esc_html__( 'Low CTR: title and description ideas', 'search-console-yar' ) . '</h3>';
	if ( isset( $ti['ctr'], $ti['exp'] ) ) {
		/* translators: 1: current CTR, 2: expected CTR, 3: clicks per month */
		echo '<p class="scyar-muted">' . esc_html( sprintf( __( 'This page is on page one, but its CTR is %1$s%% while about %2$s%% is expected for its position: about %3$s clicks/month are lost. A clearer title and description usually help.', 'search-console-yar' ), number_format_i18n( (float) $ti['ctr'], 1 ), number_format_i18n( (float) $ti['exp'], 1 ), number_format_i18n( isset( $ti['lost'] ) ? (float) $ti['lost'] : 0 ) ) ) . '</p>';
	}
	if ( ! empty( $ti['cur'] ) ) {
		echo '<p>' . esc_html__( 'Current title:', 'search-console-yar' ) . ' <em>' . esc_html( $ti['cur'] ) . '</em></p>';
	}
	foreach ( $ideas as $t ) {
		echo '<p class="scyar-idea"><span class="scyar-copy-src">' . esc_html( $t ) . '</span> <button type="button" class="button button-small scyar-copy">' . esc_html__( 'Copy', 'search-console-yar' ) . '</button>';
		if ( $post_id ) {
			echo ' <button type="button" class="button button-small scyar-use-title" data-title="' . esc_attr( $t ) . '">' . esc_html__( 'Use as SEO title', 'search-console-yar' ) . '</button>';
		}
		echo '</p>';
	}
	foreach ( $metas as $m ) {
		echo '<p class="scyar-idea"><strong>' . esc_html__( 'Description:', 'search-console-yar' ) . '</strong> <span class="scyar-copy-src">' . esc_html( $m ) . '</span> <button type="button" class="button button-small scyar-copy">' . esc_html__( 'Copy', 'search-console-yar' ) . '</button>';
		if ( $post_id ) {
			echo ' <button type="button" class="button button-small scyar-use-desc" data-desc="' . esc_attr( $m ) . '">' . esc_html__( 'Use as meta description', 'search-console-yar' ) . '</button>';
		}
		echo '</p>';
	}
	echo '<p class="scyar-muted">' . esc_html__( 'Ideas are built from the queries; edit them before you use them. "Use" fills the field of Yoast SEO or Rank Math when one of them is active, otherwise it copies the text. Save the post afterwards.', 'search-console-yar' ) . '</p></div>';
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

add_action( 'wp_ajax_scyar_kw', 'scyar_ajax_keyword' );

/**
 * AJAX: pages that already rank for a keyword.
 */
function scyar_ajax_keyword() {
	check_ajax_referer( 'scyar_done', 'nonce' );
	if ( ! current_user_can( 'edit_posts' ) ) {
		wp_send_json_error( null, 403 );
	}
	$kw      = isset( $_POST['kw'] ) ? sanitize_text_field( wp_unslash( $_POST['kw'] ) ) : '';
	$post_id = isset( $_POST['post'] ) ? absint( $_POST['post'] ) : 0;
	$out     = array();
	foreach ( scyar_keyword_owners( $kw, $post_id ) as $o ) {
		$title = $o['post_id'] ? get_the_title( $o['post_id'] ) : '';
		$out[] = array(
			'title' => $title ? $title : rawurldecode( $o['path'] ),
			'path'  => rawurldecode( $o['path'] ),
			'url'   => $o['post_id'] && current_user_can( 'edit_post', $o['post_id'] ) ? get_edit_post_link( $o['post_id'], 'raw' ) : home_url( $o['path'] ),
			'query' => $o['query'],
			'im'    => number_format_i18n( $o['impressions'] ),
			'cl'    => number_format_i18n( $o['clicks'] ),
			'pos'   => $o['position'] ? number_format_i18n( $o['position'], 1 ) : '–',
		);
	}
	wp_send_json_success( $out );
}

add_action( 'enqueue_block_editor_assets', 'scyar_sidebar_assets' );

/**
 * Block editor: a summary panel in the post sidebar.
 */
function scyar_sidebar_assets() {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	$post   = get_post();
	if ( ! $post || ! $screen || ! in_array( $screen->post_type, scyar_post_types(), true ) ) {
		return;
	}
	wp_enqueue_script( 'scyar-sidebar', SCYAR_URL . 'assets/sidebar.js', array( 'wp-plugins', 'wp-element', 'wp-data', 'wp-edit-post' ), SCYAR_VERSION, true );
	wp_localize_script( 'scyar-sidebar', 'scyarSide', scyar_sidebar_data( $post ) );
}

/**
 * Data and texts for the sidebar panel.
 *
 * @param WP_Post $post Post.
 * @return array
 */
function scyar_sidebar_data( $post ) {
	$t    = array(
		'title'    => __( 'Search Console Yar', 'search-console-yar' ),
		'clicks'   => __( 'Clicks', 'search-console-yar' ),
		'pos'      => __( 'Avg. position', 'search-console-yar' ),
		'ctr'      => __( 'CTR', 'search-console-yar' ),
		'tasks'    => __( 'Open tasks for this page', 'search-console-yar' ),
		'missing'  => __( 'Queries not in the text', 'search-console-yar' ),
		'cannibal' => __( 'Competing pages', 'search-console-yar' ),
		'links'    => __( 'Internal links to add', 'search-console-yar' ),
		'titles'   => __( 'Low CTR: title ideas below', 'search-console-yar' ),
		'more'     => __( 'Show the full panel', 'search-console-yar' ),
		'nodata'   => __( 'This page has no Search Console data yet.', 'search-console-yar' ),
		'kwcheck'  => __( 'Check the focus keyword in the full panel before you publish.', 'search-console-yar' ),
		'none'     => __( 'No data yet. Connect the Search Console Yar sheet to this site first.', 'search-console-yar' ),
	);
	$meta = scyar_meta();
	if ( empty( $meta['batch'] ) ) {
		return array(
			'state' => 'none',
			't'     => $t,
		);
	}
	$row = scyar_row_for_post( $post->ID );
	if ( ! $row ) {
		return array(
			'state' => 'nodata',
			't'     => $t,
		);
	}
	$p     = json_decode( $row->data, true );
	$p     = is_array( $p ) ? $p : array();
	$marks = scyar_done_marks();
	$tasks = array();
	foreach ( isset( $p['t'] ) ? (array) $p['t'] : array() as $task ) {
		if ( scyar_is_closed( isset( $task['s'] ) ? $task['s'] : '' ) || ( isset( $task['k'] ) && isset( $marks[ $task['k'] ] ) ) ) {
			continue;
		}
		$tasks[] = trim( ( isset( $task['lv'] ) ? mb_substr( $task['lv'], 0, 2 ) . ' ' : '' ) . ( isset( $task['ty'] ) ? $task['ty'] : '' ) . ( ! empty( $task['q'] ) ? ': ' . $task['q'] : '' ) );
	}
	$norm    = scyar_norm_text( $post->post_title . ' ' . $post->post_content . ' ' . $post->post_excerpt );
	$missing = 0;
	foreach ( isset( $p['q'] ) ? (array) $p['q'] : array() as $q ) {
		if ( isset( $q[0] ) && ! scyar_query_in( (string) $q[0], $norm ) ) {
			++$missing;
		}
	}
	return array(
		'state'    => 'ok',
		't'        => $t,
		'clicks'   => number_format_i18n( $row->clicks ),
		'dClicks'  => (float) $row->d_clicks,
		'pos'      => $row->position ? number_format_i18n( $row->position, 1 ) : '–',
		'dPos'     => (float) $row->d_pos,
		'ctr'      => $row->impressions ? number_format_i18n( 100 * $row->clicks / $row->impressions, 1 ) . '%' : '–',
		'trend'    => (string) $row->trend,
		'drop'     => (bool) $row->is_drop,
		'tasks'    => array_slice( $tasks, 0, 5 ),
		'nTasks'   => count( $tasks ),
		'missing'  => $missing,
		'cannibal' => isset( $p['c'] ) ? count( (array) $p['c'] ) : 0,
		'links'    => isset( $p['lo'] ) ? count( (array) $p['lo'] ) : 0,
		'titles'   => ! empty( $p['ti'] ),
	);
}

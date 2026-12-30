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
		add_meta_box( 'scyar-panel', __( 'Search Console Yar', 'gscyar' ), 'scyar_render_panel', $type, 'normal', 'high' );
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
		echo '<p>' . esc_html__( 'No data yet. Connect the Search Console Yar sheet to this site first.', 'gscyar' ) . '</p>';
		if ( current_user_can( 'manage_options' ) ) {
			echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=scyar-settings' ) ) . '">' . esc_html__( 'Connection settings', 'gscyar' ) . '</a></p>';
		}
		return;
	}
	$row = scyar_row_for_post( $post->ID );
	if ( ! $row ) {
		echo '<p>' . esc_html__( 'This page has no Search Console data yet. New or unindexed pages show up here after Google starts showing them.', 'gscyar' ) . '</p>';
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
			'heads'   => scyar_heads_text( $post->post_title, $post->post_content ),
			'title'   => $post->post_title,
			'edited'  => scyar_last_edit_day( $post ),
		)
	);
}

/**
 * True when one of the texts has all the words of the query.
 *
 * @param string   $query Query.
 * @param string[] $norms Normalized texts.
 * @return bool
 */
function scyar_in_any( $query, $norms ) {
	foreach ( $norms as $n ) {
		if ( scyar_query_in( $query, $n ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Title and H2 headings of a post, for the "not in the headings" check.
 *
 * @param string $title   Post title.
 * @param string $content Post content.
 * @return string[]
 */
function scyar_heads_text( $title, $content ) {
	$out = array( (string) $title );
	if ( preg_match_all( '#<h2[^>]*>(.*?)</h2>#is', (string) $content, $m ) ) {
		foreach ( $m[1] as $h ) {
			$out[] = wp_strip_all_tags( $h );
		}
	}
	return $out;
}

/**
 * Day of the last content edit: recorded by the plugin, else the post's modified date.
 *
 * @param WP_Post $post Post.
 * @return array array( Y-m-d, true when recorded by the plugin ) or empty.
 */
function scyar_last_edit_day( $post ) {
	$day = get_post_meta( $post->ID, '_scyar_edited', true );
	if ( is_string( $day ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $day ) ) {
		return array( $day, true );
	}
	if ( 'publish' === $post->post_status && $post->post_modified && substr( $post->post_modified, 0, 10 ) !== substr( $post->post_date, 0, 10 ) ) {
		return array( substr( $post->post_modified, 0, 10 ), false );
	}
	return array();
}

/**
 * Weekly clicks of the page and the effect of its last edit.
 *
 * @param array $p      Page data.
 * @param array $meta   Sync meta.
 * @param array $edited Result of scyar_last_edit_day().
 */
function scyar_render_edit_effect( $p, $meta, $edited ) {
	$weeks = scyar_page_weeks( $p );
	$last  = isset( $meta['wl'] ) ? (string) $meta['wl'] : '';
	if ( count( $weeks ) < 2 || ! $last ) {
		return;
	}
	$fx  = $edited ? scyar_edit_effect( $weeks, $last, $edited[0] ) : null;
	$max = max( 1, max( $weeks ) );
	echo '<div class="scyar-box scyar-effect"><h3>' . esc_html__( 'Clicks per week and the effect of the last edit', 'gscyar' ) . '</h3>';
	echo '<div class="scyar-weeks" aria-hidden="true">';
	foreach ( $weeks as $i => $v ) {
		$cls = '';
		if ( $fx && empty( $fx['wait'] ) ) {
			$cls = $i === $fx['index'] ? ' is-edit' : ( $i > $fx['index'] ? ' is-after' : '' );
		}
		/* translators: 1: weeks ago, 2: clicks */
		$tip = sprintf( __( '%1$s weeks ago: %2$s clicks', 'gscyar' ), number_format_i18n( count( $weeks ) - 1 - $i ), number_format_i18n( $v ) );
		echo '<span class="scyar-week' . esc_attr( $cls ) . '" style="height:' . esc_attr( (string) max( 2, round( 56 * $v / $max ) ) ) . 'px" title="' . esc_attr( $tip ) . '"></span>';
	}
	echo '</div>';
	if ( ! $edited ) {
		echo '<p class="scyar-muted">' . esc_html__( 'No edit of this page since it was published. After you update it, this box shows the clicks before and after the edit.', 'gscyar' ) . '</p></div>';
		return;
	}
	$when = mysql2date( get_option( 'date_format' ), $edited[0] );
	if ( ! $fx ) {
		/* translators: %s: date */
		echo '<p class="scyar-muted">' . esc_html( sprintf( __( 'Last edit: %s. It is older than the weekly data, so its effect cannot be measured here.', 'gscyar' ), $when ) ) . '</p></div>';
		return;
	}
	if ( ! empty( $fx['wait'] ) ) {
		/* translators: 1: date of the edit, 2: date of the last data day */
		echo '<p>' . esc_html( sprintf( __( 'Last edit: %1$s. Search Console data goes up to %2$s, so a full week after the edit is not in yet. Check back after the next syncs.', 'gscyar' ), $when, mysql2date( get_option( 'date_format' ), $last ) ) ) . '</p></div>';
		return;
	}
	$pct = (float) $fx['pct'];
	/* translators: 1: date of the edit, 2: number of weeks, 3: clicks per week before, 4: clicks per week after */
	$txt = sprintf( __( 'Last edit: %1$s. In the %2$s weeks after it the page got %4$s clicks a week, against %3$s a week in the same number of weeks before.', 'gscyar' ), $when, number_format_i18n( $fx['weeks'] ), number_format_i18n( $fx['before'], 1 ), number_format_i18n( $fx['after'], 1 ) );
	echo '<p>' . esc_html( $txt ) . ' ' . wp_kses_post( scyar_delta( $pct, false ) ) . ( abs( $pct ) >= 1 ? '<span class="' . ( $pct > 0 ? 'scyar-up' : 'scyar-down' ) . '">%</span>' : '' ) . '</p>';
	if ( $fx['weeks'] < 3 ) {
		echo '<p class="scyar-muted">' . esc_html__( 'Still early: Google often needs three to four weeks to settle after an edit.', 'gscyar' ) . '</p>';
	}
	if ( ! $edited[1] ) {
		echo '<p class="scyar-muted">' . esc_html__( 'The date is the post\'s last modified date. From now on the plugin records the day of each content edit.', 'gscyar' ) . '</p>';
	}
	echo '</div>';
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
	echo '<h3>' . esc_html__( 'Before you publish: is this keyword already taken?', 'gscyar' ) . '</h3>';
	echo '<p class="scyar-muted">' . esc_html__( 'Shows pages of your site that Google already shows for this keyword. Writing a new page for it can split the clicks (cannibalization); updating the existing page is often better.', 'gscyar' ) . '</p>';
	echo '<p><input type="text" class="regular-text scyar-kw" value="' . esc_attr( $kw ) . '" placeholder="' . esc_attr__( 'Focus keyword', 'gscyar' ) . '"> <button type="button" class="button scyar-kw-go">' . esc_html__( 'Check', 'gscyar' ) . '</button></p>';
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
	$heads   = isset( $ctx['heads'] ) ? array_map( 'scyar_norm_text', (array) $ctx['heads'] ) : array();
	$days    = ! empty( $meta['days'] ) ? (int) $meta['days'] : 0;

	echo '<div class="scyar-panel">';

	// KPIs.
	echo '<div class="scyar-kpis">';
	scyar_kpi( __( 'Clicks', 'gscyar' ), number_format_i18n( $row->clicks ), scyar_delta( $row->d_clicks, false ) );
	scyar_kpi( __( 'Impressions', 'gscyar' ), number_format_i18n( $row->impressions ), '' );
	scyar_kpi( __( 'CTR', 'gscyar' ), $row->impressions ? number_format_i18n( 100 * $row->clicks / $row->impressions, 1 ) . '%' : '–', '' );
	scyar_kpi( __( 'Avg. position', 'gscyar' ), $row->position ? number_format_i18n( $row->position, 1 ) : '–', scyar_delta( $row->d_pos, true ) );
	echo '</div>';
	echo '<p class="scyar-meta">';
	if ( $row->trend ) {
		echo '<span class="scyar-pill">' . esc_html( $row->trend ) . '</span>';
	}
	if ( $days ) {
		/* translators: %s: number of days */
		echo '<span>' . esc_html( sprintf( __( 'Last %s days. Changes are per month compared with the period before.', 'gscyar' ), number_format_i18n( $days ) ) ) . '</span>';
	}
	echo '<span>' . esc_html( scyar_sync_text() ) . '</span>';
	$page_url = $row->url ? $row->url : home_url( $row->path );
	echo ' <a class="scyar-gsc-link" href="' . esc_url( 'https://search.google.com/search-console/performance/search-analytics?page=' . rawurlencode( '!' . $page_url ) ) . '" target="_blank" rel="noopener noreferrer"><span class="dashicons dashicons-external" aria-hidden="true"></span> ' . esc_html__( 'Open this page in Search Console', 'gscyar' ) . '</a></p>';

	// Weekly clicks and the effect of the last edit.
	if ( ! empty( $ctx['post_id'] ) ) {
		scyar_render_edit_effect( $p, $meta, isset( $ctx['edited'] ) ? (array) $ctx['edited'] : array() );
	}

	// Content checks, query coverage, FAQ ideas.
	scyar_render_content_box( $p, $ctx, $norm, $heads );

	// Open tasks.
	if ( ! empty( $p['t'] ) ) {
		echo '<h3>' . esc_html__( 'Open tasks for this page', 'gscyar' ) . '</h3>';
		scyar_render_tasks( $p['t'], $row->path, $post_id, $marks, true );
	}

	// Title and meta description ideas (pages in the top 10 with a low CTR).
	if ( ! empty( $p['ti'] ) && is_array( $p['ti'] ) ) {
		scyar_render_title_ideas( $p['ti'], $post_id );
	}

	// Cannibalization.
	if ( ! empty( $p['c'] ) ) {
		echo '<div class="scyar-box scyar-bad"><h3>' . esc_html__( 'Cannibalization: other pages compete for these queries', 'gscyar' ) . '</h3><ul>';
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
		echo '<h3>' . esc_html__( 'Queries that bring visitors', 'gscyar' ) . '</h3>';
		echo '<table class="widefat striped scyar-table"><thead><tr><th>' . esc_html__( 'Query', 'gscyar' ) . '</th><th>' . esc_html__( 'Clicks', 'gscyar' ) . '</th><th>' . esc_html__( 'Impressions', 'gscyar' ) . '</th><th>' . esc_html__( 'Position', 'gscyar' ) . '</th><th>' . esc_html__( 'In the text', 'gscyar' ) . '</th></tr></thead><tbody>';
		foreach ( $p['q'] as $i => $q ) {
			$text = isset( $q[0] ) ? (string) $q[0] : '';
			$in   = scyar_query_in( $text, $norm );
			if ( ! $in && count( $missing ) < 12 ) {
				$missing[] = $text;
			}
			if ( $i >= 15 ) {
				continue;
			}
			$badge = 2 === $in ? '<span class="scyar-ok">✓ ' . esc_html__( 'exact', 'gscyar' ) . '</span>' : ( 1 === $in ? '<span class="scyar-mid">◐ ' . esc_html__( 'words only', 'gscyar' ) . '</span>' : '<span class="scyar-no">✗ ' . esc_html__( 'missing', 'gscyar' ) . '</span>' );
			if ( $heads && ( $i < 5 || ( isset( $q[1] ) && $q[1] > 0 ) ) && ! scyar_in_any( $text, $heads ) ) {
				$badge .= ' <span class="scyar-tag-heads" title="' . esc_attr__( 'Neither the title nor any H2 heading has the words of this query. Putting it in a heading helps Google match the page to it.', 'gscyar' ) . '">' . esc_html__( 'Not in the headings', 'gscyar' ) . '</span>';
			}
			echo wp_kses_post( '<tr><td>' . esc_html( $text ) . '</td><td>' . esc_html( number_format_i18n( isset( $q[1] ) ? $q[1] : 0 ) ) . '</td><td>' . esc_html( number_format_i18n( isset( $q[2] ) ? $q[2] : 0 ) ) . '</td><td>' . esc_html( isset( $q[3] ) && '' !== $q[3] ? number_format_i18n( (float) $q[3], 1 ) : '–' ) . '</td><td>' . $badge . '</td></tr>' );
		}
		echo '</tbody></table>';
		if ( $missing ) {
			echo '<div class="scyar-box scyar-warn"><h3>' . esc_html__( 'Queries with impressions that are not in the text', 'gscyar' ) . '</h3><p>' . esc_html__( 'Google shows this page for these searches, but the words are not in the title or content. Use the relevant ones in a heading, paragraph or FAQ.', 'gscyar' ) . '</p><p>';
			foreach ( $missing as $m ) {
				echo '<span class="scyar-chip">' . esc_html( $m ) . '</span> ';
			}
			echo '</p></div>';
		}
	}

	// Quick wins.
	if ( ! empty( $p['qk'] ) ) {
		echo '<h3>' . esc_html__( 'Quick wins: close to page one', 'gscyar' ) . '</h3><ul class="scyar-list">';
		foreach ( $p['qk'] as $q ) {
			/* translators: 1: query, 2: position, 3: clicks */
			echo '<li>' . esc_html( sprintf( __( '%1$s, position %2$s, about +%3$s clicks/month if it moves up', 'gscyar' ), isset( $q[0] ) ? $q[0] : '', number_format_i18n( isset( $q[1] ) ? (float) $q[1] : 0, 1 ), number_format_i18n( isset( $q[2] ) ? (float) $q[2] : 0 ) ) ) . '</li>';
		}
		echo '</ul>';
	}

	// Outgoing link ideas.
	if ( ! empty( $p['lo'] ) ) {
		echo '<h3>' . esc_html__( 'Internal links to add in this page', 'gscyar' ) . '</h3><ul class="scyar-links">';
		foreach ( $p['lo'] as $l ) {
			$html = isset( $l['h'] ) ? (string) $l['h'] : '';
			echo wp_kses_post( '<li><div><strong>' . esc_html( isset( $l['a'] ) ? $l['a'] : '' ) . '</strong> ' . ( is_rtl() ? '←' : '→' ) . ' ' . scyar_path_link( isset( $l['to'] ) ? $l['to'] : '' ) . '</div>' );
			$href    = scyar_href_of( $html );
			$present = '' !== $html && '' !== $href && false !== strpos( rawurldecode( $content ), rawurldecode( $href ) );
			if ( $present ) {
				echo '<div class="scyar-ok">✓ ' . esc_html__( 'Already linked in the text', 'gscyar' ) . '</div>';
			}
			if ( ! empty( $l['s'] ) ) {
				echo '<div class="scyar-muted">' . esc_html( $l['s'] ) . '</div>';
			}
			if ( '' !== $html && ! $present ) {
				echo '<code class="scyar-copy-src">' . esc_html( $html ) . '</code> <button type="button" class="button button-small scyar-copy">' . esc_html__( 'Copy HTML', 'gscyar' ) . '</button>';
				if ( $post_id && '' !== $href && ! empty( $l['a'] ) ) {
					echo ' <button type="button" class="button button-small button-primary scyar-insert-link" data-href="' . esc_attr( $href ) . '" data-anchor="' . esc_attr( $l['a'] ) . '">' . esc_html__( 'Insert in the text', 'gscyar' ) . '</button>';
				}
			}
			echo '</li>';
		}
		echo '</ul>';
	}

	// Incoming link ideas.
	if ( ! empty( $p['li'] ) ) {
		echo '<h3>' . esc_html__( 'Pages that should link here', 'gscyar' ) . '</h3><ul class="scyar-list">';
		foreach ( $p['li'] as $l ) {
			echo wp_kses_post( '<li>' . scyar_path_link( isset( $l['from'] ) ? $l['from'] : '' ) . ' — ' . esc_html__( 'anchor:', 'gscyar' ) . ' <strong>' . esc_html( isset( $l['a'] ) ? $l['a'] : '' ) . '</strong></li>' );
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
	echo '<div class="scyar-box scyar-warn scyar-titles"><h3>' . esc_html__( 'Low CTR: title and description ideas', 'gscyar' ) . '</h3>';
	if ( isset( $ti['ctr'], $ti['exp'] ) ) {
		/* translators: 1: current CTR, 2: expected CTR, 3: clicks per month */
		echo '<p class="scyar-muted">' . esc_html( sprintf( __( 'This page is on page one, but its CTR is %1$s%% while about %2$s%% is expected for its position: about %3$s clicks/month are lost. A clearer title and description usually help.', 'gscyar' ), number_format_i18n( (float) $ti['ctr'], 1 ), number_format_i18n( (float) $ti['exp'], 1 ), number_format_i18n( isset( $ti['lost'] ) ? (float) $ti['lost'] : 0 ) ) ) . '</p>';
	}
	if ( ! empty( $ti['cur'] ) ) {
		echo '<p>' . esc_html__( 'Current title:', 'gscyar' ) . ' <em>' . esc_html( $ti['cur'] ) . '</em></p>';
	}
	foreach ( $ideas as $t ) {
		echo '<p class="scyar-idea"><span class="scyar-copy-src">' . esc_html( $t ) . '</span> <button type="button" class="button button-small scyar-copy">' . esc_html__( 'Copy', 'gscyar' ) . '</button>';
		if ( $post_id ) {
			echo ' <button type="button" class="button button-small scyar-use-title" data-title="' . esc_attr( $t ) . '">' . esc_html__( 'Use as SEO title', 'gscyar' ) . '</button>';
		}
		echo '</p>';
	}
	foreach ( $metas as $m ) {
		echo '<p class="scyar-idea"><strong>' . esc_html__( 'Description:', 'gscyar' ) . '</strong> <span class="scyar-copy-src">' . esc_html( $m ) . '</span> <button type="button" class="button button-small scyar-copy">' . esc_html__( 'Copy', 'gscyar' ) . '</button>';
		if ( $post_id ) {
			echo ' <button type="button" class="button button-small scyar-use-desc" data-desc="' . esc_attr( $m ) . '">' . esc_html__( 'Use as meta description', 'gscyar' ) . '</button>';
		}
		echo '</p>';
	}
	echo '<p class="scyar-muted">' . esc_html__( 'Ideas are built from the queries; edit them before you use them. "Use" fills the field of Yoast SEO or Rank Math when one of them is active, otherwise it copies the text. Save the post afterwards.', 'gscyar' ) . '</p></div>';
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
		'title'    => __( 'Search Console Yar', 'gscyar' ),
		'clicks'   => __( 'Clicks', 'gscyar' ),
		'pos'      => __( 'Avg. position', 'gscyar' ),
		'ctr'      => __( 'CTR', 'gscyar' ),
		'tasks'    => __( 'Open tasks for this page', 'gscyar' ),
		'missing'  => __( 'Queries not in the text', 'gscyar' ),
		'cannibal' => __( 'Competing pages', 'gscyar' ),
		'links'    => __( 'Internal links to add', 'gscyar' ),
		'titles'   => __( 'Low CTR: title ideas below', 'gscyar' ),
		'more'     => __( 'Show the full panel', 'gscyar' ),
		'less'     => __( 'Hide the full panel', 'gscyar' ),
		'nodata'   => __( 'This page has no Search Console data yet.', 'gscyar' ),
		'kwcheck'  => __( 'Check the focus keyword in the full panel before you publish.', 'gscyar' ),
		'none'     => __( 'No data yet. Connect the Search Console Yar sheet to this site first.', 'gscyar' ),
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

/**
 * Content check of the page: simple on-page checks, how much of its search demand the text covers,
 * and question queries to answer in an FAQ.
 *
 * @param array    $p     Page data.
 * @param array    $ctx   Context (post_id, title, content).
 * @param string   $norm  Normalized title and text.
 * @param string[] $heads Normalized title and H2 headings.
 */
function scyar_render_content_box( $p, $ctx, $norm, $heads ) {
	$queries = isset( $p['q'] ) && is_array( $p['q'] ) ? $p['q'] : array();
	$post_id = isset( $ctx['post_id'] ) ? (int) $ctx['post_id'] : 0;
	$content = isset( $ctx['content'] ) ? (string) $ctx['content'] : '';

	// Query coverage: share of impressions whose query words are in the title or text.
	$tot = 0;
	$cov = 0;
	foreach ( $queries as $q ) {
		$im   = isset( $q[2] ) ? (float) $q[2] : 0;
		$tot += $im;
		if ( isset( $q[0] ) && scyar_query_in( (string) $q[0], $norm ) ) {
			$cov += $im;
		}
	}
	$checks = $post_id ? scyar_content_checks( $post_id, isset( $ctx['title'] ) ? (string) $ctx['title'] : '', $content ) : array();
	$faq    = scyar_faq_ideas( $queries, $heads );
	if ( ! $tot && ! $checks && ! $faq ) {
		return;
	}
	echo '<div class="scyar-box scyar-content-box"><h3>' . esc_html__( 'Content check', 'gscyar' ) . '</h3>';
	if ( $tot ) {
		$pct = round( 100 * $cov / $tot );
		$cls = $pct >= 70 ? 'is-good' : ( $pct >= 40 ? 'is-mid' : 'is-bad' );
		echo '<div class="scyar-cover ' . esc_attr( $cls ) . '"><div class="scyar-cover-top"><strong>' . esc_html__( 'Query coverage', 'gscyar' ) . '</strong> <b>' . esc_html( number_format_i18n( $pct ) ) . '%</b></div>';
		echo '<span class="scyar-cover-bar"><i style="width:' . esc_attr( (string) $pct ) . '%"></i></span>';
		echo '<p class="scyar-muted">' . esc_html__( 'Share of this page\'s impressions that come from queries whose words are in the title or text. The higher, the better the page answers what people search.', 'gscyar' ) . '</p></div>';
	}
	if ( $checks ) {
		echo '<ul class="scyar-checks">';
		foreach ( $checks as $c ) {
			echo '<li class="' . ( $c[0] ? 'is-ok' : 'is-no' ) . '"><span aria-hidden="true">' . ( $c[0] ? '✓' : '!' ) . '</span> ' . esc_html( $c[1] ) . '</li>';
		}
		echo '</ul>';
	}
	if ( $faq ) {
		echo '<h4>' . esc_html__( 'Questions people search: answer them in an FAQ', 'gscyar' ) . '</h4><p class="scyar-muted">' . esc_html__( 'These question queries bring impressions but are not in a heading. Add each as a heading (H3) with a short answer below it.', 'gscyar' ) . '</p><ul class="scyar-faq">';
		foreach ( $faq as $f ) {
			/* translators: %s: impressions */
			echo '<li><code class="scyar-copy-src">' . esc_html( $f[0] ) . '</code> <button type="button" class="button button-small scyar-copy">' . esc_html__( 'Copy', 'gscyar' ) . '</button> <span class="scyar-muted">' . esc_html( sprintf( __( '%s impressions', 'gscyar' ), number_format_i18n( $f[1] ) ) ) . '</span></li>';
		}
		echo '</ul>';
	}
	echo '</div>';
}

/**
 * Simple on-page checks.
 *
 * @param int    $post_id Post id.
 * @param string $title   Title.
 * @param string $content Content (HTML).
 * @return array List of array( passed, text ).
 */
function scyar_content_checks( $post_id, $title, $content ) {
	$out   = array();
	$len   = mb_strlen( trim( wp_strip_all_tags( $title ) ) );
	$text  = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( strip_shortcodes( $content ) ) ) );
	$words = '' === $text ? 0 : count( preg_split( '/\s+/u', $text ) );
	$h2    = preg_match_all( '#<h2[\s>]#i', $content );
	$host  = wp_parse_url( home_url(), PHP_URL_HOST );
	$links = 0;
	if ( preg_match_all( '#<a\s[^>]*href=["\']([^"\']+)["\']#i', $content, $m ) ) {
		foreach ( $m[1] as $href ) {
			$h = wp_parse_url( $href, PHP_URL_HOST );
			if ( ( ! $h && 0 === strpos( $href, '/' ) ) || ( $h && $h === $host ) ) {
				++$links;
			}
		}
	}
	$imgs   = preg_match_all( '#<img\s[^>]*>#i', $content, $im );
	$no_alt = 0;
	foreach ( $imgs ? $im[0] : array() as $tag ) {
		if ( ! preg_match( '#\salt=["\'][^"\']+["\']#i', $tag ) ) {
			++$no_alt;
		}
	}
	/* translators: %s: number of characters */
	$out[] = array( $len >= 30 && $len <= 65, sprintf( __( 'Title length: %s characters (30 to 65 shows in full in Google).', 'gscyar' ), number_format_i18n( $len ) ) );
	/* translators: %s: number of words */
	$out[] = array( $words >= 600, sprintf( __( 'Length: %s words (600 or more is safer for competitive queries).', 'gscyar' ), number_format_i18n( $words ) ) );
	/* translators: %s: number of H2 headings */
	$out[] = array( $h2 >= 2 || $words < 400, sprintf( __( 'H2 headings: %s (use them to cover the main questions of the topic).', 'gscyar' ), number_format_i18n( $h2 ) ) );
	/* translators: %s: number of links */
	$out[] = array( $links >= 2, sprintf( __( 'Internal links in the text: %s (at least 2 to related pages).', 'gscyar' ), number_format_i18n( $links ) ) );
	if ( $imgs ) {
		/* translators: 1: images without alt text, 2: all images */
		$out[] = array( 0 === $no_alt, sprintf( __( 'Images without alt text: %1$s of %2$s.', 'gscyar' ), number_format_i18n( $no_alt ), number_format_i18n( $imgs ) ) );
	}
	$desc = (string) get_post_meta( $post_id, '_yoast_wpseo_metadesc', true );
	if ( '' === $desc ) {
		$desc = (string) get_post_meta( $post_id, 'rank_math_description', true );
	}
	if ( defined( 'WPSEO_VERSION' ) || class_exists( 'RankMath' ) ) {
		$out[] = array( '' !== trim( $desc ), '' !== trim( $desc ) ? __( 'Meta description is set.', 'gscyar' ) : __( 'No meta description: Google writes its own, often a weaker one.', 'gscyar' ) );
	}
	return $out;
}

/**
 * Question queries of the page that no heading covers yet.
 *
 * @param array    $queries Queries [query, clicks, impressions, position].
 * @param string[] $heads   Normalized title and H2 headings.
 * @return array List of array( question, impressions ), at most 6.
 */
function scyar_faq_ideas( $queries, $heads ) {
	$rx  = '/(^|\s)(چیست|چیه|چگونه|چطور|چطوری|چرا|کدام|کدوم|چه|چی|آیا|چند|چقدر|کجا|کی|what|how|why|when|which|where|who|can|is|does)(\s|$|\?|؟)/iu';
	$out = array();
	foreach ( $queries as $q ) {
		$text = isset( $q[0] ) ? trim( (string) $q[0] ) : '';
		if ( '' === $text || ! preg_match( $rx, $text ) ) {
			continue;
		}
		if ( $heads && scyar_in_any( $text, $heads ) ) {
			continue;
		}
		$out[] = array( $text, isset( $q[2] ) ? (int) $q[2] : 0 );
	}
	usort(
		$out,
		function ( $a, $b ) {
			return $b[1] - $a[1];
		}
	);
	return array_slice( $out, 0, 6 );
}

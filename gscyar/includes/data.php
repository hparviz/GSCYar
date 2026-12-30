<?php
/**
 * Storage: one table row per page, plus options for meta, key and pending "done" marks.
 *
 * @package SearchConsoleYar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Table name.
 *
 * @return string
 */
function scyar_table() {
	global $wpdb;
	return $wpdb->prefix . 'scyar_pages';
}

/**
 * Creates or updates the table.
 */
function scyar_install_table() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$table   = esc_sql( scyar_table() );
	$charset = $wpdb->get_charset_collate();
	$sql     = "CREATE TABLE {$table} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		batch varchar(40) NOT NULL DEFAULT '',
		path_hash char(32) NOT NULL DEFAULT '',
		path text NOT NULL,
		url text NOT NULL,
		post_id bigint(20) unsigned NOT NULL DEFAULT 0,
		term_id bigint(20) unsigned NOT NULL DEFAULT 0,
		clicks int(11) NOT NULL DEFAULT 0,
		impressions int(11) NOT NULL DEFAULT 0,
		position float NOT NULL DEFAULT 0,
		d_clicks float NOT NULL DEFAULT 0,
		d_pos float NOT NULL DEFAULT 0,
		trend varchar(60) NOT NULL DEFAULT '',
		is_drop tinyint(1) NOT NULL DEFAULT 0,
		open_tasks smallint(5) unsigned NOT NULL DEFAULT 0,
		task_gain float NOT NULL DEFAULT 0,
		data longtext NOT NULL,
		PRIMARY KEY  (id),
		KEY batch_post (batch,post_id),
		KEY batch_term (batch,term_id),
		KEY batch_hash (batch,path_hash)
	) {$charset};";
	dbDelta( $sql );
	update_option( 'scyar_db_version', SCYAR_DB_VERSION, false );
}

/**
 * A new random connection key.
 *
 * @return string
 */
function scyar_new_key() {
	return 'scy_' . wp_generate_password( 36, false, false );
}

/**
 * The connection key (created on first use).
 *
 * @return string
 */
function scyar_get_key() {
	$key = get_option( 'scyar_key' );
	if ( ! $key ) {
		$key = scyar_new_key();
		update_option( 'scyar_key', $key, false );
	}
	return (string) $key;
}

/**
 * Normalizes a URL or path the same way the sheet does: decoded path, lowercase, no trailing slash.
 *
 * @param string $url URL or path.
 * @return string
 */
function scyar_norm_path( $url ) {
	$url  = trim( (string) $url );
	$path = preg_replace( '#^https?://[^/]+#i', '', $url );
	$path = preg_replace( '/[?#].*$/', '', $path );
	$path = rawurldecode( $path );
	$path = function_exists( 'mb_strtolower' ) ? mb_strtolower( $path, 'UTF-8' ) : strtolower( $path );
	$path = rtrim( $path, '/' );
	if ( '' === $path || '/' !== $path[0] ) {
		$path = '/' . ltrim( $path, '/' );
	}
	return $path;
}

/**
 * Meta of the last completed sync.
 *
 * @return array
 */
function scyar_meta() {
	$m = get_option( 'scyar_meta' );
	return is_array( $m ) ? $m : array();
}

/**
 * Finds the post a Search Console URL belongs to.
 *
 * @param string $url  Full URL from the sheet.
 * @param string $path Normalized path.
 * @return int
 */
function scyar_resolve_post( $url, $path ) {
	if ( '/' === $path ) {
		$front = (int) get_option( 'page_on_front' );
		return 'page' === get_option( 'show_on_front' ) ? $front : 0;
	}
	$home = untrailingslashit( home_url() );
	$try  = array();
	if ( preg_match( '#^https?://#i', $url ) ) {
		$try[] = $url;
	}
	$try[] = $home . $path . '/';
	$try[] = $home . implode( '/', array_map( 'rawurlencode', explode( '/', $path ) ) ) . '/';
	foreach ( $try as $u ) {
		$id = url_to_postid( $u );
		if ( $id ) {
			return (int) $id;
		}
	}
	return 0;
}

/**
 * Finds the category, tag or other public taxonomy term whose archive is at this path.
 *
 * @param string $path Normalized path.
 * @return int Term id or 0.
 */
function scyar_resolve_term( $path ) {
	$parts = array_values( array_filter( explode( '/', $path ), 'strlen' ) );
	if ( ! $parts ) {
		return 0;
	}
	$slug = end( $parts );
	if ( preg_match( '/^\d+$/', $slug ) && count( $parts ) > 2 && 'page' === $parts[ count( $parts ) - 2 ] ) {
		return 0; // Paged archive.
	}
	$terms = get_terms(
		array(
			'taxonomy'   => get_taxonomies( array( 'public' => true ) ),
			'slug'       => array( $slug, sanitize_title( $slug ) ),
			'hide_empty' => false,
			'number'     => 10,
		)
	);
	if ( is_wp_error( $terms ) ) {
		return 0;
	}
	foreach ( $terms as $t ) {
		$link = get_term_link( $t );
		if ( ! is_wp_error( $link ) && scyar_norm_path( $link ) === $path ) {
			return (int) $t->term_id;
		}
	}
	return 0;
}

/**
 * Row of the live batch for a taxonomy term.
 *
 * @param int $term_id Term id.
 * @return object|null
 */
function scyar_row_for_term( $term_id ) {
	global $wpdb;
	$meta = scyar_meta();
	if ( empty( $meta['batch'] ) || ! $term_id ) {
		return null;
	}
	$table = esc_sql( scyar_table() );
	$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE batch = %s AND term_id = %d ORDER BY impressions DESC LIMIT 1", $meta['batch'], $term_id ) ); // phpcs:ignore WordPress.DB
	if ( ! $row ) {
		$link = get_term_link( (int) $term_id );
		if ( ! is_wp_error( $link ) ) {
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE batch = %s AND path_hash = %s LIMIT 1", $meta['batch'], md5( scyar_norm_path( $link ) ) ) ); // phpcs:ignore WordPress.DB
		}
	}
	return $row ? $row : null;
}

/**
 * Rows of the live batch for many terms, keyed by term id.
 *
 * @param int[] $ids Term ids.
 * @return array
 */
function scyar_rows_for_terms( $ids ) {
	global $wpdb;
	$meta = scyar_meta();
	$ids  = array_filter( array_map( 'intval', (array) $ids ) );
	if ( empty( $meta['batch'] ) || ! $ids ) {
		return array();
	}
	$table = esc_sql( scyar_table() );
	$in    = implode( ',', $ids );
	$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT id, term_id, path, clicks, impressions, position, d_clicks, d_pos, trend, is_drop, open_tasks FROM {$table} WHERE batch = %s AND term_id IN ({$in}) ORDER BY impressions ASC", $meta['batch'] ) ); // phpcs:ignore WordPress.DB
	$out   = array();
	foreach ( (array) $rows as $r ) {
		$out[ (int) $r->term_id ] = $r;
	}
	return $out;
}

/**
 * Pages of the site that already get impressions for a keyword (cannibalization check before
 * publishing). A page matches when one of its queries contains all words of the keyword, or the
 * keyword contains all words of the query.
 *
 * @param string $keyword Keyword or title.
 * @param int    $exclude Post id to leave out.
 * @return array[] Up to 6 items: path, post_id, query, clicks, impressions, position.
 */
function scyar_keyword_owners( $keyword, $exclude = 0 ) {
	global $wpdb;
	$meta = scyar_meta();
	$kw   = trim( scyar_norm_text( $keyword ) );
	if ( empty( $meta['batch'] ) || mb_strlen( $kw ) < 3 ) {
		return array();
	}
	$kw_words = array_values( array_filter( explode( ' ', $kw ), 'strlen' ) );
	$table    = esc_sql( scyar_table() );
	$rows     = $wpdb->get_results( $wpdb->prepare( "SELECT path, post_id, data FROM {$table} WHERE batch = %s AND impressions > 0", $meta['batch'] ) ); // phpcs:ignore WordPress.DB
	$out      = array();
	foreach ( (array) $rows as $r ) {
		if ( $exclude && (int) $r->post_id === (int) $exclude ) {
			continue;
		}
		$d = json_decode( $r->data, true );
		if ( empty( $d['q'] ) || ! is_array( $d['q'] ) ) {
			continue;
		}
		$best = null;
		foreach ( $d['q'] as $q ) {
			$qt = isset( $q[0] ) ? trim( scyar_norm_text( (string) $q[0] ) ) : '';
			if ( '' === $qt ) {
				continue;
			}
			$q_words = array_values( array_filter( explode( ' ', $qt ), 'strlen' ) );
			$hit     = ! array_diff( $kw_words, $q_words ) || ( count( $q_words ) >= 2 && ! array_diff( $q_words, $kw_words ) );
			if ( $hit && ( ! $best || (float) $q[2] > (float) $best[2] ) ) {
				$best = $q;
			}
		}
		if ( $best ) {
			$out[] = array(
				'path'        => $r->path,
				'post_id'     => (int) $r->post_id,
				'query'       => (string) $best[0],
				'clicks'      => (int) $best[1],
				'impressions' => (int) $best[2],
				'position'    => isset( $best[3] ) ? (float) $best[3] : 0,
			);
		}
	}
	usort(
		$out,
		static function ( $a, $b ) {
			return $b['impressions'] - $a['impressions'];
		}
	);
	return array_slice( $out, 0, 6 );
}

/**
 * Whether a task status means the task is closed (done or rejected).
 *
 * @param string $status Status text from the sheet.
 * @return bool
 */
function scyar_is_closed( $status ) {
	$s = (string) $status;
	return 0 === strpos( $s, '✅' ) || 0 === strpos( $s, '🚫' );
}

/**
 * Sanitizes data decoded from the sheet's JSON (push body or uploaded file), recursively.
 * Keys keep only [a-z0-9_]; numbers and booleans keep their type; text goes through
 * sanitize_text_field, except "h" (a ready HTML link) which allows only <a href title rel target>.
 *
 * @param mixed  $value Decoded value.
 * @param string $key   Key of the value in its parent.
 * @param int    $depth Nesting depth.
 * @return mixed
 */
function scyar_clean( $value, $key = '', $depth = 0 ) {
	if ( is_array( $value ) ) {
		if ( $depth > 6 ) {
			return array();
		}
		$out = array();
		foreach ( $value as $k => $v ) {
			$k         = is_int( $k ) ? $k : preg_replace( '/[^a-z0-9_]/', '', strtolower( (string) $k ) );
			$out[ $k ] = scyar_clean( $v, is_int( $k ) ? $key : $k, $depth + 1 );
		}
		return $out;
	}
	if ( is_int( $value ) || is_float( $value ) || is_bool( $value ) || null === $value ) {
		return $value;
	}
	if ( ! is_string( $value ) ) {
		return '';
	}
	if ( 'h' === $key ) {
		return wp_kses(
			$value,
			array(
				'a' => array(
					'href'   => true,
					'title'  => true,
					'rel'    => true,
					'target' => true,
				),
			)
		);
	}
	if ( 'u' === $key || 'sheet' === $key ) {
		return esc_url_raw( $value );
	}
	if ( in_array( $key, array( 'k', 'p', 'to', 'from' ), true ) ) {
		return scyar_clean_ref( $value );
	}
	return sanitize_text_field( $value );
}

/**
 * Sanitizes a task key or page path. Like sanitize_text_field (valid UTF-8, no tags, no line
 * breaks), but keeps percent signs, which sanitize_text_field would strip from paths and keys.
 *
 * @param string $value Raw value.
 * @return string
 */
function scyar_clean_ref( $value ) {
	$value = wp_check_invalid_utf8( (string) $value );
	$value = wp_strip_all_tags( $value, true );
	$value = preg_replace( '/[\x00-\x1F\x7F]+/', '', $value );
	return trim( mb_substr( $value, 0, 2000 ) );
}

/**
 * Writes one part of a sync. Rows become visible only after the last part.
 *
 * @param string $batch Batch id.
 * @param array  $pages Pages from the sheet.
 * @return int Rows written.
 */
function scyar_import_pages( $batch, $pages ) {
	global $wpdb;
	$table = esc_sql( scyar_table() );
	$n     = 0;
	foreach ( (array) $pages as $p ) {
		if ( ! is_array( $p ) ) {
			continue;
		}
		$p = scyar_clean( $p );
		if ( empty( $p['p'] ) ) {
			continue;
		}
		$path  = scyar_norm_path( $p['p'] );
		$url   = isset( $p['u'] ) ? esc_url_raw( (string) $p['u'] ) : '';
		$tasks = isset( $p['t'] ) && is_array( $p['t'] ) ? $p['t'] : array();
		$open  = 0;
		$gain  = 0;
		foreach ( $tasks as $t ) {
			if ( ! scyar_is_closed( isset( $t['s'] ) ? $t['s'] : '' ) ) {
				++$open;
				$gain += isset( $t['g'] ) ? max( 0, (float) $t['g'] ) : 0;
			}
		}
		$post_id = scyar_resolve_post( $url, $path );
		$trend   = isset( $p['tr']['l'] ) ? sanitize_text_field( $p['tr']['l'] ) : '';
		$drop    = ( 0 === strpos( $trend, '📉' ) || 0 === strpos( $trend, '💀' ) ) ? 1 : 0;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$table,
			array(
				'batch'       => $batch,
				'path_hash'   => md5( $path ),
				'path'        => $path,
				'url'         => $url,
				'post_id'     => $post_id,
				'term_id'     => $post_id ? 0 : scyar_resolve_term( $path ),
				'clicks'      => isset( $p['cl'] ) ? (int) round( (float) $p['cl'] ) : 0,
				'impressions' => isset( $p['im'] ) ? (int) round( (float) $p['im'] ) : 0,
				'position'    => isset( $p['pos'] ) ? (float) $p['pos'] : 0,
				'd_clicks'    => isset( $p['tr']['dc'] ) ? (float) $p['tr']['dc'] : 0,
				'd_pos'       => isset( $p['tr']['dp'] ) ? (float) $p['tr']['dp'] : 0,
				'trend'       => mb_substr( $trend, 0, 60 ),
				'is_drop'     => $drop,
				'open_tasks'  => min( 65000, $open ),
				'task_gain'   => $gain,
				'data'        => wp_json_encode( $p ),
			),
			array( '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%d', '%f', '%f', '%f', '%s', '%d', '%d', '%f', '%s' )
		);
		++$n;
	}
	return $n;
}

/**
 * Makes a finished batch the live one and removes older rows.
 *
 * @param string $batch Batch id.
 * @param array  $site  Site summary from the sheet.
 * @param string $via   "push" or "file".
 */
function scyar_finish_batch( $batch, $site, $via ) {
	global $wpdb;
	$table = esc_sql( scyar_table() );
	$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE batch = %s", $batch ) ); // phpcs:ignore WordPress.DB
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE batch <> %s", $batch ) ); // phpcs:ignore WordPress.DB
	$site = is_array( $site ) ? scyar_clean( $site ) : array();
	update_option(
		'scyar_meta',
		array(
			'batch'   => $batch,
			'synced'  => time(),
			'via'     => $via,
			'pages'   => $count,
			'days'    => isset( $site['days'] ) ? (int) $site['days'] : 0,
			'last'    => isset( $site['last'] ) ? sanitize_text_field( $site['last'] ) : '',
			'domain'  => isset( $site['domain'] ) ? sanitize_text_field( $site['domain'] ) : '',
			'tool'    => isset( $site['tool'] ) ? sanitize_text_field( $site['tool'] ) : '',
			'linkurl' => isset( $site['sheet'] ) ? esc_url_raw( $site['sheet'] ) : '',
			'daily'   => scyar_clean_daily( isset( $site['dl'] ) ? $site['dl'] : array() ),
			'wl'      => isset( $site['wl'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $site['wl'] ) ? (string) $site['wl'] : '',
		),
		false
	);
	scyar_clean_done_marks();
}

/**
 * Row of the live batch for a post (by post id, then by permalink path).
 *
 * @param int $post_id Post id.
 * @return object|null
 */
function scyar_row_for_post( $post_id ) {
	global $wpdb;
	$meta = scyar_meta();
	if ( empty( $meta['batch'] ) ) {
		return null;
	}
	$table = esc_sql( scyar_table() );
	$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE batch = %s AND post_id = %d ORDER BY impressions DESC LIMIT 1", $meta['batch'], $post_id ) ); // phpcs:ignore WordPress.DB
	if ( ! $row ) {
		$link = get_permalink( $post_id );
		if ( $link && 'publish' === get_post_status( $post_id ) ) {
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE batch = %s AND path_hash = %s LIMIT 1", $meta['batch'], md5( scyar_norm_path( $link ) ) ) ); // phpcs:ignore WordPress.DB
		}
	}
	return $row ? $row : null;
}

/**
 * Finds a task of the live data by page and key.
 *
 * @param string $path    Normalized page path.
 * @param int    $post_id Post id (used when the path does not match).
 * @param string $given   Task key as posted (sanitized).
 * @return array|null Array with k (stored key) and path, or null.
 */
function scyar_find_task( $path, $post_id, $given ) {
	global $wpdb;
	$meta = scyar_meta();
	if ( empty( $meta['batch'] ) ) {
		return null;
	}
	$table = esc_sql( scyar_table() );
	$row   = $wpdb->get_row( $wpdb->prepare( "SELECT path, data FROM {$table} WHERE batch = %s AND path_hash = %s LIMIT 1", $meta['batch'], md5( $path ) ) ); // phpcs:ignore WordPress.DB
	if ( ! $row && $post_id ) {
		$row = scyar_row_for_post( $post_id );
	}
	$data = $row ? json_decode( $row->data, true ) : null;
	if ( ! is_array( $data ) || empty( $data['t'] ) || ! is_array( $data['t'] ) ) {
		return null;
	}
	foreach ( $data['t'] as $t ) {
		if ( isset( $t['k'] ) && '' !== $t['k'] && sanitize_text_field( $t['k'] ) === $given ) {
			return array(
				'k'    => (string) $t['k'],
				'path' => $row->path,
			);
		}
	}
	return null;
}

/**
 * Rows of the live batch for many posts, keyed by post id.
 *
 * @param int[] $ids Post ids.
 * @return array
 */
function scyar_rows_for_posts( $ids ) {
	global $wpdb;
	$meta = scyar_meta();
	$ids  = array_filter( array_map( 'intval', (array) $ids ) );
	if ( empty( $meta['batch'] ) || ! $ids ) {
		return array();
	}
	$table = esc_sql( scyar_table() );
	$in    = implode( ',', $ids );
	$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT id, post_id, path, clicks, impressions, position, d_clicks, d_pos, trend, is_drop, open_tasks FROM {$table} WHERE batch = %s AND post_id IN ({$in}) ORDER BY impressions ASC", $meta['batch'] ) ); // phpcs:ignore WordPress.DB
	$out   = array();
	foreach ( (array) $rows as $r ) {
		$out[ (int) $r->post_id ] = $r;
	}
	return $out;
}

/**
 * Pending "done" marks made in WordPress and not yet picked up by the sheet.
 *
 * @return array key => [d, u, p, ts]
 */
function scyar_done_marks() {
	$d = get_option( 'scyar_done' );
	return is_array( $d ) ? $d : array();
}

/**
 * Counts pending marks per page path.
 *
 * @return array path => count
 */
function scyar_done_by_path() {
	$out = array();
	foreach ( scyar_done_marks() as $m ) {
		$p = isset( $m['p'] ) ? $m['p'] : '';
		if ( ! isset( $out[ $p ] ) ) {
			$out[ $p ] = 0;
		}
		++$out[ $p ];
	}
	return $out;
}

/**
 * Adds or removes a "done" mark.
 *
 * @param string $key  Task key from the sheet.
 * @param string $path Page path.
 * @param bool   $undo Remove instead of add.
 */
function scyar_set_done( $key, $path, $undo ) {
	$marks = scyar_done_marks();
	if ( $undo ) {
		unset( $marks[ $key ] );
	} else {
		$marks[ $key ] = array(
			'd'  => current_time( 'Y-m-d' ),
			'u'  => get_current_user_id(),
			'p'  => $path,
			'ts' => time(),
		);
	}
	update_option( 'scyar_done', $marks, false );
	scyar_log_activity( 'done', $key, $path, $undo );
}

/**
 * Keeps a short history of work done in WordPress (tasks marked done, content edits) for the
 * Dashboard's "Work done" card. The pending marks and edits are cleared once the sheet has them,
 * so they cannot be used for this. At most 600 entries from the last 90 days.
 *
 * @param string $type "done" or "edit".
 * @param string $key  Task key or edit key.
 * @param string $path Page path.
 * @param bool   $undo Remove the entry instead.
 */
function scyar_log_activity( $type, $key, $path, $undo = false ) {
	$log = get_option( 'scyar_activity' );
	$log = is_array( $log ) ? $log : array();
	$id  = $type . '|' . $key;
	if ( $undo ) {
		unset( $log[ $id ] );
	} else {
		$log[ $id ] = array(
			't'  => $type,
			'u'  => get_current_user_id(),
			'p'  => (string) $path,
			'ts' => time(),
		);
	}
	$cut = time() - 90 * DAY_IN_SECONDS;
	$log = array_filter(
		$log,
		function ( $e ) use ( $cut ) {
			return isset( $e['ts'] ) && $e['ts'] >= $cut;
		}
	);
	if ( count( $log ) > 600 ) {
		$log = array_slice( $log, -600, null, true );
	}
	update_option( 'scyar_activity', $log, false );
}

/**
 * Work done per user in the last N days.
 *
 * @param int $days Days.
 * @return array user id => array( done, edits ).
 */
function scyar_activity_by_user( $days = 30 ) {
	$log = get_option( 'scyar_activity' );
	$out = array();
	$cut = time() - $days * DAY_IN_SECONDS;
	foreach ( is_array( $log ) ? $log : array() as $e ) {
		if ( empty( $e['ts'] ) || $e['ts'] < $cut || empty( $e['u'] ) ) {
			continue;
		}
		$u = (int) $e['u'];
		if ( ! isset( $out[ $u ] ) ) {
			$out[ $u ] = array( 0, 0 );
		}
		++$out[ $u ][ 'edit' === $e['t'] ? 1 : 0 ];
	}
	uasort(
		$out,
		function ( $a, $b ) {
			return ( $b[0] + $b[1] ) - ( $a[0] + $a[1] );
		}
	);
	return $out;
}

/**
 * Drops marks the sheet already shows as closed, and very old ones.
 */
function scyar_clean_done_marks() {
	global $wpdb;
	$marks = scyar_done_marks();
	if ( ! $marks ) {
		return;
	}
	$meta  = scyar_meta();
	$table = esc_sql( scyar_table() );
	$keep  = array();
	foreach ( $marks as $key => $m ) {
		if ( isset( $m['ts'] ) && $m['ts'] < time() - 120 * DAY_IN_SECONDS ) {
			continue;
		}
		$keep[ $key ] = $m;
	}
	if ( ! empty( $meta['batch'] ) ) {
		$paths = array();
		foreach ( $keep as $m ) {
			$paths[ md5( isset( $m['p'] ) ? $m['p'] : '' ) ] = 1;
		}
		foreach ( array_keys( $paths ) as $h ) {
			$data = $wpdb->get_var( $wpdb->prepare( "SELECT data FROM {$table} WHERE batch = %s AND path_hash = %s LIMIT 1", $meta['batch'], $h ) ); // phpcs:ignore WordPress.DB
			$p    = $data ? json_decode( $data, true ) : null;
			if ( ! empty( $p['t'] ) ) {
				foreach ( $p['t'] as $t ) {
					if ( isset( $t['k'], $keep[ $t['k'] ] ) && scyar_is_closed( isset( $t['s'] ) ? $t['s'] : '' ) ) {
						unset( $keep[ $t['k'] ] );
					}
				}
			}
		}
	}
	update_option( 'scyar_done', $keep, false );
}

/**
 * Normalizes Persian/Arabic text for "is this query in the content" checks.
 *
 * @param string $s Text.
 * @return string
 */
function scyar_norm_text( $s ) {
	$s = wp_strip_all_tags( preg_replace( '/<[^>]*>/', ' $0 ', (string) $s ) );
	$s = html_entity_decode( $s, ENT_QUOTES, 'UTF-8' );
	$s = str_replace( array( 'ي', 'ى', 'ك', 'ة', 'ۀ', 'أ', 'إ', 'ؤ', "\xE2\x80\x8C", "\xC2\xA0", '‌' ), array( 'ی', 'ی', 'ک', 'ه', 'ه', 'ا', 'ا', 'و', ' ', ' ', ' ' ), $s );
	$s = strtr(
		$s,
		array(
			'۰' => '0',
			'۱' => '1',
			'۲' => '2',
			'۳' => '3',
			'۴' => '4',
			'۵' => '5',
			'۶' => '6',
			'۷' => '7',
			'۸' => '8',
			'۹' => '9',
		)
	);
	$s = preg_replace( '/[\p{P}\p{S}]+/u', ' ', $s );
	$s = function_exists( 'mb_strtolower' ) ? mb_strtolower( $s, 'UTF-8' ) : strtolower( $s );
	return ' ' . trim( preg_replace( '/\s+/u', ' ', $s ) ) . ' ';
}

/**
 * How a query appears in normalized content: 2 = exact phrase, 1 = all words, 0 = missing.
 *
 * @param string $query Query.
 * @param string $norm  Normalized content from scyar_norm_text().
 * @return int
 */
function scyar_query_in( $query, $norm ) {
	$q = trim( scyar_norm_text( $query ) );
	if ( '' === $q ) {
		return 0;
	}
	if ( false !== strpos( $norm, ' ' . $q . ' ' ) ) {
		return 2;
	}
	foreach ( explode( ' ', $q ) as $w ) {
		if ( mb_strlen( $w ) > 1 && false === strpos( $norm, ' ' . $w ) ) {
			return 0;
		}
	}
	return 1;
}

/**
 * Whole-site daily series sent by the sheet: list of [Y-m-d, clicks, impressions, position].
 *
 * @param mixed $raw Raw list.
 * @return array
 */
function scyar_clean_daily( $raw ) {
	$out = array();
	foreach ( is_array( $raw ) ? array_slice( $raw, -400 ) : array() as $d ) {
		if ( ! is_array( $d ) || count( $d ) < 4 || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $d[0] ) ) {
			continue;
		}
		$out[] = array( (string) $d[0], max( 0, (int) $d[1] ), max( 0, (int) $d[2] ), max( 0, round( (float) $d[3], 1 ) ) );
	}
	return $out;
}

/**
 * Weekly clicks of a page as sent by the sheet (16 weeks, oldest first).
 *
 * @param array $p Page data.
 * @return int[]
 */
function scyar_page_weeks( $p ) {
	if ( empty( $p['w'] ) || ! is_array( $p['w'] ) ) {
		return array();
	}
	return array_map( 'absint', array_slice( array_values( $p['w'] ), -16 ) );
}

/**
 * Sum of clicks and impressions of the site over a window of the daily series.
 *
 * @param array $daily  Daily rows [date, clicks, impressions, position].
 * @param int   $days   Window length.
 * @param int   $offset Days to skip from the end.
 * @return array|null array( clicks, impressions ) or null when there are not enough days.
 */
function scyar_daily_window( $daily, $days, $offset = 0 ) {
	$n = count( $daily );
	if ( $n < $days + $offset ) {
		return null;
	}
	$slice = array_slice( $daily, $n - $offset - $days, $days );
	return array( array_sum( wp_list_pluck( $slice, 1 ) ), array_sum( wp_list_pluck( $slice, 2 ) ) );
}

/**
 * Clicks of a page in the weeks after its last content edit against the same number of weeks before.
 *
 * @param int[]  $weeks Weekly clicks, oldest first; the last week ends on $last.
 * @param string $last  Last day of the data (Y-m-d).
 * @param string $edit  Day of the edit (Y-m-d).
 * @return array|null State: wait (edit after the data), or before/after averages, weeks and edit week index.
 */
function scyar_edit_effect( $weeks, $last, $edit ) {
	$n = count( $weeks );
	if ( $n < 2 || ! $last || ! $edit ) {
		return null;
	}
	$last_ts = strtotime( $last . ' 00:00:00 UTC' );
	$edit_ts = strtotime( $edit . ' 00:00:00 UTC' );
	if ( ! $last_ts || ! $edit_ts ) {
		return null;
	}
	if ( $edit_ts >= $last_ts - 6 * DAY_IN_SECONDS ) {
		return array(
			'wait' => true,
			'days' => (int) max( 0, round( ( $edit_ts + 7 * DAY_IN_SECONDS - $last_ts ) / DAY_IN_SECONDS ) ),
		);
	}
	$idx = -1;
	for ( $i = 0; $i < $n; $i++ ) {
		$end   = $last_ts - 7 * ( $n - 1 - $i ) * DAY_IN_SECONDS;
		$start = $end - 6 * DAY_IN_SECONDS;
		if ( $edit_ts >= $start && $edit_ts <= $end ) {
			$idx = $i;
			break;
		}
	}
	if ( $idx < 1 ) {
		return null;
	}
	$after  = array_slice( $weeks, $idx + 1 );
	$k      = min( count( $after ), 8 );
	$after  = array_slice( $after, 0, $k );
	$before = array_slice( $weeks, max( 0, $idx - $k ), min( $k, $idx ) );
	if ( ! $after || ! $before ) {
		return null;
	}
	$a = array_sum( $after ) / count( $after );
	$b = array_sum( $before ) / count( $before );
	return array(
		'wait'   => false,
		'weeks'  => count( $after ),
		'before' => $b,
		'after'  => $a,
		'pct'    => $b > 0 ? 100 * ( $a - $b ) / $b : ( $a > 0 ? 100 : 0 ),
		'index'  => $idx,
	);
}

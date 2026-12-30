<?php
/**
 * Dashboard tab: key figures and charts of the whole site (drawn as inline SVG/CSS, no outside scripts).
 *
 * @package SearchConsoleYar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Figures of the current batch, cached until the next sync.
 *
 * @return array|null
 */
function scyar_overview_stats() {
	global $wpdb;
	$meta = scyar_meta();
	if ( empty( $meta['batch'] ) ) {
		return null;
	}
	$cached = get_transient( 'scyar_overview' );
	if ( is_array( $cached ) && isset( $cached['batch'], $cached['v'] ) && $cached['batch'] === $meta['batch'] && 2 === $cached['v'] ) {
		return $cached;
	}
	$table = esc_sql( scyar_table() );
	$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT path, url, post_id, term_id, clicks, impressions, position, d_clicks, open_tasks, task_gain, is_drop, data FROM {$table} WHERE batch = %s", $meta['batch'] ) ); // phpcs:ignore WordPress.DB

	$s     = array(
		'batch' => $meta['batch'],
		'v'     => 2,
		'moves' => array(),
		'quick' => array(),
		'ctr'   => array(),
		'cl'    => 0,
		'im'    => 0,
		'pw'    => 0,
		'tasks' => 0,
		'gain'  => 0,
		'drops' => 0,
		'pages' => 0,
		'band'  => array_fill( 0, 5, array( 0, 0 ) ),
		'move'  => array( 0, 0, 0 ),
		'types' => array(),
		'level' => array(),
		'kinds' => array(),
		'top'   => array(),
	);
	$posts = array();
	foreach ( (array) $rows as $r ) {
		if ( $r->post_id ) {
			$posts[] = (int) $r->post_id;
		}
	}
	$ptype = array();
	if ( $posts ) {
		$ids = implode( ',', array_map( 'intval', array_unique( $posts ) ) );
		foreach ( (array) $wpdb->get_results( "SELECT ID, post_type FROM {$wpdb->posts} WHERE ID IN ({$ids})" ) as $p ) { // phpcs:ignore WordPress.DB
			$ptype[ (int) $p->ID ] = $p->post_type;
		}
	}
	foreach ( (array) $rows as $r ) {
		$cl          = (int) $r->clicks;
		$im          = (int) $r->impressions;
		$s['cl']    += $cl;
		$s['im']    += $im;
		$s['pw']    += (float) $r->position * $im;
		$s['tasks'] += (int) $r->open_tasks;
		$s['gain']  += (float) $r->task_gain;
		$s['drops'] += (int) $r->is_drop;
		if ( $im ) {
			++$s['pages'];
			$pos = (float) $r->position;
			$b   = $pos <= 3 ? 0 : ( $pos <= 10 ? 1 : ( $pos <= 20 ? 2 : ( $pos <= 50 ? 3 : 4 ) ) );
			++$s['band'][ $b ][0];
			$s['band'][ $b ][1] += $cl;
			$d                   = (float) $r->d_clicks;
			++$s['move'][ $d >= 5 ? 0 : ( $d <= -5 ? 2 : 1 ) ];
		}
		if ( $r->term_id ) {
			$kind = 'term';
		} elseif ( $r->post_id && isset( $ptype[ (int) $r->post_id ] ) ) {
			$kind = $ptype[ (int) $r->post_id ];
		} else {
			$kind = 'other';
		}
		$s['kinds'][ $kind ] = ( isset( $s['kinds'][ $kind ] ) ? $s['kinds'][ $kind ] : 0 ) + $cl;
		$p                   = json_decode( $r->data, true );
		$ref                 = array( $r->path, $r->url, (int) $r->post_id, (int) $r->term_id );
		if ( abs( (float) $r->d_clicks ) >= 1 ) {
			$s['moves'][] = array( (float) $r->d_clicks, $ref, $cl );
		}
		foreach ( isset( $p['qk'] ) && is_array( $p['qk'] ) ? $p['qk'] : array() as $q ) {
			if ( isset( $q[0], $q[2] ) ) {
				$s['quick'][] = array( (float) $q[2], (string) $q[0], (float) ( isset( $q[1] ) ? $q[1] : 0 ), $ref );
			}
		}
		if ( ! empty( $p['ti']['lost'] ) ) {
			$s['ctr'][] = array( (float) $p['ti']['lost'], $ref, isset( $p['ti']['ctr'] ) ? (float) $p['ti']['ctr'] : 0, isset( $p['ti']['exp'] ) ? (float) $p['ti']['exp'] : 0 );
		}
		if ( $r->open_tasks ) {
			foreach ( isset( $p['t'] ) && is_array( $p['t'] ) ? $p['t'] : array() as $t ) {
				$ty                = isset( $t['ty'] ) && '' !== $t['ty'] ? (string) $t['ty'] : '—';
				$s['types'][ $ty ] = ( isset( $s['types'][ $ty ] ) ? $s['types'][ $ty ] : 0 ) + 1;
				$lv                = isset( $t['lv'] ) ? (string) $t['lv'] : '';
				$lv                = false !== strpos( $lv, '🔴' ) ? 'high' : ( false !== strpos( $lv, '🟠' ) ? 'mid' : 'low' );
				$s['level'][ $lv ] = ( isset( $s['level'][ $lv ] ) ? $s['level'][ $lv ] : 0 ) + 1;
			}
		}
		$s['top'][] = array( $cl, $r->path, $r->url, (int) $r->post_id, (int) $r->term_id );
	}
	usort(
		$s['moves'],
		function ( $a, $b ) {
			return $b[0] <=> $a[0];
		}
	);
	$n          = count( $s['moves'] );
	$s['moves'] = array(
		'up'   => array_values( array_filter( array_slice( $s['moves'], 0, 10 ), 'scyar_move_up' ) ),
		'down' => array_values( array_filter( array_reverse( array_slice( $s['moves'], max( 0, $n - 10 ) ) ), 'scyar_move_down' ) ),
	);
	rsort( $s['quick'] );
	$s['quick'] = array_slice( $s['quick'], 0, 15 );
	rsort( $s['ctr'] );
	$s['ctr'] = array_slice( $s['ctr'], 0, 10 );
	rsort( $s['top'] );
	$s['top'] = array_slice( $s['top'], 0, 10 );
	arsort( $s['types'] );
	arsort( $s['kinds'] );
	set_transient( 'scyar_overview', $s, DAY_IN_SECONDS );
	return $s;
}

/**
 * True for a growing page in the movers list.
 *
 * @param array $m Mover.
 * @return bool
 */
function scyar_move_up( $m ) {
	return $m[0] > 0;
}

/**
 * True for a dropping page in the movers list.
 *
 * @param array $m Mover.
 * @return bool
 */
function scyar_move_down( $m ) {
	return $m[0] < 0;
}

/**
 * Link to a page of the stats (edit screen when allowed, else the page itself).
 *
 * @param array $ref array( path, url, post id, term id ).
 * @return string HTML.
 */
function scyar_ref_link( $ref ) {
	return scyar_page_link(
		(object) array(
			'path'    => $ref[0],
			'url'     => $ref[1],
			'post_id' => $ref[2],
			'term_id' => $ref[3],
		)
	);
}

/**
 * Line/area chart of a daily series as inline SVG.
 *
 * @param array  $pts    List of [date, value].
 * @param string $color  Line color.
 * @param bool   $invert True when lower is better (position).
 * @param int    $dec    Decimals in the tooltip.
 * @param int    $w      Drawing width (smaller for half-width charts so the text keeps its size).
 * @return string SVG.
 */
function scyar_svg_line( $pts, $color, $invert = false, $dec = 0, $w = 760 ) {
	$n = count( $pts );
	if ( $n < 2 ) {
		return '';
	}
	$h    = 190;
	$pad  = 26;
	$vals = wp_list_pluck( $pts, 1 );
	$min  = $invert ? min( $vals ) : 0;
	$max  = max( $vals );
	if ( $max <= $min ) {
		$max = $min + 1;
	}
	$x    = function ( $i ) use ( $n, $w, $pad ) {
		return round( $pad + $i * ( $w - 2 * $pad ) / ( $n - 1 ), 1 );
	};
	$y    = function ( $v ) use ( $min, $max, $h, $pad, $invert ) {
		$r = ( $v - $min ) / ( $max - $min );
		return round( $invert ? $pad / 2 + $r * ( $h - $pad * 1.5 ) : $h - $pad - $r * ( $h - $pad * 1.5 ), 1 );
	};
	$line = '';
	$hits = '';
	$bw   = ( $w - 2 * $pad ) / max( 1, $n - 1 );
	foreach ( $pts as $i => $p ) {
		$line .= ( $i ? 'L' : 'M' ) . $x( $i ) . ' ' . $y( $p[1] );
		$hits .= '<rect x="' . ( $x( $i ) - $bw / 2 ) . '" y="0" width="' . $bw . '" height="' . $h . '" fill="transparent"><title>' . esc_html( $p[0] . ': ' . number_format_i18n( $p[1], $dec ) ) . '</title></rect>';
	}
	$area  = $invert ? '' : '<path d="' . $line . 'L' . $x( $n - 1 ) . ' ' . ( $h - $pad ) . 'L' . $x( 0 ) . ' ' . ( $h - $pad ) . 'Z" fill="' . esc_attr( $color ) . '" fill-opacity=".12"/>';
	$grid  = '';
	$ticks = array( $min, ( $min + $max ) / 2, $max );
	foreach ( $ticks as $t ) {
		$grid .= '<line x1="' . $pad . '" x2="' . ( $w - $pad ) . '" y1="' . $y( $t ) . '" y2="' . $y( $t ) . '" stroke="#eef0f3"/><text x="2" y="' . ( $y( $t ) + 4 ) . '" font-size="10" fill="#9ca3af">' . esc_html( number_format_i18n( $t, $dec ) ) . '</text>';
	}
	$lab = '<text x="' . $pad . '" y="' . ( $h - 6 ) . '" font-size="10" fill="#9ca3af">' . esc_html( $pts[0][0] ) . '</text><text x="' . ( $w - $pad ) . '" y="' . ( $h - 6 ) . '" font-size="10" fill="#9ca3af" text-anchor="end">' . esc_html( $pts[ $n - 1 ][0] ) . '</text>';
	return '<svg class="scyar-chart" viewBox="0 0 ' . $w . ' ' . $h . '" preserveAspectRatio="none" role="img" direction="ltr">' . $grid . $area . '<path d="' . $line . '" fill="none" stroke="' . esc_attr( $color ) . '" stroke-width="2" stroke-linejoin="round"/>' . $lab . $hits . '</svg>';
}

/**
 * Horizontal bars.
 *
 * @param array  $items List of [label, value, hint].
 * @param string $color Bar color.
 */
function scyar_bars( $items, $color = '' ) {
	$max = 0;
	foreach ( $items as $it ) {
		$max = max( $max, (float) $it[1] );
	}
	echo '<ul class="scyar-bars">';
	foreach ( $items as $it ) {
		$pct = $max ? max( 2, round( 100 * $it[1] / $max ) ) : 0;
		echo '<li><span class="scyar-bar-label">' . wp_kses_post( $it[0] ) . '</span><span class="scyar-bar"><i style="width:' . esc_attr( $pct ) . '%' . ( $color ? ';background:' . esc_attr( $color ) : '' ) . '"></i></span><b>' . esc_html( number_format_i18n( $it[1] ) ) . '</b>' . ( ! empty( $it[2] ) ? '<small>' . esc_html( $it[2] ) . '</small>' : '' ) . '</li>';
	}
	echo '</ul>';
}

/**
 * Donut made with a CSS conic gradient, with its legend.
 *
 * @param array  $parts List of [label, value, color].
 * @param string $unit  Word under the total, e.g. "tasks".
 */
function scyar_donut( $parts, $unit = '' ) {
	$tot = array_sum( wp_list_pluck( $parts, 1 ) );
	if ( ! $tot ) {
		echo '<p class="scyar-muted">' . esc_html__( 'No data.', 'gscyar' ) . '</p>';
		return;
	}
	$at   = 0;
	$stop = array();
	foreach ( $parts as $p ) {
		$to     = $at + 100 * $p[1] / $tot;
		$stop[] = $p[2] . ' ' . round( $at, 2 ) . '% ' . round( $to, 2 ) . '%';
		$at     = $to;
	}
	echo '<div class="scyar-donut-wrap"><div class="scyar-donut" style="background:conic-gradient(' . esc_attr( implode( ',', $stop ) ) . ')"><span>' . esc_html( number_format_i18n( $tot ) ) . ( $unit ? '<small>' . esc_html( $unit ) . '</small>' : '' ) . '</span></div><ul class="scyar-legend">';
	foreach ( $parts as $p ) {
		echo '<li><i style="background:' . esc_attr( $p[2] ) . '"></i>' . esc_html( $p[0] ) . ' <b>' . esc_html( number_format_i18n( $p[1] ) ) . '</b> <small>' . esc_html( number_format_i18n( 100 * $p[1] / $tot ) ) . '%</small></li>';
	}
	echo '</ul></div>';
}

/**
 * The Dashboard tab.
 */
function scyar_page_overview() {
	if ( ! current_user_can( 'edit_posts' ) ) {
		return;
	}
	$meta  = scyar_meta();
	$s     = scyar_overview_stats();
	$daily = isset( $meta['daily'] ) && is_array( $meta['daily'] ) ? $meta['daily'] : array();
	$secs  = array();
	if ( $s ) {
		$secs = array( 'scyar-kpi' => __( 'Summary', 'gscyar' ) );
		if ( count( $daily ) >= 14 ) {
			$secs['scyar-compare'] = __( 'This week and this month', 'gscyar' );
		}
		if ( $daily ) {
			$secs['scyar-trend'] = __( 'Daily trend', 'gscyar' );
		}
		$secs += array(
			'scyar-moves' => __( 'Growing and dropping', 'gscyar' ),
			'scyar-opps'  => __( 'Opportunities', 'gscyar' ),
			'scyar-dist'  => __( 'Rankings', 'gscyar' ),
			'scyar-work'  => __( 'Open tasks', 'gscyar' ),
			'scyar-team'  => __( 'Work done', 'gscyar' ),
			'scyar-top'   => __( 'Top pages', 'gscyar' ),
		);
	}
	scyar_shell_open( 'scyar', $secs );
	if ( ! $s ) {
		echo '<div class="scyar-card">';
		scyar_card_head( 'dashicons-info-outline', __( 'No data received yet.', 'gscyar' ), __( 'Connect the Search Console Yar sheet to see the charts of your site here.', 'gscyar' ) );
		if ( current_user_can( 'manage_options' ) ) {
			echo '<p><a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=scyar-settings' ) ) . '">' . esc_html__( 'Connect the sheet', 'gscyar' ) . '</a></p>';
		}
		echo '</div>';
		scyar_shell_close();
		return;
	}
	$ser_cl  = array();
	$ser_im  = array();
	$ser_pos = array();
	foreach ( $daily as $d ) {
		$ser_cl[] = array( $d[0], $d[1] );
		$ser_im[] = array( $d[0], $d[2] );
		if ( $d[3] > 0 ) {
			$ser_pos[] = array( $d[0], $d[3] );
		}
	}
	$ctr  = $s['im'] ? 100 * $s['cl'] / $s['im'] : 0;
	$pos  = $s['im'] ? $s['pw'] / $s['im'] : 0;
	$days = ! empty( $meta['days'] ) ? (int) $meta['days'] : 0;
	$kpis = array(
		array( 'dashicons-admin-links', __( 'Clicks', 'gscyar' ), number_format_i18n( $s['cl'] ), '' ),
		array( 'dashicons-visibility', __( 'Impressions', 'gscyar' ), number_format_i18n( $s['im'] ), '' ),
		array( 'dashicons-performance', __( 'Average CTR', 'gscyar' ), number_format_i18n( $ctr, 1 ) . '%', '' ),
		array( 'dashicons-sort', __( 'Average position', 'gscyar' ), number_format_i18n( $pos, 1 ), '' ),
		array( 'dashicons-yes-alt', __( 'Open tasks', 'gscyar' ), number_format_i18n( $s['tasks'] ), admin_url( 'admin.php?page=scyar-tasks' ) ),
		/* translators: %s: number of clicks */
		array( 'dashicons-chart-line', __( 'Possible extra clicks', 'gscyar' ), sprintf( __( '+%s / month', 'gscyar' ), number_format_i18n( $s['gain'] ) ), admin_url( 'admin.php?page=scyar-tasks' ) ),
	);
	?>
	<div class="scyar-card" id="scyar-kpi">
		<?php
		scyar_card_head(
			'dashicons-dashboard',
			__( 'Summary', 'gscyar' ),
			/* translators: 1: number of days, 2: number of pages */
			$days ? sprintf( __( 'Last %1$s days of Search Console, %2$s pages with data.', 'gscyar' ), number_format_i18n( $days ), number_format_i18n( $s['pages'] ) ) : ''
		);
		?>
		<div class="scyar-kpi-grid">
			<?php foreach ( $kpis as $k ) : ?>
				<a class="scyar-kpi-card"<?php echo $k[3] ? ' href="' . esc_url( $k[3] ) . '"' : ''; ?>>
					<span class="dashicons <?php echo esc_attr( $k[0] ); ?>" aria-hidden="true"></span>
					<b><?php echo esc_html( $k[2] ); ?></b>
					<span><?php echo esc_html( $k[1] ); ?></span>
				</a>
			<?php endforeach; ?>
		</div>
	</div>

	<?php scyar_render_compare( $daily ); ?>

	<?php if ( $daily ) : ?>
		<div class="scyar-card" id="scyar-trend">
			<?php scyar_card_head( 'dashicons-chart-area', __( 'Daily trend', 'gscyar' ), __( 'Whole site, from the sheet. Point at the chart to see each day.', 'gscyar' ) ); ?>
			<div class="scyar-chart-tabs">
				<h3><?php esc_html_e( 'Clicks per day', 'gscyar' ); ?></h3>
				<?php echo scyar_svg_line( $ser_cl, '#1a73e8' ); // phpcs:ignore WordPress.Security.EscapeOutput -- built and escaped in scyar_svg_line(). ?>
				<div class="scyar-grid2">
					<div>
						<h3><?php esc_html_e( 'Impressions per day', 'gscyar' ); ?></h3>
						<?php echo scyar_svg_line( $ser_im, '#7c3aed', false, 0, 380 ); // phpcs:ignore WordPress.Security.EscapeOutput -- built and escaped in scyar_svg_line(). ?>
					</div>
					<div>
						<h3><?php esc_html_e( 'Average position (lower is better)', 'gscyar' ); ?></h3>
						<?php echo scyar_svg_line( $ser_pos, '#db2777', true, 1, 380 ); // phpcs:ignore WordPress.Security.EscapeOutput -- built and escaped in scyar_svg_line(). ?>
					</div>
				</div>
			</div>
		</div>
	<?php endif; ?>

	<?php scyar_render_movers_opps( $s ); ?>

	<div class="scyar-grid2" id="scyar-dist">
		<div class="scyar-card">
			<?php scyar_card_head( 'dashicons-sort', __( 'Pages by position', 'gscyar' ), __( 'How many pages are in each range, and their clicks.', 'gscyar' ) ); ?>
			<?php
			$labels = array( __( 'Top 3', 'gscyar' ), __( '4 to 10', 'gscyar' ), __( '11 to 20', 'gscyar' ), __( '21 to 50', 'gscyar' ), __( 'Beyond 50', 'gscyar' ) );
			$items  = array();
			foreach ( $s['band'] as $i => $b ) {
				/* translators: %s: number of clicks */
				$items[] = array( esc_html( $labels[ $i ] ), $b[0], sprintf( __( '%s clicks', 'gscyar' ), number_format_i18n( $b[1] ) ) );
			}
			scyar_bars( $items );
			?>
		</div>
		<div class="scyar-card">
			<?php scyar_card_head( 'dashicons-randomize', __( 'Growing and dropping pages', 'gscyar' ), __( 'Change in monthly clicks compared with the period before.', 'gscyar' ) ); ?>
			<?php
			scyar_donut(
				array(
					array( __( 'Growing', 'gscyar' ), $s['move'][0], '#22c55e' ),
					array( __( 'Steady', 'gscyar' ), $s['move'][1], '#cbd5e1' ),
					array( __( 'Dropping', 'gscyar' ), $s['move'][2], '#ef4444' ),
				),
				__( 'pages', 'gscyar' )
			);
			?>
		</div>
	</div>

	<div class="scyar-grid2" id="scyar-work">
		<div class="scyar-card">
			<?php scyar_card_head( 'dashicons-yes-alt', __( 'Open tasks by type', 'gscyar' ), __( 'What kind of work the sheet suggests: each bar is the number of open tasks of that kind across the site.', 'gscyar' ) ); ?>
			<?php
			$items = array();
			foreach ( array_slice( $s['types'], 0, 8, true ) as $ty => $n ) {
				$items[] = array( esc_html( $ty ), $n );
			}
			if ( $items ) {
				scyar_bars( $items, '#7c3aed' );
			} else {
				echo '<p>' . esc_html__( 'No open tasks.', 'gscyar' ) . '</p>';
			}
			?>
			<p><a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=scyar-tasks' ) ); ?>"><?php esc_html_e( 'All open tasks', 'gscyar' ); ?></a></p>
		</div>
		<div class="scyar-card">
			<?php scyar_card_head( 'dashicons-flag', __( 'Open tasks by priority', 'gscyar' ), __( 'The number in the middle is all open tasks. High means a big effect on clicks or an urgent problem: do these first. Medium comes next, and low can wait.', 'gscyar' ) ); ?>
			<?php
			scyar_donut(
				array(
					array( __( 'High', 'gscyar' ), isset( $s['level']['high'] ) ? $s['level']['high'] : 0, '#ef4444' ),
					array( __( 'Medium', 'gscyar' ), isset( $s['level']['mid'] ) ? $s['level']['mid'] : 0, '#f59e0b' ),
					array( __( 'Low', 'gscyar' ), isset( $s['level']['low'] ) ? $s['level']['low'] : 0, '#eab308' ),
				),
				__( 'open tasks', 'gscyar' )
			);
			?>
			<p><a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=scyar-tasks' ) ); ?>"><?php esc_html_e( 'See them, highest first', 'gscyar' ); ?></a></p>
		</div>
	</div>

	<?php scyar_render_team(); ?>

	<div class="scyar-grid2" id="scyar-top">
		<div class="scyar-card">
			<?php scyar_card_head( 'dashicons-star-filled', __( 'Top 10 pages by clicks', 'gscyar' ), __( 'The pages that bring the most visitors from Google. Keep them up to date.', 'gscyar' ) ); ?>
			<?php
			$items = array();
			foreach ( $s['top'] as $t ) {
				$title = $t[3] ? get_the_title( $t[3] ) : '';
				if ( ! $title && $t[4] ) {
					$term  = get_term( $t[4] );
					$title = $term && ! is_wp_error( $term ) ? $term->name : '';
				}
				if ( ! $title && '/' === $t[1] ) {
					$title = __( 'Home page', 'gscyar' );
				}
				$label   = '<a href="' . esc_url( $t[2] ? $t[2] : home_url( $t[1] ) ) . '" target="_blank" rel="noopener">' . esc_html( $title ? $title : urldecode( $t[1] ) ) . '</a>';
				$items[] = array( $label, $t[0], '' );
			}
			scyar_bars( $items, '#1a73e8' );
			?>
		</div>
		<div class="scyar-card">
			<?php scyar_card_head( 'dashicons-category', __( 'Clicks by content type', 'gscyar' ), __( 'Which kind of content gets the clicks: posts, pages, products, categories and the rest.', 'gscyar' ) ); ?>
			<?php
			$items = array();
			foreach ( array_slice( $s['kinds'], 0, 6, true ) as $kind => $n ) {
				if ( 'term' === $kind ) {
					$label = __( 'Categories and tags', 'gscyar' );
				} elseif ( 'other' === $kind ) {
					$label = __( 'Other pages', 'gscyar' );
				} else {
					$obj   = get_post_type_object( $kind );
					$label = $obj ? $obj->labels->name : $kind;
				}
				$items[] = array( esc_html( $label ), $n );
			}
			scyar_bars( $items, '#0ea5e9' );
			?>
		</div>
	</div>
	<?php
	scyar_shell_close();
}

/**
 * Cards that compare the last 7 and 28 days with the 7 and 28 days before them.
 *
 * @param array $daily Daily rows [date, clicks, impressions, position].
 */
function scyar_render_compare( $daily ) {
	$sets = array();
	foreach ( array( 7, 28 ) as $n ) {
		$cur  = scyar_daily_window( $daily, $n );
		$prev = scyar_daily_window( $daily, $n, $n );
		if ( $cur && $prev ) {
			$sets[ $n ] = array( $cur, $prev );
		}
	}
	if ( ! $sets ) {
		return;
	}
	$last = end( $daily );
	echo '<div class="scyar-card" id="scyar-compare">';
	scyar_card_head(
		'dashicons-controls-repeat',
		__( 'This week and this month', 'gscyar' ),
		/* translators: %s: date */
		sprintf( __( 'The last 7 and 28 days of data against the 7 and 28 days just before them. Search Console data ends on %s, two or three days behind today.', 'gscyar' ), mysql2date( get_option( 'date_format' ), $last[0] ) )
	);
	echo '<div class="scyar-compare">';
	foreach ( $sets as $n => $set ) {
		foreach ( array(
			0 => __( 'Clicks', 'gscyar' ),
			1 => __( 'Impressions', 'gscyar' ),
		) as $i => $label ) {
			$c   = (int) $set[0][ $i ];
			$b   = (int) $set[1][ $i ];
			$pct = $b ? 100 * ( $c - $b ) / $b : 0;
			$cls = abs( $pct ) < 1 ? 'is-flat' : ( $pct > 0 ? 'is-up' : 'is-down' );
			echo '<div class="scyar-cmp ' . esc_attr( $cls ) . '">';
			/* translators: 1: Clicks or Impressions, 2: number of days */
			echo '<span class="scyar-cmp-t">' . esc_html( sprintf( __( '%1$s, last %2$s days', 'gscyar' ), $label, number_format_i18n( $n ) ) ) . '</span>';
			echo '<b>' . esc_html( number_format_i18n( $c ) ) . '</b>';
			echo '<span class="scyar-cmp-p">' . esc_html( ( $pct > 0 ? '▲ +' : ( $pct < 0 ? '▼ −' : '' ) ) . number_format_i18n( abs( $pct ), 1 ) . '%' ) . '</span>';
			/* translators: %s: value of the period before */
			echo '<span class="scyar-muted">' . esc_html( sprintf( __( 'before: %s', 'gscyar' ), number_format_i18n( $b ) ) ) . '</span>';
			echo '</div>';
		}
	}
	echo '</div></div>';
}

/**
 * Small table: page and a value.
 *
 * @param array    $rows  Rows: array( ref, value HTML, note ).
 * @param string   $none  Text when there are no rows.
 * @param string[] $head  Column titles.
 */
function scyar_mini_table( $rows, $none, $head ) {
	if ( ! $rows ) {
		echo '<p class="scyar-muted">' . esc_html( $none ) . '</p>';
		return;
	}
	echo '<table class="widefat striped scyar-mini"><thead><tr>';
	foreach ( $head as $h ) {
		echo '<th>' . esc_html( $h ) . '</th>';
	}
	echo '</tr></thead><tbody>';
	foreach ( $rows as $r ) {
		echo '<tr>';
		foreach ( $r as $cell ) {
			echo '<td>' . wp_kses_post( $cell ) . '</td>';
		}
		echo '</tr>';
	}
	echo '</tbody></table>';
}

/**
 * Growing and dropping pages, quick wins and low CTR pages of the whole site.
 *
 * @param array $s Stats.
 */
function scyar_render_movers_opps( $s ) {
	$up   = array();
	$down = array();
	foreach ( $s['moves']['up'] as $m ) {
		$up[] = array( scyar_ref_link( $m[1] ), scyar_delta( $m[0], false ), esc_html( number_format_i18n( $m[2] ) ) );
	}
	foreach ( $s['moves']['down'] as $m ) {
		$down[] = array( scyar_ref_link( $m[1] ), scyar_delta( $m[0], false ), esc_html( number_format_i18n( $m[2] ) ) );
	}
	$head = array( __( 'Page', 'gscyar' ), __( 'Change per month', 'gscyar' ), __( 'Clicks', 'gscyar' ) );
	echo '<div class="scyar-grid2" id="scyar-moves"><div class="scyar-card">';
	scyar_card_head( 'dashicons-arrow-up-alt', __( 'Most growing pages', 'gscyar' ), __( 'Pages that gained the most clicks per month compared with the period before. See what worked and do the same elsewhere.', 'gscyar' ) );
	scyar_mini_table( $up, __( 'No page is growing right now.', 'gscyar' ), $head );
	echo '</div><div class="scyar-card">';
	scyar_card_head( 'dashicons-arrow-down-alt', __( 'Most dropping pages', 'gscyar' ), __( 'Pages that lost the most clicks. Open each one: its panel shows the open tasks and which queries it lost.', 'gscyar' ) );
	scyar_mini_table( $down, __( 'No page is dropping right now.', 'gscyar' ), $head );
	echo '</div></div>';

	$quick = array();
	foreach ( $s['quick'] as $q ) {
		$quick[] = array( '<strong>' . esc_html( $q[1] ) . '</strong><br>' . scyar_ref_link( $q[3] ), esc_html( number_format_i18n( $q[2], 1 ) ), '<span class="scyar-up">+' . esc_html( number_format_i18n( $q[0] ) ) . '</span>' );
	}
	$ctr = array();
	foreach ( $s['ctr'] as $c ) {
		$ctr[] = array( scyar_ref_link( $c[1] ), esc_html( number_format_i18n( $c[2], 1 ) . '% / ' . number_format_i18n( $c[3], 1 ) . '%' ), '<span class="scyar-down">' . esc_html( number_format_i18n( $c[0] ) ) . '</span>' );
	}
	echo '<div class="scyar-grid2" id="scyar-opps"><div class="scyar-card">';
	scyar_card_head( 'dashicons-performance', __( 'Quick wins across the site', 'gscyar' ), __( 'Queries just below or at the bottom of page one. A small push (better heading, more detail, an internal link) can bring these extra clicks per month.', 'gscyar' ) );
	scyar_mini_table( $quick, __( 'No quick wins in the data.', 'gscyar' ), array( __( 'Query and page', 'gscyar' ), __( 'Position', 'gscyar' ), __( 'Extra clicks', 'gscyar' ) ) );
	echo '</div><div class="scyar-card">';
	scyar_card_head( 'dashicons-visibility', __( 'Low CTR on page one', 'gscyar' ), __( 'Pages seen often but clicked less than expected for their position. A better title and meta description win these clicks back; the panel of each page has ready ideas.', 'gscyar' ) );
	scyar_mini_table( $ctr, __( 'No page has a low CTR.', 'gscyar' ), array( __( 'Page', 'gscyar' ), __( 'CTR / expected', 'gscyar' ), __( 'Clicks lost per month', 'gscyar' ) ) );
	echo '</div></div>';
}

/**
 * Work done per author in WordPress, and old pages that are dropping.
 */
function scyar_render_team() {
	global $wpdb;
	$meta = scyar_meta();
	$rows = array();
	foreach ( scyar_activity_by_user( 30 ) as $uid => $n ) {
		$u      = get_userdata( $uid );
		$rows[] = array( esc_html( $u ? $u->display_name : '#' . $uid ), esc_html( number_format_i18n( $n[0] ) ), esc_html( number_format_i18n( $n[1] ) ) );
	}
	$table = esc_sql( scyar_table() );
	$ids   = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$table} WHERE batch = %s AND post_id > 0 AND is_drop = 1", $meta['batch'] ) ); // phpcs:ignore WordPress.DB
	$stale = array();
	if ( $ids ) {
		$stale = get_posts(
			array(
				'post_type'      => scyar_post_types(),
				'post__in'       => array_map( 'intval', $ids ),
				'posts_per_page' => 100,
				'fields'         => 'ids',
				'orderby'        => 'modified',
				'order'          => 'ASC',
				'date_query'     => array(
					array(
						'column' => 'post_modified',
						'before' => gmdate( 'Y-m-d H:i:s', scyar_stale_before() ),
					),
				),
			)
		);
	}
	echo '<div class="scyar-grid2" id="scyar-team"><div class="scyar-card">';
	scyar_card_head( 'dashicons-groups', __( 'Work done in the last 30 days', 'gscyar' ), __( 'Tasks marked done and content edits of pages with search data, per person. Counted from version 1.8 on.', 'gscyar' ) );
	scyar_mini_table( $rows, __( 'Nothing recorded yet. Marking tasks done and editing pages with data shows up here.', 'gscyar' ), array( __( 'Person', 'gscyar' ), __( 'Tasks done', 'gscyar' ), __( 'Content edits', 'gscyar' ) ) );
	echo '</div><div class="scyar-card">';
	scyar_card_head( 'dashicons-backup', __( 'Old and dropping', 'gscyar' ), __( 'Pages that lose clicks and were not updated for six months. A content refresh is the usual fix.', 'gscyar' ) );
	echo '<div class="scyar-big-num"><b>' . esc_html( number_format_i18n( count( $stale ) ) ) . '</b><span>' . esc_html__( 'pages', 'gscyar' ) . '</span></div>';
	if ( $stale ) {
		echo '<ul class="scyar-dash-list">';
		foreach ( array_slice( $stale, 0, 5 ) as $pid ) {
			/* translators: %s: time since the last update, like "8 months" */
			echo '<li><a href="' . esc_url( (string) get_edit_post_link( $pid ) ) . '">' . esc_html( get_the_title( $pid ) ) . '</a> <span class="scyar-muted">' . esc_html( sprintf( __( 'updated %s ago', 'gscyar' ), human_time_diff( (int) get_post_modified_time( 'U', true, $pid ) ) ) ) . '</span></li>';
		}
		echo '</ul><p><a class="button" href="' . esc_url( admin_url( 'edit.php?scyar_f=stale' ) ) . '">' . esc_html__( 'See them all', 'gscyar' ) . '</a></p>';
	}
	echo '</div></div>';
}

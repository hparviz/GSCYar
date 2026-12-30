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
	if ( is_array( $cached ) && isset( $cached['batch'] ) && $cached['batch'] === $meta['batch'] ) {
		return $cached;
	}
	$table = esc_sql( scyar_table() );
	$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT path, url, post_id, term_id, clicks, impressions, position, d_clicks, open_tasks, task_gain, is_drop, data FROM {$table} WHERE batch = %s", $meta['batch'] ) ); // phpcs:ignore WordPress.DB

	$s     = array(
		'batch' => $meta['batch'],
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
		if ( $r->open_tasks ) {
			$p = json_decode( $r->data, true );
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
	rsort( $s['top'] );
	$s['top'] = array_slice( $s['top'], 0, 10 );
	arsort( $s['types'] );
	arsort( $s['kinds'] );
	set_transient( 'scyar_overview', $s, DAY_IN_SECONDS );
	return $s;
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
		echo '<p class="scyar-muted">' . esc_html__( 'No data.', 'search-console-yar' ) . '</p>';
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
		$secs = array( 'scyar-kpi' => __( 'Summary', 'search-console-yar' ) );
		if ( $daily ) {
			$secs['scyar-trend'] = __( 'Daily trend', 'search-console-yar' );
		}
		$secs += array(
			'scyar-dist' => __( 'Rankings', 'search-console-yar' ),
			'scyar-work' => __( 'Open tasks', 'search-console-yar' ),
			'scyar-top'  => __( 'Top pages', 'search-console-yar' ),
		);
	}
	scyar_shell_open( 'scyar', $secs );
	if ( ! $s ) {
		echo '<div class="scyar-card">';
		scyar_card_head( 'dashicons-info-outline', __( 'No data received yet.', 'search-console-yar' ), __( 'Connect the Search Console Yar sheet to see the charts of your site here.', 'search-console-yar' ) );
		if ( current_user_can( 'manage_options' ) ) {
			echo '<p><a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=scyar-settings' ) ) . '">' . esc_html__( 'Connect the sheet', 'search-console-yar' ) . '</a></p>';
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
		array( 'dashicons-admin-links', __( 'Clicks', 'search-console-yar' ), number_format_i18n( $s['cl'] ), '' ),
		array( 'dashicons-visibility', __( 'Impressions', 'search-console-yar' ), number_format_i18n( $s['im'] ), '' ),
		array( 'dashicons-performance', __( 'Average CTR', 'search-console-yar' ), number_format_i18n( $ctr, 1 ) . '%', '' ),
		array( 'dashicons-sort', __( 'Average position', 'search-console-yar' ), number_format_i18n( $pos, 1 ), '' ),
		array( 'dashicons-yes-alt', __( 'Open tasks', 'search-console-yar' ), number_format_i18n( $s['tasks'] ), admin_url( 'admin.php?page=scyar-tasks' ) ),
		/* translators: %s: number of clicks */
		array( 'dashicons-chart-line', __( 'Possible extra clicks', 'search-console-yar' ), sprintf( __( '+%s / month', 'search-console-yar' ), number_format_i18n( $s['gain'] ) ), admin_url( 'admin.php?page=scyar-tasks' ) ),
	);
	?>
	<div class="scyar-card" id="scyar-kpi">
		<?php
		scyar_card_head(
			'dashicons-dashboard',
			__( 'Summary', 'search-console-yar' ),
			/* translators: 1: number of days, 2: number of pages */
			$days ? sprintf( __( 'Last %1$s days of Search Console, %2$s pages with data.', 'search-console-yar' ), number_format_i18n( $days ), number_format_i18n( $s['pages'] ) ) : ''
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

	<?php if ( $daily ) : ?>
		<div class="scyar-card" id="scyar-trend">
			<?php scyar_card_head( 'dashicons-chart-area', __( 'Daily trend', 'search-console-yar' ), __( 'Whole site, from the sheet. Point at the chart to see each day.', 'search-console-yar' ) ); ?>
			<div class="scyar-chart-tabs">
				<h3><?php esc_html_e( 'Clicks per day', 'search-console-yar' ); ?></h3>
				<?php echo scyar_svg_line( $ser_cl, '#1a73e8' ); // phpcs:ignore WordPress.Security.EscapeOutput -- built and escaped in scyar_svg_line(). ?>
				<div class="scyar-grid2">
					<div>
						<h3><?php esc_html_e( 'Impressions per day', 'search-console-yar' ); ?></h3>
						<?php echo scyar_svg_line( $ser_im, '#7c3aed', false, 0, 380 ); // phpcs:ignore WordPress.Security.EscapeOutput -- built and escaped in scyar_svg_line(). ?>
					</div>
					<div>
						<h3><?php esc_html_e( 'Average position (lower is better)', 'search-console-yar' ); ?></h3>
						<?php echo scyar_svg_line( $ser_pos, '#db2777', true, 1, 380 ); // phpcs:ignore WordPress.Security.EscapeOutput -- built and escaped in scyar_svg_line(). ?>
					</div>
				</div>
			</div>
		</div>
	<?php endif; ?>

	<div class="scyar-grid2" id="scyar-dist">
		<div class="scyar-card">
			<?php scyar_card_head( 'dashicons-sort', __( 'Pages by position', 'search-console-yar' ), __( 'How many pages are in each range, and their clicks.', 'search-console-yar' ) ); ?>
			<?php
			$labels = array( __( 'Top 3', 'search-console-yar' ), __( '4 to 10', 'search-console-yar' ), __( '11 to 20', 'search-console-yar' ), __( '21 to 50', 'search-console-yar' ), __( 'Beyond 50', 'search-console-yar' ) );
			$items  = array();
			foreach ( $s['band'] as $i => $b ) {
				/* translators: %s: number of clicks */
				$items[] = array( esc_html( $labels[ $i ] ), $b[0], sprintf( __( '%s clicks', 'search-console-yar' ), number_format_i18n( $b[1] ) ) );
			}
			scyar_bars( $items );
			?>
		</div>
		<div class="scyar-card">
			<?php scyar_card_head( 'dashicons-randomize', __( 'Growing and dropping pages', 'search-console-yar' ), __( 'Change in monthly clicks compared with the period before.', 'search-console-yar' ) ); ?>
			<?php
			scyar_donut(
				array(
					array( __( 'Growing', 'search-console-yar' ), $s['move'][0], '#22c55e' ),
					array( __( 'Steady', 'search-console-yar' ), $s['move'][1], '#cbd5e1' ),
					array( __( 'Dropping', 'search-console-yar' ), $s['move'][2], '#ef4444' ),
				),
				__( 'pages', 'search-console-yar' )
			);
			?>
		</div>
	</div>

	<div class="scyar-grid2" id="scyar-work">
		<div class="scyar-card">
			<?php scyar_card_head( 'dashicons-yes-alt', __( 'Open tasks by type', 'search-console-yar' ), __( 'What kind of work the sheet suggests: each bar is the number of open tasks of that kind across the site.', 'search-console-yar' ) ); ?>
			<?php
			$items = array();
			foreach ( array_slice( $s['types'], 0, 8, true ) as $ty => $n ) {
				$items[] = array( esc_html( $ty ), $n );
			}
			if ( $items ) {
				scyar_bars( $items, '#7c3aed' );
			} else {
				echo '<p>' . esc_html__( 'No open tasks.', 'search-console-yar' ) . '</p>';
			}
			?>
			<p><a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=scyar-tasks' ) ); ?>"><?php esc_html_e( 'All open tasks', 'search-console-yar' ); ?></a></p>
		</div>
		<div class="scyar-card">
			<?php scyar_card_head( 'dashicons-flag', __( 'Open tasks by priority', 'search-console-yar' ), __( 'The number in the middle is all open tasks. High means a big effect on clicks or an urgent problem: do these first. Medium comes next, and low can wait.', 'search-console-yar' ) ); ?>
			<?php
			scyar_donut(
				array(
					array( __( 'High', 'search-console-yar' ), isset( $s['level']['high'] ) ? $s['level']['high'] : 0, '#ef4444' ),
					array( __( 'Medium', 'search-console-yar' ), isset( $s['level']['mid'] ) ? $s['level']['mid'] : 0, '#f59e0b' ),
					array( __( 'Low', 'search-console-yar' ), isset( $s['level']['low'] ) ? $s['level']['low'] : 0, '#eab308' ),
				),
				__( 'open tasks', 'search-console-yar' )
			);
			?>
			<p><a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=scyar-tasks' ) ); ?>"><?php esc_html_e( 'See them, highest first', 'search-console-yar' ); ?></a></p>
		</div>
	</div>

	<div class="scyar-grid2" id="scyar-top">
		<div class="scyar-card">
			<?php scyar_card_head( 'dashicons-star-filled', __( 'Top 10 pages by clicks', 'search-console-yar' ), __( 'The pages that bring the most visitors from Google. Keep them up to date.', 'search-console-yar' ) ); ?>
			<?php
			$items = array();
			foreach ( $s['top'] as $t ) {
				$title = $t[3] ? get_the_title( $t[3] ) : '';
				if ( ! $title && $t[4] ) {
					$term  = get_term( $t[4] );
					$title = $term && ! is_wp_error( $term ) ? $term->name : '';
				}
				if ( ! $title && '/' === $t[1] ) {
					$title = __( 'Home page', 'search-console-yar' );
				}
				$label   = '<a href="' . esc_url( $t[2] ? $t[2] : home_url( $t[1] ) ) . '" target="_blank" rel="noopener">' . esc_html( $title ? $title : urldecode( $t[1] ) ) . '</a>';
				$items[] = array( $label, $t[0], '' );
			}
			scyar_bars( $items, '#1a73e8' );
			?>
		</div>
		<div class="scyar-card">
			<?php scyar_card_head( 'dashicons-category', __( 'Clicks by content type', 'search-console-yar' ), __( 'Which kind of content gets the clicks: posts, pages, products, categories and the rest.', 'search-console-yar' ) ); ?>
			<?php
			$items = array();
			foreach ( array_slice( $s['kinds'], 0, 6, true ) as $kind => $n ) {
				if ( 'term' === $kind ) {
					$label = __( 'Categories and tags', 'search-console-yar' );
				} elseif ( 'other' === $kind ) {
					$label = __( 'Other pages', 'search-console-yar' );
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

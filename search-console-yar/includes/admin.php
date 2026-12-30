<?php
/**
 * Admin pages: open tasks overview, connection settings, manual import, AJAX "done".
 *
 * @package SearchConsoleYar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_menu', 'scyar_admin_menu' );

/**
 * Menu entries.
 */
function scyar_admin_menu() {
	add_menu_page(
		__( 'Search Console Yar', 'search-console-yar' ),
		__( 'Search Console Yar', 'search-console-yar' ),
		'edit_posts',
		'scyar',
		'scyar_page_overview',
		'dashicons-chart-line',
		58
	);
	add_submenu_page( 'scyar', __( 'Search Console Yar dashboard', 'search-console-yar' ), __( 'Dashboard', 'search-console-yar' ), 'edit_posts', 'scyar', 'scyar_page_overview' );
	add_submenu_page( 'scyar', __( 'Open SEO tasks', 'search-console-yar' ), __( 'Open tasks', 'search-console-yar' ), 'edit_posts', 'scyar-tasks', 'scyar_page_tasks' );
	add_submenu_page( 'scyar', __( 'Connection and settings', 'search-console-yar' ), __( 'Connection', 'search-console-yar' ), 'manage_options', 'scyar-settings', 'scyar_page_settings' );
	add_submenu_page( 'scyar', __( 'About Search Console Yar', 'search-console-yar' ), __( 'About', 'search-console-yar' ), 'edit_posts', 'scyar-about', 'scyar_page_about' );
}

add_action( 'admin_enqueue_scripts', 'scyar_admin_assets' );

/**
 * CSS and JS on our pages, the editor and post lists.
 *
 * @param string $hook Current admin page.
 */
function scyar_admin_assets( $hook ) {
	$ours = in_array( $hook, array( 'post.php', 'post-new.php', 'edit.php', 'index.php', 'edit-tags.php', 'term.php' ), true ) || false !== strpos( $hook, 'scyar' );
	if ( ! $ours ) {
		return;
	}
	wp_enqueue_style( 'scyar-admin', SCYAR_URL . 'assets/admin.css', array(), SCYAR_VERSION );
	wp_enqueue_script( 'scyar-admin', SCYAR_URL . 'assets/admin.js', array(), SCYAR_VERSION, true );
	wp_localize_script(
		'scyar-admin',
		'scyarL10n',
		array(
			'ajax'      => admin_url( 'admin-ajax.php' ),
			'nonce'     => wp_create_nonce( 'scyar_done' ),
			'done'      => __( 'Done', 'search-console-yar' ),
			'undo'      => __( 'Undo', 'search-console-yar' ),
			'marked'    => __( 'Marked done. It will be recorded in the sheet on the next sync.', 'search-console-yar' ),
			'copied'    => __( 'Copied', 'search-console-yar' ),
			'error'     => __( 'Could not save. Please reload the page and try again.', 'search-console-yar' ),
			'confirm'   => __( 'Create a new key? The sheet will stop connecting until you enter the new key there.', 'search-console-yar' ),
			'noKw'      => __( 'No page of the site gets impressions for this keyword yet. Good to go.', 'search-console-yar' ),
			'kwHead'    => __( 'These pages already get impressions for it:', 'search-console-yar' ),
			/* translators: 1: page, 2: query, 3: impressions, 4: clicks, 5: position */
			'kwRow'     => __( '%1$s for "%2$s": %3$s impressions, %4$s clicks, position %5$s', 'search-console-yar' ),
			'inserted'  => __( 'Link added. Save the post to keep it.', 'search-console-yar' ),
			'notFound'  => __( 'The anchor text was not found in the text (outside existing links). Copy the HTML and add it by hand.', 'search-console-yar' ),
			'applied'   => __( 'Filled in. Save the post to keep it.', 'search-console-yar' ),
			'copiedSeo' => __( 'No supported SEO plugin field was found, so the text was copied. Paste it in your SEO plugin.', 'search-console-yar' ),
		)
	);
}

add_action( 'wp_ajax_scyar_done', 'scyar_ajax_done' );

/**
 * Marks a task done (or undoes it) from the editor or the tasks page.
 */
function scyar_ajax_done() {
	check_ajax_referer( 'scyar_done', 'nonce' );
	$given   = isset( $_POST['key'] ) ? sanitize_text_field( wp_unslash( $_POST['key'] ) ) : '';
	$path    = isset( $_POST['path'] ) ? scyar_norm_path( sanitize_text_field( wp_unslash( $_POST['path'] ) ) ) : '';
	$post_id = isset( $_POST['post'] ) ? absint( $_POST['post'] ) : 0;
	$undo    = ! empty( $_POST['undo'] );
	$ok      = $post_id ? current_user_can( 'edit_post', $post_id ) : current_user_can( 'edit_others_posts' );
	if ( ! $ok || '' === $given ) {
		wp_send_json_error( null, 403 );
	}
	// Only keys of tasks the sheet sent for this page are accepted; the stored key is used as is.
	$task = scyar_find_task( $path, $post_id, $given );
	if ( ! $task ) {
		wp_send_json_error( null, 404 );
	}
	$key  = $task['k'];
	$path = $task['path'];
	scyar_set_done( $key, $path, $undo );
	wp_send_json_success();
}

/**
 * Human "time ago" for the last sync.
 *
 * @return string
 */
function scyar_sync_text() {
	$meta = scyar_meta();
	if ( empty( $meta['synced'] ) ) {
		return __( 'No data received yet.', 'search-console-yar' );
	}
	/* translators: 1: time ago, 2: number of pages */
	$s = sprintf( __( 'Last update %1$s ago, %2$s pages.', 'search-console-yar' ), human_time_diff( (int) $meta['synced'] ), number_format_i18n( (int) $meta['pages'] ) );
	if ( ! empty( $meta['days'] ) ) {
		/* translators: %s: number of days */
		$s .= ' ' . sprintf( __( 'Figures cover the last %s days of Search Console.', 'search-console-yar' ), number_format_i18n( (int) $meta['days'] ) );
	}
	return $s;
}

/**
 * Connection and settings page.
 */
function scyar_page_settings() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$notice = '';
	if ( isset( $_POST['scyar_action'] ) ) {
		check_admin_referer( 'scyar_settings' );
		$action = sanitize_key( wp_unslash( $_POST['scyar_action'] ) );
		if ( 'newkey' === $action ) {
			update_option( 'scyar_key', scyar_new_key(), false );
			$notice = __( 'New key created. Enter it in the sheet again.', 'search-console-yar' );
		} elseif ( 'import' === $action ) {
			$notice = scyar_handle_import();
		} elseif ( 'checkupdate' === $action && function_exists( 'scyar_updater_refresh' ) ) {
			$rel    = scyar_updater_refresh();
			$notice = ! $rel ? __( 'GitHub could not be reached. Please try again later.', 'search-console-yar' ) : ( version_compare( $rel['version'], SCYAR_VERSION, '>' ) ? __( 'A new version is available. Update it on the Plugins page.', 'search-console-yar' ) : __( 'You have the latest version.', 'search-console-yar' ) );
		} elseif ( 'digest' === $action ) {
			$on = ! empty( $_POST['scyar_digest'] );
			update_option( 'scyar_digest', $on ? 1 : 0, false );
			scyar_digest_schedule();
			$notice = $on ? __( 'The weekly email to authors is on.', 'search-console-yar' ) : __( 'The weekly email to authors is off.', 'search-console-yar' );
		} elseif ( 'digesttest' === $action ) {
			$notice = scyar_send_digest( get_current_user_id() ) ? __( 'A sample email was sent to you.', 'search-console-yar' ) : __( 'The email could not be sent. Check that this site can send email.', 'search-console-yar' );
		} elseif ( 'clear' === $action ) {
			global $wpdb;
			$table = esc_sql( scyar_table() );
			$wpdb->query( "TRUNCATE TABLE {$table}" ); // phpcs:ignore WordPress.DB
			delete_option( 'scyar_meta' );
			$notice = __( 'All data was removed from this site.', 'search-console-yar' );
		}
	}
	$meta = scyar_meta();
	scyar_shell_open(
		'scyar-settings',
		array(
			'scyar-status'  => __( 'Status', 'search-console-yar' ),
			'scyar-connect' => __( 'Connect the sheet', 'search-console-yar' ),
			'scyar-upload'  => __( 'File upload', 'search-console-yar' ),
			'scyar-digest'  => __( 'Weekly email', 'search-console-yar' ),
			'scyar-remove'  => __( 'Remove data', 'search-console-yar' ),
		),
		$notice
	);
	?>
		<div class="scyar-card scyar-status" id="scyar-status">
			<?php scyar_card_head( 'dashicons-admin-site-alt3', __( 'Status', 'search-console-yar' ), scyar_sync_text() ); ?>
			<?php if ( ! empty( $meta['via'] ) ) : ?>
				<p class="description"><?php echo esc_html( 'file' === $meta['via'] ? __( 'Last data came from a file you uploaded.', 'search-console-yar' ) : __( 'Last data was sent by the sheet.', 'search-console-yar' ) ); ?></p>
			<?php endif; ?>
			<?php $pending = count( scyar_done_marks() ); ?>
			<?php if ( $pending ) : ?>
				<p>
				<?php
				/* translators: %s: number of tasks */
				echo esc_html( sprintf( __( '%s tasks marked done here are waiting for the next sync to reach the sheet.', 'search-console-yar' ), number_format_i18n( $pending ) ) );
				?>
				</p>
			<?php endif; ?>
		</div>

		<div class="scyar-card" id="scyar-connect">
			<?php scyar_card_head( 'dashicons-admin-links', __( 'Connect the sheet', 'search-console-yar' ), __( 'The sheet sends the data to this site; the site never calls Google.', 'search-console-yar' ) ); ?>
			<ol>
				<li><?php esc_html_e( 'In the Search Console Yar sheet, open the menu and choose "WordPress plugin", then "Connect to WordPress".', 'search-console-yar' ); ?></li>
				<li><?php esc_html_e( 'Enter this site address and the key below.', 'search-console-yar' ); ?></li>
				<li><?php esc_html_e( 'After that, every full run of the sheet sends fresh data here and picks up the tasks you marked done.', 'search-console-yar' ); ?></li>
			</ol>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Site address', 'search-console-yar' ); ?></th>
					<td><code class="scyar-copy-src"><?php echo esc_html( home_url( '/' ) ); ?></code> <button type="button" class="button scyar-copy"><?php esc_html_e( 'Copy', 'search-console-yar' ); ?></button></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Connection key', 'search-console-yar' ); ?></th>
					<td><code class="scyar-copy-src"><?php echo esc_html( scyar_get_key() ); ?></code> <button type="button" class="button scyar-copy"><?php esc_html_e( 'Copy', 'search-console-yar' ); ?></button>
						<p class="description"><?php esc_html_e( 'Keep this key private. Anyone with it can replace the data shown in this plugin.', 'search-console-yar' ); ?></p>
					</td>
				</tr>
			</table>
			<form method="post" class="scyar-inline">
				<?php wp_nonce_field( 'scyar_settings' ); ?>
				<input type="hidden" name="scyar_action" value="newkey">
				<button type="submit" class="button scyar-confirm"><?php esc_html_e( 'Create a new key', 'search-console-yar' ); ?></button>
			</form>
			<p class="description"><?php esc_html_e( 'If the sheet says the site cannot be reached, your host or firewall may block requests from Google servers. Allow requests to /wp-json/scyar/ or use the file upload below.', 'search-console-yar' ); ?></p>
		</div>

		<div class="scyar-card" id="scyar-upload">
			<?php scyar_card_head( 'dashicons-upload', __( 'Upload a data file instead', 'search-console-yar' ) ); ?>
			<p><?php esc_html_e( 'In the sheet choose "WordPress plugin", then "File for manual upload". Upload the JSON file it makes here. With file uploads, tasks marked done here do not go back to the sheet automatically.', 'search-console-yar' ); ?></p>
			<form method="post" enctype="multipart/form-data">
				<?php wp_nonce_field( 'scyar_settings' ); ?>
				<input type="hidden" name="scyar_action" value="import">
				<input type="file" name="scyar_file" accept=".json,application/json" required>
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Upload', 'search-console-yar' ); ?></button>
			</form>
		</div>

		<div class="scyar-card" id="scyar-digest">
			<?php scyar_card_head( 'dashicons-email-alt', __( 'Weekly email to authors', 'search-console-yar' ) ); ?>
			<p><?php esc_html_e( 'Once a week, each author gets a short email with only their own posts that have open SEO tasks or are losing clicks, with links to edit them. Authors with nothing to do get no email.', 'search-console-yar' ); ?></p>
			<form method="post" class="scyar-inline">
				<?php wp_nonce_field( 'scyar_settings' ); ?>
				<input type="hidden" name="scyar_action" value="digest">
				<label><input type="checkbox" name="scyar_digest" value="1" <?php checked( (bool) get_option( 'scyar_digest' ) ); ?>> <?php esc_html_e( 'Send the weekly email', 'search-console-yar' ); ?></label>
				<button type="submit" class="button"><?php esc_html_e( 'Save', 'search-console-yar' ); ?></button>
			</form>
			<form method="post" class="scyar-inline">
				<?php wp_nonce_field( 'scyar_settings' ); ?>
				<input type="hidden" name="scyar_action" value="digesttest">
				<button type="submit" class="button"><?php esc_html_e( 'Send me a sample', 'search-console-yar' ); ?></button>
			</form>
			<?php $scyar_next = wp_next_scheduled( 'scyar_weekly_digest' ); ?>
			<?php if ( $scyar_next ) : ?>
				<p class="description">
				<?php
				/* translators: %s: date and time */
				echo esc_html( sprintf( __( 'Next email: %s', 'search-console-yar' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $scyar_next ) ) );
				?>
				</p>
			<?php endif; ?>
		</div>

		<div class="scyar-card" id="scyar-remove">
			<?php scyar_card_head( 'dashicons-trash', __( 'Remove data', 'search-console-yar' ) ); ?>
			<form method="post" class="scyar-inline">
				<?php wp_nonce_field( 'scyar_settings' ); ?>
				<input type="hidden" name="scyar_action" value="clear">
				<button type="submit" class="button scyar-confirm" data-confirm="<?php esc_attr_e( 'Remove all Search Console Yar data from this site?', 'search-console-yar' ); ?>"><?php esc_html_e( 'Remove all data from this site', 'search-console-yar' ); ?></button>
			</form>
			<p class="description"><?php esc_html_e( 'Deleting the plugin also removes its table and settings.', 'search-console-yar' ); ?></p>
		</div>
	<?php
	scyar_shell_close();
}

/**
 * Updates card: version, and for the GitHub edition the latest release and a "Check now" button.
 */
function scyar_render_update_card() {
	?>
	<div class="scyar-card scyar-update">
		<h3><span class="dashicons dashicons-update" aria-hidden="true"></span> <?php echo esc_html( function_exists( 'scyar_updater_release' ) ? __( 'Automatic updates', 'search-console-yar' ) : __( 'Updates', 'search-console-yar' ) ); ?></h3>
		<p><?php esc_html_e( 'Installed version:', 'search-console-yar' ); ?> <code dir="ltr"><?php echo esc_html( SCYAR_VERSION ); ?></code>
		<?php
		if ( ! function_exists( 'scyar_updater_release' ) ) {
			echo '</p><p class="description">' . esc_html__( 'Updates come from WordPress.org and appear on the Plugins page.', 'search-console-yar' ) . '</p></div>';
			return;
		}
		$rel     = get_transient( 'scyar_gh_release' );
		$checked = (int) get_option( 'scyar_update_checked' );
		if ( is_array( $rel ) && ! empty( $rel['version'] ) ) {
			echo '</p><p>' . esc_html__( 'Latest version on GitHub:', 'search-console-yar' ) . ' <code dir="ltr">' . esc_html( $rel['version'] ) . '</code> ';
			if ( version_compare( $rel['version'], SCYAR_VERSION, '>' ) ) {
				echo '<a class="scyar-pill scyar-pill-new" href="' . esc_url( admin_url( 'plugins.php' ) ) . '">' . esc_html__( 'Update available', 'search-console-yar' ) . '</a>';
			} else {
				echo '<span class="scyar-pill scyar-pill-ok">' . esc_html__( 'You are up to date', 'search-console-yar' ) . '</span>';
			}
		}
		?>
		</p>
		<?php if ( $checked ) : ?>
			<p class="description">
			<?php
			/* translators: %s: time since the last check, e.g. "5 mins" */
			echo esc_html( sprintf( __( 'Last checked %s ago.', 'search-console-yar' ), human_time_diff( $checked ) ) );
			?>
			</p>
		<?php endif; ?>
		<p class="description"><?php esc_html_e( 'New versions come from the official GitHub repository and appear on the Plugins page like any other plugin.', 'search-console-yar' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin.php?page=scyar-settings' ) ); ?>" class="scyar-update-actions">
			<?php if ( current_user_can( 'manage_options' ) ) : ?>
				<?php wp_nonce_field( 'scyar_settings' ); ?>
				<input type="hidden" name="scyar_action" value="checkupdate">
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Check now', 'search-console-yar' ); ?></button>
			<?php endif; ?>
			<a class="button" href="<?php echo esc_url( 'https://github.com/' . SCYAR_GITHUB_REPO . '/releases' ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Changelog', 'search-console-yar' ); ?></a>
		</form>
	</div>
	<?php
}

/**
 * Handles the JSON file upload.
 *
 * @return string Notice.
 */
function scyar_handle_import() {
	// Nonce and capability are checked by the caller. tmp_name is a path PHP created for the upload,
	// checked with is_uploaded_file(); it is not unslashed because that would break Windows paths.
	$tmp  = isset( $_FILES['scyar_file']['tmp_name'] ) ? (string) $_FILES['scyar_file']['tmp_name'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput, WordPress.Security.NonceVerification
	$name = isset( $_FILES['scyar_file']['name'] ) ? sanitize_file_name( wp_unslash( $_FILES['scyar_file']['name'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	$size = isset( $_FILES['scyar_file']['size'] ) ? absint( $_FILES['scyar_file']['size'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
	if ( '' === $tmp || ! is_uploaded_file( $tmp ) ) {
		return __( 'No file was uploaded.', 'search-console-yar' );
	}
	if ( 'json' !== strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ) || $size > 50 * MB_IN_BYTES ) {
		return __( 'This is not a Search Console Yar data file.', 'search-console-yar' );
	}
	$raw  = file_get_contents( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local uploaded file, not a remote URL.
	$json = json_decode( (string) $raw, true );
	if ( ! is_array( $json ) || ! isset( $json['format'] ) || 'scyar-1' !== $json['format'] || empty( $json['pages'] ) || ! is_array( $json['pages'] ) ) {
		return __( 'This is not a Search Console Yar data file.', 'search-console-yar' );
	}
	$batch = 'f' . wp_generate_password( 20, false, false );
	foreach ( array_chunk( $json['pages'], 200 ) as $chunk ) {
		scyar_import_pages( $batch, $chunk );
	}
	scyar_finish_batch( $batch, isset( $json['site'] ) && is_array( $json['site'] ) ? scyar_clean( $json['site'] ) : array(), 'file' );
	/* translators: %s: number of pages */
	return sprintf( __( 'Data for %s pages was imported.', 'search-console-yar' ), number_format_i18n( count( $json['pages'] ) ) );
}

/**
 * Edit link or public link for a data row.
 *
 * @param object $row Row.
 * @return string HTML.
 */
function scyar_page_link( $row ) {
	$label = rawurldecode( $row->path );
	if ( $row->post_id && current_user_can( 'edit_post', $row->post_id ) ) {
		$title = get_the_title( $row->post_id );
		return '<a href="' . esc_url( get_edit_post_link( $row->post_id ) ) . '"><strong>' . esc_html( $title ? $title : $label ) . '</strong></a><br><span class="scyar-path">' . esc_html( $label ) . '</span>';
	}
	if ( ! empty( $row->term_id ) && current_user_can( 'edit_term', (int) $row->term_id ) ) {
		$term = get_term( (int) $row->term_id );
		if ( $term && ! is_wp_error( $term ) ) {
			return '<a href="' . esc_url( get_edit_term_link( $term ) ) . '"><strong>' . esc_html( $term->name ) . '</strong></a><br><span class="scyar-path">' . esc_html( $label ) . '</span>';
		}
	}
	return '<a href="' . esc_url( $row->url ? $row->url : home_url( $row->path ) ) . '" target="_blank" rel="noopener"><span class="scyar-path">' . esc_html( $label ) . '</span></a>';
}

/**
 * Open tasks across the site, and dropping pages.
 */
function scyar_page_tasks() {
	global $wpdb;
	if ( ! current_user_can( 'edit_posts' ) ) {
		return;
	}
	$meta  = scyar_meta();
	$table = esc_sql( scyar_table() );
	scyar_shell_open(
		'scyar-tasks',
		empty( $meta['batch'] ) ? array() : array(
			'scyar-open'  => __( 'Pages with open tasks', 'search-console-yar' ),
			'scyar-drops' => __( 'Dropping pages', 'search-console-yar' ),
		)
	);
	if ( empty( $meta['batch'] ) ) {
		echo '<div class="scyar-card">';
		scyar_card_head( 'dashicons-info-outline', __( 'No data received yet.', 'search-console-yar' ), __( 'Connect the Search Console Yar sheet to see the open tasks of every page here.', 'search-console-yar' ) );
		if ( current_user_can( 'manage_options' ) ) {
			echo '<p><a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=scyar-settings' ) ) . '">' . esc_html__( 'Connect the sheet', 'search-console-yar' ) . '</a></p>';
		}
		echo '</div>';
		scyar_shell_close();
		return;
	}
	$marks = scyar_done_marks();
	$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE batch = %s AND open_tasks > 0 ORDER BY task_gain DESC LIMIT 100", $meta['batch'] ) ); // phpcs:ignore WordPress.DB
	$drops = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE batch = %s AND is_drop = 1 ORDER BY d_clicks ASC LIMIT 25", $meta['batch'] ) ); // phpcs:ignore WordPress.DB

	echo '<div class="scyar-card" id="scyar-open">';
	scyar_card_head( 'dashicons-yes-alt', __( 'Pages with open tasks', 'search-console-yar' ), __( 'Sorted by estimated extra clicks per month. Marking a task done here records it in the sheet on the next sync.', 'search-console-yar' ) );
	if ( ! $rows ) {
		echo '<p>' . esc_html__( 'No open tasks.', 'search-console-yar' ) . '</p>';
	}
	foreach ( (array) $rows as $row ) {
		$p = json_decode( $row->data, true );
		echo '<div class="scyar-taskpage"><div class="scyar-taskpage-head">' . wp_kses_post( scyar_page_link( $row ) ) . ' <span class="scyar-muted">' .
			esc_html(
				/* translators: %s: number of clicks */
				sprintf( __( '+%s clicks/month possible', 'search-console-yar' ), number_format_i18n( $row->task_gain ) )
			) . '</span></div>';
		scyar_render_tasks( isset( $p['t'] ) ? $p['t'] : array(), $row->path, (int) $row->post_id, $marks, true );
		echo '</div>';
	}
	echo '</div>';

	echo '<div class="scyar-card" id="scyar-drops">';
	scyar_card_head( 'dashicons-chart-area', __( 'Dropping pages', 'search-console-yar' ) );
	if ( ! $drops ) {
		echo '<p>' . esc_html__( 'No page is dropping right now.', 'search-console-yar' ) . '</p>';
	} else {
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Page', 'search-console-yar' ) . '</th><th>' . esc_html__( 'Clicks', 'search-console-yar' ) . '</th><th>' . esc_html__( 'Change per month', 'search-console-yar' ) . '</th><th>' . esc_html__( 'Position', 'search-console-yar' ) . '</th></tr></thead><tbody>';
		foreach ( $drops as $row ) {
			echo wp_kses_post( '<tr><td>' . scyar_page_link( $row ) . '</td><td>' . esc_html( number_format_i18n( $row->clicks ) ) . '</td><td>' . scyar_delta( $row->d_clicks, false ) . '</td><td>' . esc_html( number_format_i18n( $row->position, 1 ) ) . ' ' . scyar_delta( $row->d_pos, true ) . '</td></tr>' );
		}
		echo '</tbody></table>';
	}
	echo '</div>';
	scyar_shell_close();
}

/**
 * Colored +/- number.
 *
 * @param float $v   Value.
 * @param bool  $pos True for position change (positive = better), one decimal.
 * @return string HTML.
 */
function scyar_delta( $v, $pos ) {
	$v = (float) $v;
	if ( abs( $v ) < ( $pos ? 0.1 : 1 ) ) {
		return '';
	}
	$cls = $v > 0 ? 'scyar-up' : 'scyar-down';
	$txt = ( $v > 0 ? '+' : '−' ) . number_format_i18n( abs( $v ), $pos ? 1 : 0 );
	return '<span class="' . esc_attr( $cls ) . '">' . esc_html( $txt ) . '</span>';
}

/**
 * Task list with done buttons.
 *
 * @param array  $tasks   Tasks from the sheet.
 * @param string $path    Page path.
 * @param int    $post_id Post id (0 if unknown).
 * @param array  $marks   Pending done marks.
 * @param bool   $open    Only open tasks.
 */
function scyar_render_tasks( $tasks, $path, $post_id, $marks, $open ) {
	$can = $post_id ? current_user_can( 'edit_post', $post_id ) : current_user_can( 'edit_others_posts' );
	echo '<ul class="scyar-tasks">';
	$shown = 0;
	foreach ( (array) $tasks as $t ) {
		$key    = isset( $t['k'] ) ? (string) $t['k'] : '';
		$status = isset( $t['s'] ) ? (string) $t['s'] : '';
		if ( $open && scyar_is_closed( $status ) ) {
			continue;
		}
		$is_marked = isset( $marks[ $key ] );
		++$shown;
		echo '<li class="scyar-task' . ( $is_marked ? ' is-done' : '' ) . '">';
		echo '<div class="scyar-task-main"><span class="scyar-level">' . esc_html( isset( $t['lv'] ) ? $t['lv'] : '' ) . '</span> <strong>' . esc_html( isset( $t['ty'] ) ? $t['ty'] : '' ) . '</strong>';
		if ( ! empty( $t['q'] ) ) {
			echo ' <span class="scyar-q">' . esc_html( $t['q'] ) . '</span>';
		}
		if ( ! empty( $t['g'] ) && (float) $t['g'] > 0 ) {
			/* translators: %s: number of clicks */
			echo ' <span class="scyar-muted">' . esc_html( sprintf( __( '+%s clicks/month', 'search-console-yar' ), number_format_i18n( (float) $t['g'], 0 ) ) ) . '</span>';
		}
		echo '<div class="scyar-desc">' . esc_html( isset( $t['d'] ) ? $t['d'] : '' ) . '</div>';
		if ( $status && 0 !== strpos( $status, '⏳' ) ) {
			echo '<div class="scyar-muted">' . esc_html( $status ) . '</div>';
		}
		echo '</div>';
		if ( $can && $key && ! scyar_is_closed( $status ) ) {
			echo '<button type="button" class="button scyar-done" data-key="' . esc_attr( $key ) . '" data-path="' . esc_attr( $path ) . '" data-post="' . esc_attr( (string) $post_id ) . '" data-state="' . ( $is_marked ? '1' : '0' ) . '">' . esc_html( $is_marked ? __( 'Undo', 'search-console-yar' ) : __( 'Done', 'search-console-yar' ) ) . '</button>';
		}
		echo '</li>';
	}
	if ( ! $shown ) {
		echo '<li class="scyar-muted">' . esc_html__( 'No open tasks for this page.', 'search-console-yar' ) . '</li>';
	}
	echo '</ul>';
}

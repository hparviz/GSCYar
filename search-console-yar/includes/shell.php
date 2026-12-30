<?php
/**
 * Shared page frame for the plugin's admin pages: banner, tabs, section links and sidebar.
 *
 * @package SearchConsoleYar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tabs of the plugin page: slug => label.
 *
 * @return string[]
 */
function scyar_tabs() {
	$tabs = array(
		'scyar'       => __( 'Dashboard', 'search-console-yar' ),
		'scyar-tasks' => __( 'Open tasks', 'search-console-yar' ),
	);
	if ( current_user_can( 'manage_options' ) ) {
		$tabs['scyar-settings'] = __( 'Connection and settings', 'search-console-yar' );
	}
	$tabs['scyar-about'] = __( 'About', 'search-console-yar' );
	return $tabs;
}

/**
 * Card header with icon, title and an optional line of text.
 *
 * @param string $icon  Dashicon class.
 * @param string $title Title.
 * @param string $desc  Description.
 */
function scyar_card_head( $icon, $title, $desc = '' ) {
	printf(
		'<header class="scyar-card-head"><span class="dashicons %1$s" aria-hidden="true"></span><div><h2>%2$s</h2>%3$s</div></header>',
		esc_attr( $icon ),
		esc_html( $title ),
		$desc ? '<p>' . esc_html( $desc ) . '</p>' : ''
	);
}

/**
 * Opens the page: banner, notice, tabs and the links to the sections of this tab.
 *
 * @param string $active   Current page slug.
 * @param array  $sections Anchor => label of the cards on this tab.
 * @param string $notice   Message to show, if any.
 */
function scyar_shell_open( $active, $sections = array(), $notice = '' ) {
	$meta = scyar_meta();
	$on   = ! empty( $meta['synced'] );
	?>
	<div class="wrap scyar-wrap">
		<div class="scyar-hero">
			<div class="scyar-hero-logo" aria-hidden="true"><span class="dashicons dashicons-chart-line"></span></div>
			<div class="scyar-hero-text">
				<h2><?php esc_html_e( 'Search Console Yar', 'search-console-yar' ); ?> <span class="scyar-ver" dir="ltr">v<?php echo esc_html( SCYAR_VERSION ); ?></span>
					<span class="scyar-state <?php echo $on ? 'on' : 'off'; ?>"><?php echo $on ? esc_html__( 'Connected', 'search-console-yar' ) : esc_html__( 'Not connected', 'search-console-yar' ); ?></span>
				</h2>
				<p><?php esc_html_e( 'Your Search Console data, turned into a to-do list for every page, right where you write.', 'search-console-yar' ); ?></p>
				<p class="scyar-hero-sync"><span class="dashicons dashicons-update" aria-hidden="true"></span> <?php echo esc_html( scyar_sync_text() ); ?></p>
			</div>
			<div class="scyar-hero-actions">
				<a class="button scyar-btn-light" href="<?php echo esc_url( 'https://github.com/' . SCYAR_GITHUB_REPO . '#install' ); ?>" target="_blank" rel="noopener"><span class="dashicons dashicons-book-alt" aria-hidden="true"></span> <?php esc_html_e( 'Setup guide', 'search-console-yar' ); ?></a>
				<a class="button scyar-btn-ghost" href="<?php echo esc_url( 'https://github.com/' . SCYAR_GITHUB_REPO ); ?>" target="_blank" rel="noopener"><span class="dashicons dashicons-editor-code" aria-hidden="true"></span> GitHub</a>
			</div>
		</div>
		<h1 class="screen-reader-text"><?php esc_html_e( 'Search Console Yar', 'search-console-yar' ); ?></h1>
		<hr class="wp-header-end">
		<?php if ( $notice ) : ?>
			<div class="notice notice-info is-dismissible"><p><?php echo esc_html( $notice ); ?></p></div>
		<?php endif; ?>
		<nav class="nav-tab-wrapper scyar-tabs">
			<?php foreach ( scyar_tabs() as $slug => $label ) : ?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . $slug ) ); ?>" class="nav-tab <?php echo $active === $slug ? 'nav-tab-active' : ''; ?>"><?php echo esc_html( $label ); ?></a>
			<?php endforeach; ?>
		</nav>
		<?php if ( count( $sections ) > 1 ) : ?>
			<nav class="scyar-jump" aria-label="<?php esc_attr_e( 'Sections', 'search-console-yar' ); ?>">
				<?php foreach ( $sections as $id => $label ) : ?>
					<a href="#<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>
		<?php endif; ?>
		<div class="scyar-layout">
		<div class="scyar-main">
	<?php
}

/**
 * Closes the page and prints the sidebar.
 */
function scyar_shell_close() {
	?>
		</div>
		<aside class="scyar-side">
			<?php scyar_render_author_card(); ?>
			<div class="scyar-card scyar-help">
				<h3><span class="dashicons dashicons-sos" aria-hidden="true"></span> <?php esc_html_e( 'Help', 'search-console-yar' ); ?></h3>
				<p><a href="<?php echo esc_url( 'https://github.com/' . SCYAR_GITHUB_REPO . '#connect' ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'How to connect the sheet', 'search-console-yar' ); ?></a></p>
				<p><a href="<?php echo esc_url( 'https://github.com/' . SCYAR_GITHUB_REPO . '#faq' ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Frequently asked questions', 'search-console-yar' ); ?></a></p>
				<p><a href="https://t.me/hparvizir" target="_blank" rel="noopener"><?php esc_html_e( 'Ask on Telegram', 'search-console-yar' ); ?></a></p>
			</div>
			<?php scyar_render_update_card(); ?>
		</aside>
		</div>
	</div>
	<?php
}

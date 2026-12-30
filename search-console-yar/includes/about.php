<?php
/**
 * About page: what Search Console Yar is, how it works, and the author's links.
 *
 * @package SearchConsoleYar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Author links: URL, dashicon, label, style key.
 *
 * @return array[]
 */
function scyar_author_links() {
	return array(
		array( 'https://hparviz.ir', 'dashicons-admin-site-alt3', 'hparviz.ir', 'site' ),
		array( 'https://t.me/hparvizir', 'dashicons-megaphone', __( 'Telegram channel', 'search-console-yar' ), 'telegram' ),
		array( 'https://www.instagram.com/hparvizir/', 'dashicons-instagram', __( 'Instagram', 'search-console-yar' ), 'instagram' ),
		array( 'https://www.linkedin.com/in/hparviz/', 'dashicons-linkedin', 'LinkedIn', 'linkedin' ),
		array( 'https://github.com/' . SCYAR_GITHUB_REPO, 'dashicons-editor-code', 'GitHub', 'github' ),
	);
}

add_filter( 'plugin_row_meta', 'scyar_row_meta', 10, 2 );

/**
 * Extra links under the plugin on the Plugins page.
 *
 * @param string[] $meta Links.
 * @param string   $file Plugin file.
 * @return string[]
 */
function scyar_row_meta( $meta, $file ) {
	if ( plugin_basename( SCYAR_FILE ) !== $file ) {
		return $meta;
	}
	$meta[] = '<a href="' . esc_url( 'https://github.com/' . SCYAR_GITHUB_REPO ) . '" target="_blank" rel="noopener">GitHub</a>';
	$meta[] = '<a href="https://t.me/hparvizir" target="_blank" rel="noopener">' . esc_html__( 'Telegram channel', 'search-console-yar' ) . '</a>';
	$meta[] = '<a href="https://www.instagram.com/hparvizir/" target="_blank" rel="noopener">' . esc_html__( 'Instagram', 'search-console-yar' ) . '</a>';
	$meta[] = '<a href="https://www.linkedin.com/in/hparviz/" target="_blank" rel="noopener">LinkedIn</a>';
	$meta[] = '<a href="' . esc_url( 'https://github.com/' . SCYAR_GITHUB_REPO . '#install' ) . '" target="_blank" rel="noopener">' . esc_html__( 'Setup guide', 'search-console-yar' ) . '</a>';
	return $meta;
}

add_filter( 'plugin_action_links_' . plugin_basename( SCYAR_FILE ), 'scyar_action_links' );

/**
 * Connection and About links beside Deactivate.
 *
 * @param string[] $links Links.
 * @return string[]
 */
function scyar_action_links( $links ) {
	array_unshift(
		$links,
		'<a href="' . esc_url( admin_url( 'admin.php?page=scyar-settings' ) ) . '">' . esc_html__( 'Connection', 'search-console-yar' ) . '</a>',
		'<a href="' . esc_url( admin_url( 'admin.php?page=scyar-about' ) ) . '">' . esc_html__( 'About', 'search-console-yar' ) . '</a>'
	);
	return $links;
}

/**
 * Author card with social links (also used on the connection page).
 */
function scyar_render_author_card() {
	?>
	<div class="scyar-card scyar-author">
		<div class="scyar-avatar" aria-hidden="true">HP</div>
		<h3><?php esc_html_e( 'Hamid Parviz', 'search-console-yar' ); ?></h3>
		<p class="scyar-muted" dir="ltr">HamiD ParviZ</p>
		<p><?php esc_html_e( 'Creator of Search Console Yar. Follow the channel and social networks for tutorials, release news and support.', 'search-console-yar' ); ?></p>
		<ul class="scyar-social">
			<?php foreach ( scyar_author_links() as $l ) : ?>
				<li><a class="scyar-s-<?php echo esc_attr( $l[3] ); ?>" href="<?php echo esc_url( $l[0] ); ?>" target="_blank" rel="noopener"><span class="dashicons <?php echo esc_attr( $l[1] ); ?>" aria-hidden="true"></span><span><?php echo esc_html( $l[2] ); ?></span></a></li>
			<?php endforeach; ?>
		</ul>
	</div>
	<?php
}

/**
 * The About page.
 */
function scyar_page_about() {
	$steps    = array(
		array( 'dashicons-media-spreadsheet', __( 'The sheet analyses Search Console', 'search-console-yar' ), __( 'The Search Console Yar Google Sheet reads your Search Console data and finds drops, cannibalization, low-CTR pages, internal link chances and quick wins.', 'search-console-yar' ) ),
		array( 'dashicons-upload', __( 'It sends the results to WordPress', 'search-console-yar' ), __( 'After each run the sheet sends the data of every page to this plugin. The site never calls Google itself.', 'search-console-yar' ) ),
		array( 'dashicons-yes-alt', __( 'You fix it in the editor', 'search-console-yar' ), __( 'Each post shows its own numbers and tasks. When you mark a task done, the sheet records it on the next run and measures the result.', 'search-console-yar' ) ),
	);
	$features = array(
		__( 'Clicks, impressions, position and trend of every page, in the editor and the posts list', 'search-console-yar' ),
		__( 'Open SEO tasks per page, with Done marks that sync back to the sheet', 'search-console-yar' ),
		__( 'Queries that bring impressions but are not in the text', 'search-console-yar' ),
		__( 'Internal link suggestions with one-click insert', 'search-console-yar' ),
		__( 'Cannibalization check before publishing a new post', 'search-console-yar' ),
		__( 'Title and meta description ideas for low-CTR pages', 'search-console-yar' ),
		__( 'Category and tag pages, a dashboard widget and a weekly email to authors', 'search-console-yar' ),
	);
	?>
	<div class="wrap scyar-wrap">
		<div class="scyar-hero">
			<div class="scyar-hero-logo" aria-hidden="true"><span class="dashicons dashicons-chart-line"></span></div>
			<div>
				<h1><?php esc_html_e( 'Search Console Yar', 'search-console-yar' ); ?> <span class="scyar-ver" dir="ltr">v<?php echo esc_html( SCYAR_VERSION ); ?></span></h1>
				<p><?php esc_html_e( 'Your Search Console data, turned into a to-do list for every page, right where you write.', 'search-console-yar' ); ?></p>
			</div>
		</div>
		<div class="scyar-about">
			<div class="scyar-about-main">
				<div class="scyar-card">
					<h2><?php esc_html_e( 'How it works', 'search-console-yar' ); ?></h2>
					<ol class="scyar-steps">
						<?php foreach ( $steps as $s ) : ?>
							<li><span class="dashicons <?php echo esc_attr( $s[0] ); ?>" aria-hidden="true"></span><div><b><?php echo esc_html( $s[1] ); ?></b><p><?php echo esc_html( $s[2] ); ?></p></div></li>
						<?php endforeach; ?>
					</ol>
				</div>
				<div class="scyar-card">
					<h2><?php esc_html_e( 'What the plugin shows', 'search-console-yar' ); ?></h2>
					<ul class="scyar-features">
						<?php foreach ( $features as $f ) : ?>
							<li><span class="dashicons dashicons-yes" aria-hidden="true"></span> <?php echo esc_html( $f ); ?></li>
						<?php endforeach; ?>
					</ul>
				</div>
				<div class="scyar-card">
					<h2><?php esc_html_e( 'Get started', 'search-console-yar' ); ?></h2>
					<p><?php esc_html_e( 'You need a copy of the Search Console Yar sheet. To get one, or for a free trial, contact the author through the links on this page.', 'search-console-yar' ); ?></p>
					<p>
						<?php if ( current_user_can( 'manage_options' ) ) : ?>
							<a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=scyar-settings' ) ); ?>"><?php esc_html_e( 'Connect the sheet', 'search-console-yar' ); ?></a>
						<?php endif; ?>
						<a class="button" href="<?php echo esc_url( 'https://github.com/' . SCYAR_GITHUB_REPO . '#readme' ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Full guide', 'search-console-yar' ); ?></a>
						<a class="button" href="<?php echo esc_url( 'https://github.com/' . SCYAR_GITHUB_REPO . '/releases' ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Changelog', 'search-console-yar' ); ?></a>
					</p>
				</div>
			</div>
			<aside class="scyar-about-side">
				<?php scyar_render_author_card(); ?>
			</aside>
		</div>
	</div>
	<?php
}

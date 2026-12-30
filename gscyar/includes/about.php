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
		array( 'https://t.me/hparvizir', 'dashicons-megaphone', __( 'Telegram channel', 'gscyar' ), 'telegram' ),
		array( 'https://www.instagram.com/hparvizir/', 'dashicons-instagram', __( 'Instagram', 'gscyar' ), 'instagram' ),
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
	$meta[] = '<a href="https://t.me/hparvizir" target="_blank" rel="noopener">' . esc_html__( 'Telegram channel', 'gscyar' ) . '</a>';
	$meta[] = '<a href="https://www.instagram.com/hparvizir/" target="_blank" rel="noopener">' . esc_html__( 'Instagram', 'gscyar' ) . '</a>';
	$meta[] = '<a href="https://www.linkedin.com/in/hparviz/" target="_blank" rel="noopener">LinkedIn</a>';
	$meta[] = '<a href="' . esc_url( 'https://github.com/' . SCYAR_GITHUB_REPO . '#install' ) . '" target="_blank" rel="noopener">' . esc_html__( 'Setup guide', 'gscyar' ) . '</a>';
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
		'<a href="' . esc_url( admin_url( 'admin.php?page=scyar-settings' ) ) . '">' . esc_html__( 'Connection', 'gscyar' ) . '</a>',
		'<a href="' . esc_url( admin_url( 'admin.php?page=scyar-about' ) ) . '">' . esc_html__( 'About', 'gscyar' ) . '</a>'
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
		<h3><?php esc_html_e( 'Hamid Parviz', 'gscyar' ); ?></h3>
		<p class="scyar-muted" dir="ltr">HamiD ParviZ</p>
		<p><?php esc_html_e( 'Creator of Search Console Yar. Follow the channel and social networks for tutorials, release news and support.', 'gscyar' ); ?></p>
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
		array( 'dashicons-media-spreadsheet', __( 'The sheet analyses Search Console', 'gscyar' ), __( 'The Search Console Yar Google Sheet reads your Search Console data and finds drops, cannibalization, low-CTR pages, internal link chances and quick wins.', 'gscyar' ) ),
		array( 'dashicons-upload', __( 'It sends the results to WordPress', 'gscyar' ), __( 'After each run the sheet sends the data of every page to this plugin. The site never calls Google itself.', 'gscyar' ) ),
		array( 'dashicons-yes-alt', __( 'You fix it in the editor', 'gscyar' ), __( 'Each post shows its own numbers and tasks. When you mark a task done, the sheet records it on the next run and measures the result.', 'gscyar' ) ),
	);
	$features = array(
		__( 'Clicks, impressions, position and trend of every page, in the editor and the posts list', 'gscyar' ),
		__( 'Open SEO tasks per page, with Done marks that sync back to the sheet', 'gscyar' ),
		__( 'Queries that bring impressions but are not in the text', 'gscyar' ),
		__( 'Internal link suggestions with one-click insert', 'gscyar' ),
		__( 'Cannibalization check before publishing a new post', 'gscyar' ),
		__( 'Title and meta description ideas for low-CTR pages', 'gscyar' ),
		__( 'Category and tag pages, a dashboard widget and a weekly email to authors', 'gscyar' ),
	);
	scyar_shell_open(
		'scyar-about',
		array(
			'scyar-how'      => __( 'How it works', 'gscyar' ),
			'scyar-features' => __( 'What the plugin shows', 'gscyar' ),
			'scyar-start'    => __( 'Get started', 'gscyar' ),
		)
	);
	?>
				<div class="scyar-card" id="scyar-how">
					<?php scyar_card_head( 'dashicons-randomize', __( 'How it works', 'gscyar' ) ); ?>
					<ol class="scyar-steps">
						<?php foreach ( $steps as $s ) : ?>
							<li><span class="dashicons <?php echo esc_attr( $s[0] ); ?>" aria-hidden="true"></span><div><b><?php echo esc_html( $s[1] ); ?></b><p><?php echo esc_html( $s[2] ); ?></p></div></li>
						<?php endforeach; ?>
					</ol>
				</div>
				<div class="scyar-card" id="scyar-features">
					<?php scyar_card_head( 'dashicons-visibility', __( 'What the plugin shows', 'gscyar' ) ); ?>
					<ul class="scyar-features">
						<?php foreach ( $features as $f ) : ?>
							<li><span class="dashicons dashicons-yes" aria-hidden="true"></span> <?php echo esc_html( $f ); ?></li>
						<?php endforeach; ?>
					</ul>
				</div>
				<div class="scyar-card" id="scyar-start">
					<?php scyar_card_head( 'dashicons-flag', __( 'Get started', 'gscyar' ) ); ?>
					<p><?php esc_html_e( 'You need a copy of the Search Console Yar sheet. To get one, or for a free trial, contact the author through the links on this page.', 'gscyar' ); ?></p>
					<p>
						<?php if ( current_user_can( 'manage_options' ) ) : ?>
							<a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=scyar-settings' ) ); ?>"><?php esc_html_e( 'Connect the sheet', 'gscyar' ); ?></a>
						<?php endif; ?>
						<a class="button" href="<?php echo esc_url( 'https://github.com/' . SCYAR_GITHUB_REPO . '#readme' ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Full guide', 'gscyar' ); ?></a>
						<a class="button" href="<?php echo esc_url( 'https://github.com/' . SCYAR_GITHUB_REPO . '/releases' ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Changelog', 'gscyar' ); ?></a>
					</p>
				</div>
	<?php
	scyar_shell_close();
}

<?php
/**
 * GitHub edition only: loads the translation bundled in languages/ (Persian) for the user's language.
 * The WordPress.org edition is built without this file and without the .po/.mo files; there,
 * WordPress loads the translations of translate.wordpress.org by itself.
 *
 * @package SearchConsoleYar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'init', 'scyar_load_bundled_translation', 1 );

/**
 * Loads languages/gscyar-{locale}.mo when the plugin has one for the user's language.
 */
function scyar_load_bundled_translation() {
	$mo = SCYAR_DIR . 'languages/gscyar-' . determine_locale() . '.mo';
	if ( is_readable( $mo ) ) {
		load_textdomain( 'gscyar', $mo );
	}
}

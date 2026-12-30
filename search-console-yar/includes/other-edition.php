<?php
/**
 * Included instead of the plugin when another edition of it (GitHub or WordPress.org) is already
 * running: refuses the activation with a clear message.
 *
 * @package SearchConsoleYar
 *
 * @var string $scyar_this_file Main file of this edition.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$scyar_other_message = static function () {
	$mo = dirname( __DIR__ ) . '/languages/search-console-yar-' . determine_locale() . '.mo';
	if ( ! is_textdomain_loaded( 'search-console-yar' ) && is_readable( $mo ) ) {
		load_textdomain( 'search-console-yar', $mo );
	}
	return sprintf(
		/* translators: %s: folder and file of the active plugin */
		__( 'Another edition of this plugin is already active (%s). Both use the same settings, so only one can run. Deactivate that one first, then activate this one: your data and settings stay.', 'search-console-yar' ),
		plugin_basename( SCYAR_FILE )
	);
};

// Runs before WordPress saves the plugin as active.
register_activation_hook(
	$scyar_this_file,
	static function () use ( $scyar_other_message ) {
		$message = $scyar_other_message();
		if ( wp_doing_ajax() ) {
			wp_send_json_error(
				array(
					'errorCode'    => 'plugin_activation_error',
					'errorMessage' => $message,
				)
			);
		}
		wp_die( esc_html( $message ), '', array( 'back_link' => true ) );
	}
);

// Both active, for example through the database or a network activation.
add_action(
	'admin_notices',
	static function () use ( $scyar_other_message ) {
		if ( current_user_can( 'activate_plugins' ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html( $scyar_other_message() ) . '</p></div>';
		}
	}
);

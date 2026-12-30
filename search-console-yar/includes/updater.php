<?php
/**
 * GitHub edition only: updates from the releases of the official repository (SCYAR_GITHUB_REPO).
 * Each release whose tag (e.g. v1.1.0) is newer than the installed version is offered as a normal
 * WordPress update; the package is the release's search-console-yar.zip (never the WordPress.org
 * edition). The WordPress.org edition is built without this file and updates from WordPress.org.
 * Can be turned off with the scyar_github_updates filter.
 *
 * @package SearchConsoleYar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'init', 'scyar_updater_init' );

/**
 * Hooks.
 */
function scyar_updater_init() {
	if ( '' === scyar_updater_repo() || ! apply_filters( 'scyar_github_updates', true ) ) {
		return;
	}
	add_filter( 'pre_set_site_transient_update_plugins', 'scyar_updater_check' );
	add_filter( 'plugins_api', 'scyar_updater_info', 10, 3 );
	add_filter( 'upgrader_source_selection', 'scyar_updater_fix_folder', 10, 4 );
	add_filter( 'upgrader_pre_download', 'scyar_updater_download', 10, 2 );
	add_action( 'http_api_curl', 'scyar_updater_curl_options', 10, 3 );
}

/**
 * Whether an address is one of this plugin's GitHub addresses (release check or package).
 *
 * @param mixed $url Address.
 * @return bool
 */
function scyar_updater_is_own_url( $url ) {
	$repo = strtolower( scyar_updater_repo() );
	if ( '' === $repo || ! is_string( $url ) ) {
		return false;
	}
	$url = strtolower( $url );
	return 0 === strpos( $url, 'https://api.github.com/repos/' . $repo . '/' ) || 0 === strpos( $url, 'https://github.com/' . $repo . '/' );
}

/**
 * Gives connections to this plugin's GitHub addresses more time. Servers with a slow route to
 * GitHub otherwise stop with "cURL error 28: Connection timed out after 10001 milliseconds".
 *
 * @param resource|CurlHandle $handle cURL handle.
 * @param array               $args   Request arguments.
 * @param string              $url    Address.
 */
function scyar_updater_curl_options( $handle, $args, $url ) {
	if ( scyar_updater_is_own_url( $url ) && defined( 'CURLOPT_CONNECTTIMEOUT' ) ) {
		curl_setopt( $handle, CURLOPT_CONNECTTIMEOUT, 30 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- only way to change the connect timeout of a WordPress request.
	}
}

/**
 * Downloads this plugin's update package, trying a second time when the first try fails, and
 * explains a failure in plain words.
 *
 * @param mixed  $reply   false to let WordPress download, or the result.
 * @param string $package Package address.
 * @return mixed File path, WP_Error, or $reply unchanged.
 */
function scyar_updater_download( $reply, $package ) {
	if ( false !== $reply || ! scyar_updater_is_own_url( $package ) || ! function_exists( 'download_url' ) ) {
		return $reply;
	}
	$file = download_url( $package, 300 );
	if ( is_wp_error( $file ) ) {
		$file = download_url( $package, 300 ); // Slow connections to GitHub often work on the second try.
	}
	if ( is_wp_error( $file ) ) {
		return new WP_Error(
			'scyar_download_failed',
			__( 'The update could not be downloaded from GitHub: the connection from your server to GitHub is slow or blocked. Please try again in a few minutes.', 'search-console-yar' ) . ' (' . $file->get_error_message() . ')'
		);
	}
	return $file;
}

/**
 * Asks GitHub now, skipping both caches, and refreshes WordPress's update list.
 *
 * @return array Latest release, empty on failure.
 */
function scyar_updater_refresh() {
	delete_transient( 'scyar_gh_release' );
	delete_site_transient( 'update_plugins' );
	$rel = scyar_updater_release();
	if ( function_exists( 'wp_update_plugins' ) ) {
		wp_update_plugins();
	}
	return $rel;
}

/**
 * Repository owner/name, or empty.
 *
 * @return string
 */
function scyar_updater_repo() {
	$repo = (string) apply_filters( 'scyar_github_repo', SCYAR_GITHUB_REPO );
	return preg_match( '~^[\w.-]+/[\w.-]+$~', $repo ) ? $repo : '';
}

/**
 * Latest release, cached for 6 hours (1 hour after a failure).
 *
 * @return array Empty on failure.
 */
function scyar_updater_release() {
	$cached = get_transient( 'scyar_gh_release' );
	// "Check again" on Dashboard > Updates skips the cache.
	$force = is_admin() && isset( $_GET['force-check'] ) && ! did_action( 'scyar_release_fetched' ); // phpcs:ignore WordPress.Security.NonceVerification
	if ( is_array( $cached ) && ! $force ) {
		return $cached;
	}
	$url  = 'https://api.github.com/repos/' . scyar_updater_repo() . '/releases/latest';
	$args = array(
		'timeout' => 20,
		'headers' => array(
			'Accept'     => 'application/vnd.github+json',
			'User-Agent' => 'SearchConsoleYar-Updater',
		),
	);
	$res  = wp_remote_get( $url, $args );
	if ( is_wp_error( $res ) || (int) wp_remote_retrieve_response_code( $res ) >= 500 ) {
		$res = wp_remote_get( $url, $args ); // One more try for a slow or briefly failing connection.
	}
	$data = array();
	if ( ! is_wp_error( $res ) && 200 === (int) wp_remote_retrieve_response_code( $res ) ) {
		$json = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( is_array( $json ) && ! empty( $json['tag_name'] ) && ! empty( $json['assets'] ) && is_array( $json['assets'] ) ) {
			$package = '';
			foreach ( $json['assets'] as $asset ) {
				if ( isset( $asset['name'], $asset['browser_download_url'] ) && 'search-console-yar.zip' === strtolower( (string) $asset['name'] ) ) {
					$package = esc_url_raw( (string) $asset['browser_download_url'] );
				}
			}
			if ( $package && 0 === strpos( $package, 'https://github.com/' . scyar_updater_repo() . '/' ) ) {
				$data = array(
					'version' => preg_replace( '/[^0-9.]/', '', (string) $json['tag_name'] ),
					'package' => $package,
					'url'     => isset( $json['html_url'] ) ? esc_url_raw( (string) $json['html_url'] ) : '',
					'body'    => isset( $json['body'] ) ? sanitize_textarea_field( (string) $json['body'] ) : '',
					'date'    => isset( $json['published_at'] ) ? sanitize_text_field( (string) $json['published_at'] ) : '',
					'checked' => time(),
				);
			}
		}
	}
	update_option( 'scyar_update_checked', time(), false );
	set_transient( 'scyar_gh_release', $data, $data ? 6 * HOUR_IN_SECONDS : HOUR_IN_SECONDS );
	do_action( 'scyar_release_fetched', $data );
	return $data;
}

/**
 * Adds the update to WordPress's list.
 *
 * @param object $transient Update transient.
 * @return object
 */
function scyar_updater_check( $transient ) {
	if ( ! is_object( $transient ) || empty( $transient->checked ) ) {
		return $transient;
	}
	$rel = scyar_updater_release();
	if ( ! $rel || '' === $rel['version'] ) {
		return $transient;
	}
	$base = plugin_basename( SCYAR_FILE );
	$item = (object) array(
		'id'          => $base,
		'slug'        => 'search-console-yar',
		'plugin'      => $base,
		'new_version' => $rel['version'],
		'url'         => $rel['url'],
		'package'     => $rel['package'],
	);
	if ( version_compare( $rel['version'], SCYAR_VERSION, '>' ) ) {
		$transient->response[ $base ] = $item;
	} else {
		$transient->no_update[ $base ] = $item;
	}
	return $transient;
}

/**
 * "View details" popup.
 *
 * @param mixed  $result Result.
 * @param string $action Action.
 * @param object $args   Arguments.
 * @return mixed
 */
function scyar_updater_info( $result, $action, $args ) {
	if ( 'plugin_information' !== $action || empty( $args->slug ) || 'search-console-yar' !== $args->slug ) {
		return $result;
	}
	$rel = scyar_updater_release();
	if ( ! $rel ) {
		return $result;
	}
	return (object) array(
		'name'          => 'Search Console Yar',
		'slug'          => 'search-console-yar',
		'version'       => $rel['version'],
		'author'        => '<a href="https://hparviz.ir/">' . esc_html__( 'Hamid Parviz', 'search-console-yar' ) . '</a>',
		'homepage'      => 'https://github.com/' . scyar_updater_repo(),
		'last_updated'  => $rel['date'],
		'download_link' => $rel['package'],
		'sections'      => array(
			'changelog' => wpautop( esc_html( $rel['body'] ) ),
		),
	);
}

/**
 * Keeps the folder name search-console-yar/ when the package unzips to another name.
 *
 * @param string      $source        Extracted folder.
 * @param string      $remote_source Parent folder.
 * @param WP_Upgrader $upgrader      Upgrader.
 * @param array       $hook_extra    Extra.
 * @return string|WP_Error
 */
function scyar_updater_fix_folder( $source, $remote_source, $upgrader, $hook_extra = array() ) {
	global $wp_filesystem;
	if ( empty( $hook_extra['plugin'] ) || plugin_basename( SCYAR_FILE ) !== $hook_extra['plugin'] ) {
		return $source;
	}
	$target = trailingslashit( $remote_source ) . dirname( plugin_basename( SCYAR_FILE ) ) . '/';
	if ( trailingslashit( $source ) === $target ) {
		return $source;
	}
	if ( $wp_filesystem && $wp_filesystem->move( $source, $target, true ) ) {
		return $target;
	}
	return new WP_Error( 'scyar_rename', 'Could not rename the update folder.' );
}

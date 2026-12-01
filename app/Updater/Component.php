<?php
/**
 * Core update logic for Backdrop Updater.
 *
 * Fetches a JSON file from the site owner's own server and offers updates
 * for installed themes and plugins that are not in the ClassicPress
 * Directory or any repository.
 *
 * @package   Backdrop Updater
 * @author    Benjamin Lu <benlumia007@gmail.com>
 * @copyright 2026. Benjamin Lu
 * @license   https://www.gnu.org/licenses/gpl-2.0.html
 * @link      https://github.com/techkodeninja/backdrop-updater
 */

namespace BackdropUpdater\Updater;

use Backdrop\Contracts\Bootable;

// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles the update checks and the installer folder fix.
 *
 * @since  0.1.0
 * @access public
 */
class Component implements Bootable {

	/**
	 * Transient key for the cached updates.json data.
	 */
	const TRANSIENT = 'backdrop_updater_updates';

	/**
	 * How long the fetched JSON is cached, in hours.
	 */
	const CACHE_HOURS = 12;

	/**
	 * Boots the class by running the `add_action()` and `add_filter()` calls.
	 *
	 * @since  0.1.0
	 * @access public
	 * @return void
	 */
	public function boot(): void {
		add_filter( 'pre_set_site_transient_update_themes', array( __CLASS__, 'check_themes' ) );
		add_filter( 'pre_set_site_transient_update_plugins', array( __CLASS__, 'check_plugins' ) );
		add_filter( 'upgrader_source_selection', array( __CLASS__, 'fix_source_folder' ), 10, 4 );
	}

	/**
	 * Get the update server base URL.
	 *
	 * Stored in the `backdrop_updater_server_url` option and filterable
	 * with the `backdrop_updater_server_url` filter, so it can be set in
	 * code instead of on the settings page.
	 *
	 * @return string The server base URL without a trailing slash, or ''.
	 */
	public static function get_server_url() {
		$url = get_option( 'backdrop_updater_server_url', '' );
		$url = apply_filters( 'backdrop_updater_server_url', $url );
		return untrailingslashit( trim( (string) $url ) );
	}

	/**
	 * Fetch the updates.json data from the server.
	 *
	 * The result is cached in a transient for 12 hours. Fetch failures
	 * fail silently and return an empty array, so no update is offered
	 * and no error is shown on the updates screen.
	 *
	 * @return array The decoded JSON data, or an empty array.
	 */
	public static function get_updates() {
		$cached = get_transient( self::TRANSIENT );

		if ( false !== $cached ) {
			return is_array( $cached ) ? $cached : array();
		}

		$server = self::get_server_url();

		if ( '' === $server ) {
			return array();
		}

		$response = wp_remote_get(
			$server . '/updates.json',
			array(
				'timeout' => 15,
			)
		);

		if ( is_wp_error( $response ) ) {
			return array();
		}

		if ( 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return array();
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $data ) ) {
			return array();
		}

		set_transient( self::TRANSIENT, $data, self::CACHE_HOURS * HOUR_IN_SECONDS );

		return $data;
	}

	/**
	 * Inject theme updates from the server into the update transient.
	 *
	 * Only offers an update when the server lists a newer version than
	 * the installed one, and never overrides an update already offered
	 * from elsewhere.
	 *
	 * @param object $transient The update_themes site transient.
	 * @return object The update_themes site transient.
	 */
	public static function check_themes( $transient ) {
		if ( ! is_object( $transient ) ) {
			return $transient;
		}

		$updates = self::get_updates();

		if ( empty( $updates['themes'] ) || ! is_array( $updates['themes'] ) ) {
			return $transient;
		}

		if ( ! isset( $transient->response ) || ! is_array( $transient->response ) ) {
			$transient->response = array();
		}

		foreach ( wp_get_themes() as $stylesheet => $theme ) {
			// An update is already offered from elsewhere; leave it alone.
			if ( isset( $transient->response[ $stylesheet ] ) ) {
				continue;
			}

			if ( ! isset( $updates['themes'][ $stylesheet ] ) ) {
				continue;
			}

			$remote = $updates['themes'][ $stylesheet ];

			if ( empty( $remote['version'] ) || empty( $remote['package'] ) ) {
				continue;
			}

			if ( ! version_compare( $remote['version'], $theme->get( 'Version' ), '>' ) ) {
				continue;
			}

			$transient->response[ $stylesheet ] = array(
				'theme'       => $stylesheet,
				'new_version' => $remote['version'],
				'url'         => isset( $remote['url'] ) ? $remote['url'] : '',
				'package'     => $remote['package'],
			);
		}

		return $transient;
	}

	/**
	 * Inject plugin updates from the server into the update transient.
	 *
	 * Only offers an update when the server lists a newer version than
	 * the installed one, and never overrides an update already offered
	 * from elsewhere.
	 *
	 * @param object $transient The update_plugins site transient.
	 * @return object The update_plugins site transient.
	 */
	public static function check_plugins( $transient ) {
		if ( ! is_object( $transient ) ) {
			return $transient;
		}

		$updates = self::get_updates();

		if ( empty( $updates['plugins'] ) || ! is_array( $updates['plugins'] ) ) {
			return $transient;
		}

		if ( ! isset( $transient->response ) || ! is_array( $transient->response ) ) {
			$transient->response = array();
		}

		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		foreach ( get_plugins() as $plugin_file => $plugin_data ) {
			// An update is already offered from elsewhere; leave it alone.
			if ( isset( $transient->response[ $plugin_file ] ) ) {
				continue;
			}

			$slug = dirname( $plugin_file );

			if ( '.' === $slug ) {
				$slug = basename( $plugin_file, '.php' );
			}

			if ( ! isset( $updates['plugins'][ $slug ] ) ) {
				continue;
			}

			$remote = $updates['plugins'][ $slug ];

			if ( empty( $remote['version'] ) || empty( $remote['package'] ) ) {
				continue;
			}

			if ( ! version_compare( $remote['version'], $plugin_data['Version'], '>' ) ) {
				continue;
			}

			$transient->response[ $plugin_file ] = (object) array(
				'slug'         => $slug,
				'plugin'       => $plugin_file,
				'new_version'  => $remote['version'],
				'url'          => isset( $remote['url'] ) ? $remote['url'] : '',
				'package'      => $remote['package'],
				'requires'     => isset( $remote['requires'] ) ? $remote['requires'] : '',
				'tested'       => isset( $remote['tested'] ) ? $remote['tested'] : '',
				'requires_php' => isset( $remote['requires_php'] ) ? $remote['requires_php'] : '',
			);
		}

		return $transient;
	}

	/**
	 * Rename the unzipped update folder to match the theme or plugin slug.
	 *
	 * Downloaded zips often unzip to a folder like `slug-1.2.0` instead of
	 * `slug`. Without this fix the update would install into the wrong
	 * directory. Only folders that start with the expected slug followed
	 * by a dash are renamed; anything else is left alone.
	 *
	 * @param string $source        The unzipped source folder.
	 * @param string $remote_source The remote source folder.
	 * @param object $upgrader      The upgrader instance.
	 * @param array  $hook_extra    Extra data about the install.
	 * @return string|WP_Error The corrected source folder, or an error.
	 */
	public static function fix_source_folder( $source, $remote_source, $upgrader, $hook_extra ) {
		$expected = '';

		if ( ! empty( $hook_extra['theme'] ) ) {
			$expected = sanitize_key( $hook_extra['theme'] );
		} elseif ( ! empty( $hook_extra['plugin'] ) ) {
			$slug = dirname( $hook_extra['plugin'] );

			if ( '.' === $slug ) {
				$slug = basename( $hook_extra['plugin'], '.php' );
			}

			$expected = sanitize_key( $slug );
		}

		if ( '' === $expected ) {
			return $source;
		}

		$folder = basename( untrailingslashit( $source ) );

		if ( $folder === $expected ) {
			return $source;
		}

		if ( 0 !== strpos( $folder, $expected . '-' ) ) {
			return $source;
		}

		$new_source = trailingslashit( dirname( untrailingslashit( $source ) ) ) . $expected . '/';

		global $wp_filesystem;

		if ( is_object( $wp_filesystem ) && method_exists( $wp_filesystem, 'move' ) ) {
			if ( $wp_filesystem->move( $source, $new_source, true ) ) {
				return $new_source;
			}
		} elseif ( @rename( untrailingslashit( $source ), untrailingslashit( $new_source ) ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			return $new_source;
		}

		return new WP_Error(
			'backdrop_updater_rename_failed',
			__( 'Could not rename the update folder to match the theme or plugin slug.', 'backdrop-updater' )
		);
	}
}

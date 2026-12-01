<?php
/**
 * Backdrop Update Manager client.
 *
 * A small update client for custom themes and plugins that are not in the
 * ClassicPress Directory or any repository. Copy this file into your theme
 * or plugin and require it — it asks the Backdrop Update Manager manager on your
 * own site for the latest version and offers updates through the normal
 * Dashboard > Updates screen. There is no JSON file: the manager serves
 * each entry from its own admin screen.
 *
 * Adding it to a theme (functions.php):
 *
 *     require_once __DIR__ . '/inc/backdrop-update-manager-client.php';
 *
 * That is all: the client finds the theme's slug and version by itself.
 *
 * Adding it to a plugin (main plugin file):
 *
 *     require_once __DIR__ . '/backdrop-update-manager-client.php';
 *     backdrop_update_manager_client_init( array(
 *         'type'        => 'plugin',
 *         'slug'        => 'my-plugin',
 *         'version'     => '1.0.0',
 *         'plugin_file' => plugin_basename( __FILE__ ),
 *     ) );
 *
 * The manager URL is set with the BACKDROP_UPDATE_MANAGER_SERVER_URL constant
 * (define it before including this file), with the
 * `backdrop_update_manager_server_url` filter, or left at the default
 * https://uploads.luthemes.com. The manager answers at
 * `{manager}/?backdrop-update-manager-check=1&slug={slug}&type={type}`.
 *
 * @package   Backdrop Update Manager
 * @author    Benjamin Lu <benlumia007@gmail.com>
 * @copyright 2026. Benjamin Lu
 * @license   https://www.gnu.org/licenses/gpl-2.0.html
 * @link      https://github.com/techkodeninja/backdrop-update-manager
 */

// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'BACKDROP_UPDATE_MANAGER_CLIENT_VERSION' ) ) {
	define( 'BACKDROP_UPDATE_MANAGER_CLIENT_VERSION', '0.1.0' );
}

if ( ! class_exists( 'Backdrop_Update_Manager_Client' ) ) {

	/**
	 * Update client for one theme or plugin.
	 *
	 * Each theme or plugin that includes this file registers itself as a
	 * host. The client asks the update manager for each host's latest
	 * version and offers an update only when the manager lists a newer
	 * version than the installed one.
	 *
	 * @since  0.1.0
	 * @access public
	 */
	class Backdrop_Update_Manager_Client {

		/**
		 * Transient key for the cached manager data.
		 */
		const TRANSIENT = 'backdrop_update_manager_updates';

		/**
		 * How long the fetched data is cached, in hours.
		 */
		const CACHE_HOURS = 12;

		/**
		 * Default update manager URL, used when no URL is set.
		 */
		const DEFAULT_SERVER = 'https://uploads.luthemes.com';

		/**
		 * Registered hosts, keyed by "type:slug".
		 *
		 * @var array
		 */
		protected static $hosts = array();

		/**
		 * Whether the update hooks have been added.
		 *
		 * @var bool
		 */
		protected static $hooked = false;

		/**
		 * Register a theme or plugin as an update host.
		 *
		 * With no arguments, the client detects a theme from the path of
		 * the file that included it and reads the theme's slug and version
		 * itself. A plugin passes its slug and version instead:
		 *
		 *     backdrop_update_manager_client_init( array(
		 *         'type'        => 'plugin',
		 *         'slug'        => 'my-plugin',
		 *         'version'     => '1.0.0',
		 *         'plugin_file' => plugin_basename( __FILE__ ),
		 *     ) );
		 *
		 * @since  0.1.0
		 * @access public
		 * @param  array $args Host details. Accepts 'type', 'slug',
		 *                     'version', 'plugin_file', 'client_file'.
		 * @return bool True when the host was registered.
		 */
		public static function register( $args = array() ) {
			$args = wp_parse_args(
				$args,
				array(
					'type'        => '',
					'slug'        => '',
					'version'     => '',
					'plugin_file' => '',
					'client_file' => __FILE__,
				)
			);

			$type = $args['type'];
			$slug = sanitize_key( $args['slug'] );
			$version = $args['version'];

			if ( '' === $type ) {
				// Work out the type from where the client file lives.
				if ( self::path_is_under( $args['client_file'], self::plugin_dir() ) ) {
					$type = 'plugin';
				} else {
					$type = 'theme';
				}
			}

			if ( 'theme' === $type ) {
				if ( '' === $slug ) {
					$slug = self::detect_theme_slug( $args['client_file'] );
				}

				if ( '' === $slug ) {
					return false;
				}

				if ( '' === $version ) {
					$theme = wp_get_theme( $slug );
					$version = $theme->exists() ? $theme->get( 'Version' ) : '';
				}

				if ( '' === $version ) {
					return false;
				}

				$file = '';
			} else {
				if ( '' === $slug || '' === $version ) {
					return false;
				}

				$file = $args['plugin_file'];

				if ( '' === $file ) {
					$file = $slug . '/' . $slug . '.php';
				}
			}

			self::$hosts[ $type . ':' . $slug ] = array(
				'type'    => $type,
				'slug'    => $slug,
				'version' => $version,
				'file'    => $file,
			);

			self::maybe_hook();

			return true;
		}

		/**
		 * Get the update manager base URL.
		 *
		 * Set with the BACKDROP_UPDATE_MANAGER_SERVER_URL constant, with the
		 * `backdrop_update_manager_server_url` filter, or left at the default.
		 *
		 * @since  0.1.0
		 * @access public
		 * @return string The manager base URL without a trailing slash.
		 */
		public static function get_server_url() {
			$url = '';

			if ( defined( 'BACKDROP_UPDATE_MANAGER_SERVER_URL' ) ) {
				$url = BACKDROP_UPDATE_MANAGER_SERVER_URL;
			}

			$url = apply_filters( 'backdrop_update_manager_server_url', $url );
			$url = untrailingslashit( trim( (string) $url ) );

			if ( '' === $url ) {
				$url = self::DEFAULT_SERVER;
			}

			return $url;
		}

		/**
		 * Fetch the latest version for each registered host from the manager.
		 *
		 * Asks the manager endpoint once per host and caches the combined
		 * result in a transient for 12 hours. Fetch failures fail silently
		 * for that host, so no update is offered and no error is shown on
		 * the updates screen.
		 *
		 * @since  0.1.0
		 * @access public
		 * @return array Update data keyed by 'themes' and 'plugins'.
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

			$data = array(
				'themes'  => array(),
				'plugins' => array(),
			);

			foreach ( self::$hosts as $host ) {
				$url = add_query_arg(
					array(
						'backdrop-update-manager-check' => 1,
						'slug'                   => $host['slug'],
						'type'                   => $host['type'],
					),
					$server . '/'
				);

				$response = wp_remote_get(
					$url,
					array(
						'timeout' => 15,
					)
				);

				if ( is_wp_error( $response ) ) {
					continue;
				}

				if ( 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
					continue;
				}

				$entry = json_decode( wp_remote_retrieve_body( $response ), true );

				if ( ! is_array( $entry ) || empty( $entry['version'] ) || empty( $entry['package'] ) ) {
					continue;
				}

				$data[ $host['type'] . 's' ][ $host['slug'] ] = $entry;
			}

			set_transient( self::TRANSIENT, $data, self::CACHE_HOURS * HOUR_IN_SECONDS );

			return $data;
		}

		/**
		 * Clear the cached manager data and the update transients.
		 *
		 * Forces a fresh check on the next update screen visit. There is
		 * no settings page: run it from wp-cli with
		 * `wp eval 'Backdrop_Update_Manager_Client::clear_cache();'`.
		 *
		 * @since  0.1.0
		 * @access public
		 * @return void
		 */
		public static function clear_cache() {
			delete_transient( self::TRANSIENT );
			delete_site_transient( 'update_themes' );
			delete_site_transient( 'update_plugins' );
		}

		/**
		 * Inject theme updates from the manager into the update transient.
		 *
		 * Only offers an update when the manager lists a newer version than
		 * the installed one, and never overrides an update already offered
		 * from elsewhere.
		 *
		 * @since  0.1.0
		 * @access public
		 * @param  object $transient The update_themes site transient.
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

			foreach ( self::$hosts as $host ) {
				if ( 'theme' !== $host['type'] ) {
					continue;
				}

				$slug = $host['slug'];

				// An update is already offered from elsewhere; leave it alone.
				if ( isset( $transient->response[ $slug ] ) ) {
					continue;
				}

				if ( ! isset( $updates['themes'][ $slug ] ) ) {
					continue;
				}

				$remote = $updates['themes'][ $slug ];

				if ( empty( $remote['version'] ) || empty( $remote['package'] ) ) {
					continue;
				}

				if ( ! version_compare( $remote['version'], $host['version'], '>' ) ) {
					continue;
				}

				$transient->response[ $slug ] = array(
					'theme'       => $slug,
					'new_version' => $remote['version'],
					'url'         => isset( $remote['url'] ) ? $remote['url'] : '',
					'package'     => $remote['package'],
				);
			}

			return $transient;
		}

		/**
		 * Inject plugin updates from the manager into the update transient.
		 *
		 * Only offers an update when the manager lists a newer version than
		 * the installed one, and never overrides an update already offered
		 * from elsewhere.
		 *
		 * @since  0.1.0
		 * @access public
		 * @param  object $transient The update_plugins site transient.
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

			foreach ( self::$hosts as $host ) {
				if ( 'plugin' !== $host['type'] ) {
					continue;
				}

				$slug = $host['slug'];
				$file = $host['file'];

				// An update is already offered from elsewhere; leave it alone.
				if ( isset( $transient->response[ $file ] ) ) {
					continue;
				}

				if ( ! isset( $updates['plugins'][ $slug ] ) ) {
					continue;
				}

				$remote = $updates['plugins'][ $slug ];

				if ( empty( $remote['version'] ) || empty( $remote['package'] ) ) {
					continue;
				}

				if ( ! version_compare( $remote['version'], $host['version'], '>' ) ) {
					continue;
				}

				$transient->response[ $file ] = (object) array(
					'slug'         => $slug,
					'plugin'       => $file,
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
		 * @since  0.1.0
		 * @access public
		 * @param  string $source        The unzipped source folder.
		 * @param  string $remote_source The remote source folder.
		 * @param  object $upgrader      The upgrader instance.
		 * @param  array  $hook_extra    Extra data about the install.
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
				'backdrop_update_manager_rename_failed',
				__( 'Could not rename the update folder to match the theme or plugin slug.', 'backdrop-update-manager' )
			);
		}

		/**
		 * Add the update hooks, once.
		 *
		 * @since  0.1.0
		 * @access protected
		 * @return void
		 */
		protected static function maybe_hook() {
			if ( self::$hooked ) {
				return;
			}

			self::$hooked = true;

			add_filter( 'pre_set_site_transient_update_themes', array( __CLASS__, 'check_themes' ) );
			add_filter( 'pre_set_site_transient_update_plugins', array( __CLASS__, 'check_plugins' ) );
			add_filter( 'upgrader_source_selection', array( __CLASS__, 'fix_source_folder' ), 10, 4 );
		}

		/**
		 * Find the slug of the theme holding the given file.
		 *
		 * @since  0.1.0
		 * @access protected
		 * @param  string $file Path to a file inside a theme.
		 * @return string The theme slug, or ''.
		 */
		protected static function detect_theme_slug( $file ) {
			if ( ! function_exists( 'get_theme_root' ) ) {
				return '';
			}

			$root = trailingslashit( wp_normalize_path( get_theme_root() ) );
			$file = wp_normalize_path( $file );

			if ( 0 !== strpos( $file, $root ) ) {
				return '';
			}

			$rel   = substr( $file, strlen( $root ) );
			$parts = explode( '/', $rel );

			return isset( $parts[0] ) ? sanitize_key( $parts[0] ) : '';
		}

		/**
		 * Check whether a path sits under a directory.
		 *
		 * @since  0.1.0
		 * @access protected
		 * @param  string $file Path to check.
		 * @param  string $dir  Directory to check against.
		 * @return bool True when $file is under $dir.
		 */
		protected static function path_is_under( $file, $dir ) {
			$file = wp_normalize_path( $file );
			$dir  = trailingslashit( wp_normalize_path( $dir ) );

			return 0 === strpos( $file, $dir );
		}

		/**
		 * The plugins directory path.
		 *
		 * @since  0.1.0
		 * @access protected
		 * @return string The plugins directory path.
		 */
		protected static function plugin_dir() {
			if ( defined( 'WP_PLUGIN_DIR' ) ) {
				return WP_PLUGIN_DIR;
			}

			return WP_CONTENT_DIR . '/plugins';
		}
	}
}

if ( ! function_exists( 'backdrop_update_manager_client_init' ) ) {

	/**
	 * Register a theme or plugin with the update client.
	 *
	 * See Backdrop_Update_Manager_Client::register() for the arguments. With no
	 * arguments, the client detects a theme from the including file.
	 *
	 * @since  0.1.0
	 * @access public
	 * @param  array $args Host details.
	 * @return bool True when the host was registered.
	 */
	function backdrop_update_manager_client_init( $args = array() ) {
		return Backdrop_Update_Manager_Client::register( $args );
	}
}

// Auto-detect when included from a theme. Included from a plugin, this
// does nothing until the plugin calls backdrop_update_manager_client_init()
// with its slug and version.
backdrop_update_manager_client_init( array( 'client_file' => __FILE__ ) );

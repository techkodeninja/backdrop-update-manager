<?php
/**
 * Update manager: admin screen and update endpoint.
 *
 * This plugin is the update server. Each theme or plugin you want to
 * update gets one entry here (slug, type, version, download link). A
 * theme or plugin carrying the client file
 * (`client/backdrop-update-manager-client.php`) asks this plugin's endpoint
 * for its entry and offers the update on its own site.
 *
 * @package   Backdrop Update Manager
 * @author    Benjamin Lu <benlumia007@gmail.com>
 * @copyright 2026. Benjamin Lu
 * @license   https://www.gnu.org/licenses/gpl-2.0.html
 * @link      https://github.com/techkodeninja/backdrop-update-manager
 */

namespace BackdropUpdateManager\Manager;

use Backdrop\Contracts\Bootable;

// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manager component.
 *
 * @since  0.1.0
 * @access public
 */
class Component implements Bootable {

	/**
	 * Option key for the update entries.
	 */
	const OPTION = 'backdrop_update_manager_entries';

	/**
	 * Option key for the GitHub personal access token.
	 */
	const TOKEN_OPTION = 'backdrop_update_manager_github_token';

	/**
	 * Boots the class by running the `add_action()` calls.
	 *
	 * @since  0.1.0
	 * @access public
	 * @return void
	 */
	public function boot(): void {

		// Priority 10, after Backdrop Manager's own menu (priority 9),
		// so the parent menu exists first when this plugin nests under
		// it. When Backdrop Manager is not active, the priority does
		// not matter: this plugin registers its own top-level menu.
		add_action( 'admin_menu', array( $this, 'admin_menu' ), 10 );
		add_action( 'admin_post_backdrop_update_manager_save_entry', array( $this, 'save_entry' ) );
		add_action( 'admin_post_backdrop_update_manager_delete_entry', array( $this, 'delete_entry' ) );
		add_action( 'admin_post_backdrop_update_manager_save_token', array( $this, 'save_token' ) );
		add_action( 'wp_ajax_backdrop_update_manager_fetch_github', array( $this, 'fetch_github' ) );
		add_action( 'template_redirect', array( $this, 'endpoint' ) );
	}

	/**
	 * Add the manager page to the admin menu.
	 *
	 * When Backdrop Manager is active, the page nests under its menu.
	 * Otherwise this plugin keeps its own top-level "Update Manager"
	 * menu, so it works on its own. The page slug never changes either
	 * way, so every link to the manager page keeps working.
	 *
	 * @since  0.1.0
	 * @access public
	 * @return void
	 */
	public function admin_menu() {

		// Backdrop Manager is active: nest under its menu.
		if ( defined( 'BACKDROP_MANAGER_VERSION' ) ) {
			add_submenu_page(
				'backdrop-manager',
				__( 'Update Manager', 'backdrop-update-manager' ),
				__( 'Update Manager', 'backdrop-update-manager' ),
				'manage_options',
				'backdrop-update-manager',
				array( $this, 'manager_page' )
			);

			return;
		}

		// No Backdrop Manager: our own top-level menu.
		add_menu_page(
			__( 'Update Manager', 'backdrop-update-manager' ),
			__( 'Update Manager', 'backdrop-update-manager' ),
			'manage_options',
			'backdrop-update-manager',
			array( $this, 'manager_page' ),
			'dashicons-update',
			58
		);
	}

	/**
	 * Get all update entries, keyed by "type:slug".
	 *
	 * @since  0.1.0
	 * @access public
	 * @return array The entries.
	 */
	public static function get_entries() {
		$entries = get_option( self::OPTION, array() );

		return is_array( $entries ) ? $entries : array();
	}

	/**
	 * Get one update entry.
	 *
	 * @since  0.1.0
	 * @access public
	 * @param  string $type  'theme' or 'plugin'.
	 * @param  string $slug  The theme or plugin slug.
	 * @return array|null The entry, or null when there is none.
	 */
	public static function get_entry( $type, $slug ) {
		$entries = self::get_entries();
		$key     = sanitize_key( $type ) . ':' . sanitize_key( $slug );

		return isset( $entries[ $key ] ) ? $entries[ $key ] : null;
	}

	/**
	 * Format an entry's last-checked time for the Entries list.
	 *
	 * @since  0.1.0
	 * @access public
	 * @param  array $entry The entry.
	 * @return string The time in the site timezone, or "Never".
	 */
	public static function format_last_checked( $entry ) {
		if ( empty( $entry['last_checked'] ) ) {
			return __( 'Never', 'backdrop-update-manager' );
		}

		// date_i18n() does not shift a Unix timestamp into the site
		// timezone on ClassicPress, so convert it here.
		$time = new \DateTimeImmutable( '@' . (int) $entry['last_checked'] );
		$time = $time->setTimezone( wp_timezone() );

		return $time->format( get_option( 'date_format', 'F j, Y' ) . ' ' . get_option( 'time_format', 'g:i a' ) );
	}

	/**
	 * The public endpoint the client file calls.
	 *
	 * GET {site}/?backdrop-update-manager-check=1&slug={slug}&type={type}
	 * returns the entry as JSON, or a 404 with an empty object when
	 * there is no entry for that slug.
	 *
	 * @since  0.1.0
	 * @access public
	 * @return void
	 */
	public function endpoint() {
		if ( ! isset( $_GET['backdrop-update-manager-check'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}

		$type = isset( $_GET['type'] ) ? sanitize_key( wp_unslash( $_GET['type'] ) ) : 'theme'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$slug = isset( $_GET['slug'] ) ? sanitize_key( wp_unslash( $_GET['slug'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$entry = ( '' !== $slug ) ? self::get_entry( $type, $slug ) : null;

		if ( null === $entry ) {
			wp_send_json( array(), 404 );
		}

		// Record when this entry was last checked, so the Entries list
		// can show whether a theme or plugin is phoning home. At most
		// one write an hour per entry.
		$entries = self::get_entries();
		$key     = $type . ':' . $slug;

		if ( isset( $entries[ $key ] ) && ( empty( $entries[ $key ]['last_checked'] ) || (int) $entries[ $key ]['last_checked'] < time() - HOUR_IN_SECONDS ) ) {
			$entries[ $key ]['last_checked'] = time();
			update_option( self::OPTION, $entries );
		}

		// Older entries may still carry a "tested" value; it is no
		// longer served.
		unset( $entry['tested'] );

		// The last-checked time is for the Entries list, not the client.
		unset( $entry['last_checked'] );

		wp_send_json( $entry );
	}

	/**
	 * AJAX handler: fetch release details from GitHub for the slug in
	 * the entry form, so the Update button can fill in the blanks.
	 *
	 * POSTs action=backdrop_update_manager_fetch_github with a nonce, a type
	 * (theme or plugin) and a repo typed as "owner/repo". Returns the
	 * release fields as JSON, plus a warning when the theme or plugin
	 * is already listed in the ClassicPress Directory.
	 *
	 * @since  0.1.0
	 * @access public
	 * @return void
	 */
	public function fetch_github() {
		check_ajax_referer( 'backdrop_update_manager_fetch_github' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'backdrop-update-manager' ) ) );
		}

		$type = isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : 'theme'; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$type = ( 'plugin' === $type ) ? 'plugin' : 'theme';

		$slug = isset( $_POST['slug'] ) ? sanitize_text_field( wp_unslash( $_POST['slug'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$slug = trim( preg_replace( '/[^A-Za-z0-9._\-\/]/', '', $slug ), '/' );

		if ( '' === $slug ) {
			wp_send_json_error( array( 'message' => __( 'Enter a slug first.', 'backdrop-update-manager' ) ) );
		}

		// The repo must be typed as "owner/repo" — check that before
		// the directory lookup, or a bare slug for a directory theme
		// would show the directory warning instead of this error.
		if ( false === strpos( $slug, '/' ) ) {
			wp_send_json_error( array( 'message' => __( 'Type the repo as owner/repo, like luthemes/amicable.', 'backdrop-update-manager' ) ) );
		}

		$directory = $this->check_directory( $type, $slug );
		$data      = $this->fetch_github_release( $type, $slug );

		if ( is_wp_error( $data ) ) {
			wp_send_json_error( array_merge( array( 'message' => $data->get_error_message() ), $directory ) );
		}

		wp_send_json_success( array_merge( $data, $directory ) );
	}

	/**
	 * Look up the latest GitHub release for a theme or plugin.
	 *
	 * The repo is typed as "owner/repo" — there is no default owner.
	 * Returns the fields the entry form needs: version
	 * (tag without a leading "v"), package (the first `.zip` release
	 * asset, or the tag zipball when there is none), details URL,
	 * and whatever the header file at that tag declares for name,
	 * requires, and requires PHP.
	 *
	 * @since  0.1.0
	 * @access public
	 * @param  string $type  'theme' or 'plugin'.
	 * @param  string $slug  The repo as "owner/repo".
	 * @return array|WP_Error The release fields, or an error.
	 */
	public function fetch_github_release( $type, $slug ) {
		if ( false === strpos( $slug, '/' ) ) {
			return new \WP_Error(
				'owner_repo_required',
				__( 'Type the repo as owner/repo, like luthemes/amicable.', 'backdrop-update-manager' )
			);
		}

		$parts = explode( '/', $slug, 2 );
		$owner = $parts[0];
		$repo  = $parts[1];

		if ( '' === $owner || '' === $repo ) {
			return new \WP_Error( 'invalid_repo', __( 'That slug does not look like a theme or plugin, or an owner/repo.', 'backdrop-update-manager' ) );
		}

		$headers = array(
			'Accept'     => 'application/vnd.github+json',
			'User-Agent' => 'Backdrop-Updater/0.1.0',
		);

		// A saved token raises GitHub's limit from 60 lookups an hour
		// to 5,000. It is only ever sent to api.github.com.
		$token = (string) get_option( self::TOKEN_OPTION, '' );

		if ( '' !== $token ) {
			$headers['Authorization'] = 'Bearer ' . $token;
		}

		$response = wp_remote_get(
			'https://api.github.com/repos/' . $owner . '/' . $repo . '/releases/latest',
			array(
				'timeout' => 15,
				'headers' => $headers,
			)
		);

		if ( is_wp_error( $response ) ) {
			return new \WP_Error( 'github_unreachable', __( 'GitHub could not be reached. Check the connection and try again.', 'backdrop-update-manager' ) );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );

		if ( 404 === $code ) {
			return new \WP_Error(
				'no_release',
				sprintf(
					/* translators: %s: owner/repo. */
					__( 'No release found for %s. Check the slug, or the repo may not have any releases yet.', 'backdrop-update-manager' ),
					$owner . '/' . $repo
				)
			);
		}

		if ( 403 === $code ) {
			$reset = wp_remote_retrieve_header( $response, 'x-ratelimit-reset' );

			if ( '' !== $reset ) {
				// date_i18n() does not shift this timestamp into the
				// site timezone on ClassicPress, so convert it here.
				$reset_time = new \DateTimeImmutable( '@' . (int) $reset );
				$reset_time = $reset_time->setTimezone( wp_timezone() );

				return new \WP_Error(
					'github_rate_limit',
					sprintf(
						/* translators: %s: time the GitHub rate limit resets. */
						__( 'GitHub rate limit reached. Add a token below, or try again after %s.', 'backdrop-update-manager' ),
						$reset_time->format( get_option( 'time_format', 'g:i a' ) )
					)
				);
			}

			return new \WP_Error( 'github_rate_limit', __( 'GitHub rate limit reached. Add a token below, or try again later.', 'backdrop-update-manager' ) );
		}

		if ( 200 !== $code ) {
			return new \WP_Error(
				'github_error',
				sprintf(
					/* translators: %s: HTTP status code. */
					__( 'GitHub returned an error (HTTP %s). Try again.', 'backdrop-update-manager' ),
					$code
				)
			);
		}

		$release = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $release ) || empty( $release['tag_name'] ) ) {
			return new \WP_Error( 'github_error', __( 'GitHub returned a release without a version. Try again.', 'backdrop-update-manager' ) );
		}

		$tag     = $release['tag_name'];
		$version = ( 0 === strpos( $tag, 'v' ) ) ? substr( $tag, 1 ) : $tag;

		$package = 'https://github.com/' . $owner . '/' . $repo . '/archive/refs/tags/' . rawurlencode( $tag ) . '.zip';

		if ( ! empty( $release['assets'] ) && is_array( $release['assets'] ) ) {
			foreach ( $release['assets'] as $asset ) {
				if ( ! empty( $asset['name'] ) && '.zip' === strtolower( substr( $asset['name'], -4 ) ) && ! empty( $asset['browser_download_url'] ) ) {
					$package = $asset['browser_download_url'];
					break;
				}
			}
		}

		$data = array(
			'name'         => '',
			'version'      => $version,
			'package'      => $package,
			'url'          => isset( $release['html_url'] ) ? $release['html_url'] : '',
			'requires'     => '',
			'requires_php' => '',
		);

		// The header file at the release tag declares the name and
		// compatibility fields: style.css for a theme, {slug}.php for
		// a plugin. A theme always has style.css at its root; a
		// plugin always has its main .php file there. When the file
		// the selected type needs is missing, the repo is either the
		// other kind or neither — say so instead of saving a bad entry.
		$header_file = ( 'plugin' === $type ) ? $repo . '.php' : 'style.css';
		$header      = wp_remote_get(
			'https://raw.githubusercontent.com/' . $owner . '/' . $repo . '/' . rawurlencode( $tag ) . '/' . $header_file,
			array(
				'timeout' => 15,
				'headers' => array(
					'User-Agent' => 'Backdrop-Updater/0.1.0',
				),
			)
		);

		if ( is_wp_error( $header ) || 200 !== (int) wp_remote_retrieve_response_code( $header ) ) {
			$other_file = ( 'plugin' === $type ) ? 'style.css' : $repo . '.php';
			$other      = wp_remote_get(
				'https://raw.githubusercontent.com/' . $owner . '/' . $repo . '/' . rawurlencode( $tag ) . '/' . $other_file,
				array(
					'timeout' => 15,
					'headers' => array(
						'User-Agent' => 'Backdrop-Updater/0.1.0',
					),
				)
			);

			if ( ! is_wp_error( $other ) && 200 === (int) wp_remote_retrieve_response_code( $other ) ) {
				return new \WP_Error(
					'wrong_type',
					sprintf(
						/* translators: 1: the kind the repo looks like, 2: the kind picked, 3: the kind to pick. */
						__( 'This looks like a %1$s, not a %2$s. Change the Type to %3$s and try again.', 'backdrop-update-manager' ),
						( 'plugin' === $type ) ? __( 'theme', 'backdrop-update-manager' ) : __( 'plugin', 'backdrop-update-manager' ),
						( 'plugin' === $type ) ? __( 'plugin', 'backdrop-update-manager' ) : __( 'theme', 'backdrop-update-manager' ),
						( 'plugin' === $type ) ? __( 'Theme', 'backdrop-update-manager' ) : __( 'Plugin', 'backdrop-update-manager' )
					)
				);
			}

			return new \WP_Error(
				'not_theme_or_plugin',
				sprintf(
					/* translators: 1: first file looked for, 2: second file looked for, 3: owner/repo, 4: tag. */
					__( 'No %1$s or %2$s found in %3$s at %4$s. This repo does not look like a theme or a plugin.', 'backdrop-update-manager' ),
					$header_file,
					$other_file,
					$owner . '/' . $repo,
					$tag
				)
			);
		}

		$body = wp_remote_retrieve_body( $header );

		// The display name: "Theme Name:" in style.css, "Plugin
		// Name:" in the plugin's main file.
		$name_header = ( 'plugin' === $type ) ? 'Plugin Name' : 'Theme Name';

		if ( preg_match( '/^[ \t\/*#@]*' . $name_header . ':[ \t]*([^\r\n]+)/mi', $body, $matches ) ) {
			$data['name'] = trim( $matches[1] );
		}

		// "Requires CP:" is the ClassicPress version; fall back to
		// "Requires at least:" (the WordPress version) only when a
		// theme or plugin does not declare one.
		if ( preg_match( '/^[ \t\/*#@]*Requires CP:[ \t]*([^\r\n]+)/mi', $body, $matches ) ) {
			$data['requires'] = trim( $matches[1] );
		} elseif ( preg_match( '/^[ \t\/*#@]*Requires at least:[ \t]*([^\r\n]+)/mi', $body, $matches ) ) {
			$data['requires'] = trim( $matches[1] );
		}

		if ( preg_match( '/^[ \t\/*#@]*Requires PHP:[ \t]*([^\r\n]+)/mi', $body, $matches ) ) {
			$data['requires_php'] = trim( $matches[1] );
		}

		return $data;
	}

	/**
	 * Check whether a theme or plugin is already in the ClassicPress
	 * Directory. The directory lists themes and plugins as posts, so
	 * a lookup by slug returns the entry when one exists.
	 *
	 * @since  0.1.0
	 * @access public
	 * @param  string $type  'theme' or 'plugin'.
	 * @param  string $slug  The slug, or "owner/repo".
	 * @return array  `in_directory` plus the directory name, version
	 *                and message when the item was found.
	 */
	public function check_directory( $type, $slug ) {
		// An "owner/repo" slug is checked by its repo name.
		if ( false !== strpos( $slug, '/' ) ) {
			$slug = substr( $slug, strrpos( $slug, '/' ) + 1 );
		}

		$post_type = ( 'plugin' === $type ) ? 'plugins' : 'themes';
		$url       = 'https://directory.classicpress.net/wp-json/wp/v2/' . $post_type . '?slug=' . rawurlencode( $slug );

		$response = wp_remote_get( $url, array( 'timeout' => 10 ) );

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return array( 'in_directory' => false );
		}

		$items = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $items ) || empty( $items ) ) {
			return array( 'in_directory' => false );
		}

		$item    = $items[0];
		$kind    = ( 'plugin' === $type ) ? __( 'plugin', 'backdrop-update-manager' ) : __( 'theme', 'backdrop-update-manager' );
		$version = isset( $item['meta']['current_version'] ) ? $item['meta']['current_version'] : '';

		$message = sprintf(
			/* translators: 1: theme or plugin, 2: version in parentheses, e.g. " (version 0.2.8)". */
			__( 'Warning: this %1$s is already in the ClassicPress Directory%2$s. It gets updates from the directory, so you may not need an entry here.', 'backdrop-update-manager' ),
			$kind,
			( '' !== $version ) ? sprintf( __( ' (version %s)', 'backdrop-update-manager' ), $version ) : ''
		);

		return array(
			'in_directory'      => true,
			'directory_name'    => isset( $item['title']['rendered'] ) ? wp_strip_all_tags( $item['title']['rendered'] ) : '',
			'directory_version' => $version,
			'directory_url'     => 'https://directory.classicpress.net/' . $post_type . '/' . rawurlencode( $slug ),
			'directory_message' => $message,
		);
	}

	/**
	 * Save (add or update) one entry from the manager form.
	 *
	 * @since  0.1.0
	 * @access public
	 * @return void
	 */
	public function save_entry() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'backdrop-update-manager' ) );
		}

		check_admin_referer( 'backdrop_update_manager_save_entry' );

		$type = isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : 'theme';
		$type = ( 'plugin' === $type ) ? 'plugin' : 'theme';

		$repo_input = isset( $_POST['slug'] ) ? trim( preg_replace( '/[^A-Za-z0-9._\-\/]/', '', wp_unslash( $_POST['slug'] ) ), '/' ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		// The repo is saved as typed ("owner/repo") so Refresh can look
		// it up again; the slug is the repo name only — that is the slug
		// the theme or plugin asks the endpoint for.
		if ( false !== strpos( $repo_input, '/' ) ) {
			$repo = $repo_input;
			$slug = substr( $repo_input, strrpos( $repo_input, '/' ) + 1 );
		} else {
			$repo = '';
			$slug = $repo_input;
		}

		$slug = sanitize_key( $slug );

		if ( '' === $slug ) {
			wp_safe_redirect( add_query_arg( 'error', 'slug', admin_url( 'admin.php?page=backdrop-update-manager' ) ) );
			exit;
		}

		$entry = array(
			'type'         => $type,
			'slug'         => $slug,
			'repo'         => $repo,
			'name'         => isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '',
			'version'      => isset( $_POST['version'] ) ? sanitize_text_field( wp_unslash( $_POST['version'] ) ) : '',
			'package'      => isset( $_POST['package'] ) ? esc_url_raw( trim( wp_unslash( $_POST['package'] ) ) ) : '',
			'url'          => isset( $_POST['url'] ) ? esc_url_raw( trim( wp_unslash( $_POST['url'] ) ) ) : '',
			'requires'     => isset( $_POST['requires'] ) ? sanitize_text_field( wp_unslash( $_POST['requires'] ) ) : '',
			'requires_php' => isset( $_POST['requires_php'] ) ? sanitize_text_field( wp_unslash( $_POST['requires_php'] ) ) : '',
		);

		$entries = self::get_entries();
		$key     = $type . ':' . $slug;

		// Keep the last-checked time from the saved entry, so editing
		// an entry does not reset it.
		if ( isset( $entries[ $key ]['last_checked'] ) ) {
			$entry['last_checked'] = (int) $entries[ $key ]['last_checked'];
		}

		$entries[ $key ] = $entry;
		update_option( self::OPTION, $entries );

		wp_safe_redirect( add_query_arg( 'saved', '1', admin_url( 'admin.php?page=backdrop-update-manager' ) ) );
		exit;
	}

	/**
	 * Delete one entry from the manager list.
	 *
	 * @since  0.1.0
	 * @access public
	 * @return void
	 */
	public function delete_entry() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'backdrop-update-manager' ) );
		}

		check_admin_referer( 'backdrop_update_manager_delete_entry' );

		$type = isset( $_GET['type'] ) ? sanitize_key( wp_unslash( $_GET['type'] ) ) : 'theme'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$slug = isset( $_GET['slug'] ) ? sanitize_key( wp_unslash( $_GET['slug'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( '' !== $slug ) {
			$entries = self::get_entries();
			unset( $entries[ $type . ':' . $slug ] );
			update_option( self::OPTION, $entries );
		}

		wp_safe_redirect( add_query_arg( 'deleted', '1', admin_url( 'admin.php?page=backdrop-update-manager' ) ) );
		exit;
	}

	/**
	 * Save the GitHub token from the manager page.
	 *
	 * The token is never shown back on the page. Saving an empty
	 * field removes the saved token.
	 *
	 * @since  0.1.0
	 * @access public
	 * @return void
	 */
	public function save_token() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'backdrop-update-manager' ) );
		}

		check_admin_referer( 'backdrop_update_manager_save_token' );

		$token = isset( $_POST['github_token'] ) ? sanitize_text_field( wp_unslash( $_POST['github_token'] ) ) : '';
		$token = trim( $token );

		if ( '' === $token ) {
			delete_option( self::TOKEN_OPTION );
			$arg = 'cleared';
		} else {
			update_option( self::TOKEN_OPTION, $token );
			$arg = 'saved';
		}

		wp_safe_redirect( add_query_arg( 'token', $arg, admin_url( 'admin.php?page=backdrop-update-manager' ) ) );
		exit;
	}

	/**
	 * Render the manager page: the entries list and the add/edit form.
	 *
	 * @since  0.1.0
	 * @access public
	 * @return void
	 */
	public function manager_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$entries   = self::get_entries();
		$has_token = '' !== (string) get_option( self::TOKEN_OPTION, '' );

		$editing = null;

		if ( isset( $_GET['edit'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			// Split first: sanitize_key() strips colons, so sanitizing
			// the whole "type:slug" value would join the two parts.
			$parts = explode( ':', wp_unslash( $_GET['edit'] ), 2 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

			if ( 2 === count( $parts ) ) {
				$editing = self::get_entry( sanitize_key( $parts[0] ), sanitize_key( $parts[1] ) );
			}
		}

		$form = $editing ? $editing : array(
			'type'         => 'theme',
			'slug'         => '',
			'name'         => '',
			'version'      => '',
			'package'      => '',
			'url'          => '',
			'requires'     => '',
			'requires_php' => '',
		);

		// On an existing entry, the repo field shows the repo the entry
		// came from, so Refresh can look it up again.
		if ( $editing && ! empty( $form['repo'] ) ) {
			$form['slug'] = $form['repo'];
		}
		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
			<p><?php esc_html_e( 'Each entry is one theme or plugin your sites can update. The client file inside a theme or plugin asks this site for its entry and offers the update when the version here is newer.', 'backdrop-update-manager' ); ?></p>
			<?php if ( isset( $_GET['saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Entry saved.', 'backdrop-update-manager' ); ?></p></div>
			<?php endif; ?>
			<?php if ( isset( $_GET['deleted'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Entry deleted.', 'backdrop-update-manager' ); ?></p></div>
			<?php endif; ?>
			<?php if ( isset( $_GET['error'] ) && 'slug' === $_GET['error'] ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-error is-dismissible"><p><?php esc_html_e( 'A slug is required.', 'backdrop-update-manager' ); ?></p></div>
			<?php endif; ?>
			<?php if ( isset( $_GET['token'] ) && 'saved' === $_GET['token'] ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Token saved.', 'backdrop-update-manager' ); ?></p></div>
			<?php endif; ?>
			<?php if ( isset( $_GET['token'] ) && 'cleared' === $_GET['token'] ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Token removed.', 'backdrop-update-manager' ); ?></p></div>
			<?php endif; ?>

			<h2><?php esc_html_e( 'Entries', 'backdrop-update-manager' ); ?></h2>
			<?php if ( empty( $entries ) ) : ?>
				<p><?php esc_html_e( 'No entries yet. Add one below.', 'backdrop-update-manager' ); ?></p>
			<?php else : ?>
				<table class="widefat striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Type', 'backdrop-update-manager' ); ?></th>
							<th><?php esc_html_e( 'Name', 'backdrop-update-manager' ); ?></th>
							<th><?php esc_html_e( 'Slug', 'backdrop-update-manager' ); ?></th>
							<th><?php esc_html_e( 'Version', 'backdrop-update-manager' ); ?></th>
							<th><?php esc_html_e( 'Last checked', 'backdrop-update-manager' ); ?></th>
							<th><?php esc_html_e( 'Package', 'backdrop-update-manager' ); ?></th>
							<th><?php esc_html_e( 'Actions', 'backdrop-update-manager' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $entries as $entry ) : ?>
							<tr>
								<td><?php echo esc_html( $entry['type'] ); ?></td>
								<td><?php echo esc_html( ! empty( $entry['name'] ) ? $entry['name'] : $entry['slug'] ); ?></td>
								<td><?php echo esc_html( $entry['slug'] ); ?></td>
								<td><?php echo esc_html( $entry['version'] ); ?></td>
								<td><?php echo esc_html( self::format_last_checked( $entry ) ); ?></td>
								<td><?php echo esc_html( $entry['package'] ); ?></td>
								<td>
									<a href="<?php echo esc_url( add_query_arg( 'edit', $entry['type'] . ':' . $entry['slug'], admin_url( 'admin.php?page=backdrop-update-manager' ) ) ); ?>"><?php esc_html_e( 'Edit', 'backdrop-update-manager' ); ?></a>
									|
									<a href="<?php echo esc_url( wp_nonce_url( add_query_arg( array( 'action' => 'backdrop_update_manager_delete_entry', 'type' => $entry['type'], 'slug' => $entry['slug'] ), admin_url( 'admin-post.php' ) ), 'backdrop_update_manager_delete_entry' ) ); ?>" onclick="return confirm('<?php echo esc_js( __( 'Delete this entry?', 'backdrop-update-manager' ) ); ?>');"><?php esc_html_e( 'Delete', 'backdrop-update-manager' ); ?></a>
									|
									<a href="<?php echo esc_url( add_query_arg( array( 'backdrop-update-manager-check' => 1, 'slug' => $entry['slug'], 'type' => $entry['type'] ), home_url( '/' ) ) ); ?>" target="_blank"><?php esc_html_e( 'View endpoint', 'backdrop-update-manager' ); ?></a>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>

			<h2><?php echo $editing ? esc_html__( 'Edit Entry', 'backdrop-update-manager' ) : esc_html__( 'Add Entry', 'backdrop-update-manager' ); ?></h2>
			<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
				<?php wp_nonce_field( 'backdrop_update_manager_save_entry' ); ?>
				<input type="hidden" name="action" value="backdrop_update_manager_save_entry">
				<input type="hidden" name="name" id="backdrop-update-manager-name" value="<?php echo esc_attr( isset( $form['name'] ) ? $form['name'] : '' ); ?>">
				<table class="form-table">
					<tr>
						<th scope="row"><label for="backdrop-update-manager-type"><?php esc_html_e( 'Type', 'backdrop-update-manager' ); ?></label></th>
						<td>
							<select name="type" id="backdrop-update-manager-type">
								<option value="theme"<?php selected( $form['type'], 'theme' ); ?>><?php esc_html_e( 'Theme', 'backdrop-update-manager' ); ?></option>
								<option value="plugin"<?php selected( $form['type'], 'plugin' ); ?>><?php esc_html_e( 'Plugin', 'backdrop-update-manager' ); ?></option>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="backdrop-update-manager-slug"><?php esc_html_e( 'GitHub repo', 'backdrop-update-manager' ); ?></label></th>
						<td><input type="text" name="slug" id="backdrop-update-manager-slug" value="<?php echo esc_attr( $form['slug'] ); ?>" class="regular-text" required>
						<button type="button" id="backdrop-update-manager-fetch-github" class="button"><?php echo $editing ? esc_html__( 'Refresh', 'backdrop-update-manager' ) : esc_html__( 'Update', 'backdrop-update-manager' ); ?></button>
						<button type="button" id="backdrop-update-manager-clear" class="button"><?php esc_html_e( 'Clear', 'backdrop-update-manager' ); ?></button>
						<?php if ( $editing ) : ?>
							<p class="description"><?php esc_html_e( 'Use Refresh to pull the name, version, package link, and details from the latest GitHub release and refresh the fields below.', 'backdrop-update-manager' ); ?></p>
						<?php else : ?>
							<p class="description"><?php esc_html_e( 'Fill in the repo as owner/repo, like luthemes/amicable, then use Update to pull the name, version, package link, and details from the latest GitHub release. Only blank fields are filled in.', 'backdrop-update-manager' ); ?></p>
						<?php endif; ?>
						<p id="backdrop-update-manager-fetch-error" style="display: none; color: #d63638; margin: 4px 0 0;"></p>
						<p id="backdrop-update-manager-directory-warning" style="display: none; color: #996800; margin: 4px 0 0;"></p></td>
					</tr>
					<tr class="backdrop-update-manager-extra">
						<th scope="row"><label for="backdrop-update-manager-version"><?php esc_html_e( 'Version', 'backdrop-update-manager' ); ?></label></th>
						<td><input type="text" name="version" id="backdrop-update-manager-version" value="<?php echo esc_attr( $form['version'] ); ?>" class="regular-text" required></td>
					</tr>
					<tr class="backdrop-update-manager-extra">
						<th scope="row"><label for="backdrop-update-manager-package"><?php esc_html_e( 'Package (zip URL)', 'backdrop-update-manager' ); ?></label></th>
						<td><input type="url" name="package" id="backdrop-update-manager-package" value="<?php echo esc_attr( $form['package'] ); ?>" class="large-text" required>
						<p class="description"><?php esc_html_e( 'Direct link to the zip file. Only version and package are required.', 'backdrop-update-manager' ); ?></p></td>
					</tr>
					<tr class="backdrop-update-manager-extra">
						<th scope="row"><label for="backdrop-update-manager-url"><?php esc_html_e( 'Details URL', 'backdrop-update-manager' ); ?></label></th>
						<td><input type="url" name="url" id="backdrop-update-manager-url" value="<?php echo esc_attr( $form['url'] ); ?>" class="large-text"></td>
					</tr>
					<tr class="backdrop-update-manager-extra">
						<th scope="row"><label for="backdrop-update-manager-requires"><?php esc_html_e( 'Requires (ClassicPress)', 'backdrop-update-manager' ); ?></label></th>
						<td><input type="text" name="requires" id="backdrop-update-manager-requires" value="<?php echo esc_attr( $form['requires'] ); ?>" class="regular-text"></td>
					</tr>
					<tr class="backdrop-update-manager-extra">
						<th scope="row"><label for="backdrop-update-manager-requires-php"><?php esc_html_e( 'Requires PHP', 'backdrop-update-manager' ); ?></label></th>
						<td><input type="text" name="requires_php" id="backdrop-update-manager-requires-php" value="<?php echo esc_attr( $form['requires_php'] ); ?>" class="regular-text"></td>
					</tr>
				</table>
				<div id="backdrop-update-manager-submit"><?php submit_button( $editing ? __( 'Update Entry', 'backdrop-update-manager' ) : __( 'Add Entry', 'backdrop-update-manager' ) ); ?></div>
			</form>
			<script>
			(function() {
				var button = document.getElementById( 'backdrop-update-manager-fetch-github' );

				if ( ! button ) {
					return;
				}

				var updateLabel = <?php echo wp_json_encode( $editing ? __( 'Refresh', 'backdrop-update-manager' ) : __( 'Update', 'backdrop-update-manager' ) ); ?>;

				var errorBox = document.getElementById( 'backdrop-update-manager-fetch-error' );
				var warningBox = document.getElementById( 'backdrop-update-manager-directory-warning' );

				function setWarning( message ) {
					warningBox.textContent = message || '';
					warningBox.style.display = message ? 'block' : 'none';
				}

				function setError( message ) {
					errorBox.textContent = message || '';
					errorBox.style.display = message ? 'block' : 'none';
				}
				var clearButton = document.getElementById( 'backdrop-update-manager-clear' );
				var submitWrap = document.getElementById( 'backdrop-update-manager-submit' );
				var isEditing = <?php echo $editing ? 'true' : 'false'; ?>;

				function showExtra( show ) {
					var rows = document.querySelectorAll( '.backdrop-update-manager-extra' );

					for ( var i = 0; i < rows.length; i++ ) {
						rows[ i ].style.display = show ? '' : 'none';
					}

					if ( submitWrap ) {
						submitWrap.style.display = show ? '' : 'none';
					}
				}

				if ( ! isEditing ) {
					showExtra( false );
				}
				var slugInput = document.getElementById( 'backdrop-update-manager-slug' );
				var typeSelect = document.getElementById( 'backdrop-update-manager-type' );
				var fields = {
					name: 'backdrop-update-manager-name',
					version: 'backdrop-update-manager-version',
					package: 'backdrop-update-manager-package',
					url: 'backdrop-update-manager-url',
					requires: 'backdrop-update-manager-requires',
					requires_php: 'backdrop-update-manager-requires-php'
				};

				button.addEventListener( 'click', function() {
					var slug = slugInput.value.trim();
					var type = typeSelect.value;
					var filled = false;

					setError( '' );
					setWarning( '' );

					if ( ! slug ) {
						errorBox.textContent = <?php echo wp_json_encode( __( 'Enter a slug first.', 'backdrop-update-manager' ) ); ?>;
						return;
					}

					button.disabled = true;
					button.textContent = <?php echo wp_json_encode( __( 'Fetching…', 'backdrop-update-manager' ) ); ?>;

					var body = new URLSearchParams();
					body.append( 'action', 'backdrop_update_manager_fetch_github' );
					body.append( '_ajax_nonce', <?php echo wp_json_encode( wp_create_nonce( 'backdrop_update_manager_fetch_github' ) ); ?> );
					body.append( 'type', type );
					body.append( 'slug', slug );

					fetch( ajaxurl, {
						method: 'POST',
						credentials: 'same-origin',
						body: body
					} )
					.then( function( response ) { return response.json(); } )
					.then( function( result ) {
						if ( result.data && result.data.in_directory ) {
							if ( result.data.directory_message ) {
								setWarning( result.data.directory_message );
							}

							return;
						}

						if ( ! result.success ) {
							setError( ( result.data && result.data.message ) ? result.data.message : <?php echo wp_json_encode( __( 'Could not fetch the release. Try again.', 'backdrop-update-manager' ) ); ?> );
							return;
						}

						showExtra( true );

						Object.keys( fields ).forEach( function( key ) {
							var input = document.getElementById( fields[ key ] );

							// On an existing entry, Refresh overwrites
							// the fields with the latest release; on a
							// new entry, Update only fills blank ones.
							if ( input && result.data[ key ] &&
								( isEditing || ! input.value.trim() ) &&
								input.value !== result.data[ key ] ) {
								input.value = result.data[ key ];
								filled = true;
							}
						} );
					} )
					.catch( function() {
						setError( <?php echo wp_json_encode( __( 'Could not reach the server. Try again.', 'backdrop-update-manager' ) ); ?> );
					} )
					.finally( function() {
						button.disabled = filled;
						button.textContent = updateLabel;
					} );
				} );

				if ( clearButton ) {
					clearButton.addEventListener( 'click', function() {
						typeSelect.value = 'theme';
						slugInput.value = '';

						Object.keys( fields ).forEach( function( key ) {
							var input = document.getElementById( fields[ key ] );

							if ( input ) {
								input.value = '';
							}
						} );

						setError( '' );
						setWarning( '' );
						button.disabled = false;

						if ( ! isEditing ) {
							showExtra( false );
						}
					} );
				}

				slugInput.addEventListener( 'input', function() {
					setWarning( '' );
					button.disabled = false;
				} );

				typeSelect.addEventListener( 'change', function() {
					button.disabled = false;
				} );
			})();
			</script>

			<h2><?php esc_html_e( 'GitHub Token', 'backdrop-update-manager' ); ?></h2>
			<p><?php esc_html_e( 'Optional. Without a token, GitHub allows 60 lookups an hour from this server; with a token, 5,000. The token is only sent to api.github.com, and it is never shown on this page.', 'backdrop-update-manager' ); ?></p>
			<?php if ( $has_token ) : ?>
				<p><?php esc_html_e( 'A token is saved.', 'backdrop-update-manager' ); ?></p>
			<?php endif; ?>
			<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
				<?php wp_nonce_field( 'backdrop_update_manager_save_token' ); ?>
				<input type="hidden" name="action" value="backdrop_update_manager_save_token">
				<table class="form-table">
					<tr>
						<th scope="row"><label for="backdrop-update-manager-github-token"><?php esc_html_e( 'Token', 'backdrop-update-manager' ); ?></label></th>
						<td><input type="password" name="github_token" id="backdrop-update-manager-github-token" value="" class="regular-text" autocomplete="off" placeholder="<?php echo $has_token ? esc_attr__( 'Saved — leave empty and save to remove it', 'backdrop-update-manager' ) : esc_attr__( 'Paste a GitHub personal access token', 'backdrop-update-manager' ); ?>">
						<p class="description"><?php printf( /* translators: %s: link to create a GitHub token. */ esc_html__( 'Create one at %s (classic token, no scopes needed for public repos). Saving an empty field removes the saved token.', 'backdrop-update-manager' ), '<a href="https://github.com/settings/tokens" target="_blank">github.com/settings/tokens</a>' ); ?></p></td>
					</tr>
				</table>
				<?php submit_button( __( 'Save Token', 'backdrop-update-manager' ) ); ?>
			</form>
		</div>
		<?php
	}
}

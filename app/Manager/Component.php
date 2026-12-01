<?php
/**
 * Update manager: admin screen and update endpoint.
 *
 * This plugin is the update server. Each theme or plugin you want to
 * update gets one entry here (slug, type, version, download link). A
 * theme or plugin carrying the client file
 * (`client/backdrop-updater-client.php`) asks this plugin's endpoint
 * for its entry and offers the update on its own site.
 *
 * @package   Backdrop Updater
 * @author    Benjamin Lu <benlumia007@gmail.com>
 * @copyright 2026. Benjamin Lu
 * @license   https://www.gnu.org/licenses/gpl-2.0.html
 * @link      https://github.com/techkodeninja/backdrop-updater
 */

namespace BackdropUpdater\Manager;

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
	const OPTION = 'backdrop_updater_entries';

	/**
	 * Boots the class by running the `add_action()` calls.
	 *
	 * @since  0.1.0
	 * @access public
	 * @return void
	 */
	public function boot(): void {
		add_action( 'admin_menu', array( $this, 'admin_menu' ) );
		add_action( 'admin_post_backdrop_updater_save_entry', array( $this, 'save_entry' ) );
		add_action( 'admin_post_backdrop_updater_delete_entry', array( $this, 'delete_entry' ) );
		add_action( 'wp_ajax_backdrop_updater_fetch_github', array( $this, 'fetch_github' ) );
		add_action( 'template_redirect', array( $this, 'endpoint' ) );
	}

	/**
	 * Add the manager page to the admin menu.
	 *
	 * @since  0.1.0
	 * @access public
	 * @return void
	 */
	public function admin_menu() {
		add_menu_page(
			__( 'Update Manager', 'backdrop-updater' ),
			__( 'Update Manager', 'backdrop-updater' ),
			'manage_options',
			'backdrop-updater',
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
	 * The public endpoint the client file calls.
	 *
	 * GET {site}/?backdrop-updater-check=1&slug={slug}&type={type}
	 * returns the entry as JSON, or a 404 with an empty object when
	 * there is no entry for that slug.
	 *
	 * @since  0.1.0
	 * @access public
	 * @return void
	 */
	public function endpoint() {
		if ( ! isset( $_GET['backdrop-updater-check'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}

		$type = isset( $_GET['type'] ) ? sanitize_key( wp_unslash( $_GET['type'] ) ) : 'theme'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$slug = isset( $_GET['slug'] ) ? sanitize_key( wp_unslash( $_GET['slug'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$entry = ( '' !== $slug ) ? self::get_entry( $type, $slug ) : null;

		if ( null === $entry ) {
			wp_send_json( array(), 404 );
		}

		wp_send_json( $entry );
	}

	/**
	 * AJAX handler: fetch release details from GitHub for the slug in
	 * the entry form, so the Update button can fill in the blanks.
	 *
	 * POSTs action=backdrop_updater_fetch_github with a nonce, a type
	 * (theme or plugin) and a slug. The slug may be a plain slug or
	 * an explicit "owner/repo". Returns the release fields as JSON.
	 *
	 * @since  0.1.0
	 * @access public
	 * @return void
	 */
	public function fetch_github() {
		check_ajax_referer( 'backdrop_updater_fetch_github' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'backdrop-updater' ) ) );
		}

		$type = isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : 'theme'; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$type = ( 'plugin' === $type ) ? 'plugin' : 'theme';

		$slug = isset( $_POST['slug'] ) ? sanitize_text_field( wp_unslash( $_POST['slug'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$slug = trim( preg_replace( '/[^A-Za-z0-9._\-\/]/', '', $slug ), '/' );

		if ( '' === $slug ) {
			wp_send_json_error( array( 'message' => __( 'Enter a slug first.', 'backdrop-updater' ) ) );
		}

		$data = $this->fetch_github_release( $type, $slug );

		if ( is_wp_error( $data ) ) {
			wp_send_json_error( array( 'message' => $data->get_error_message() ) );
		}

		wp_send_json_success( $data );
	}

	/**
	 * Look up the latest GitHub release for a theme or plugin slug.
	 *
	 * The slug may be a plain slug — themes are looked up under
	 * `luthemes/`, plugins under `techkodeninja/` — or an explicit
	 * "owner/repo". Returns the fields the entry form needs: version
	 * (tag without a leading "v"), package (the first `.zip` release
	 * asset, or the tag zipball when there is none), details URL,
	 * and whatever the header file at that tag declares for requires,
	 * tested, and requires PHP.
	 *
	 * @since  0.1.0
	 * @access public
	 * @param  string $type  'theme' or 'plugin'.
	 * @param  string $slug  The slug, or "owner/repo".
	 * @return array|WP_Error The release fields, or an error.
	 */
	public function fetch_github_release( $type, $slug ) {
		if ( false !== strpos( $slug, '/' ) ) {
			$parts = explode( '/', $slug, 2 );
			$owner = $parts[0];
			$repo  = $parts[1];
		} elseif ( 'plugin' === $type ) {
			$owner = 'techkodeninja';
			$repo  = $slug;
		} else {
			$owner = 'luthemes';
			$repo  = $slug;
		}

		if ( '' === $owner || '' === $repo ) {
			return new \WP_Error( 'invalid_repo', __( 'That slug does not look like a theme or plugin, or an owner/repo.', 'backdrop-updater' ) );
		}

		$response = wp_remote_get(
			'https://api.github.com/repos/' . $owner . '/' . $repo . '/releases/latest',
			array(
				'timeout' => 15,
				'headers' => array(
					'Accept'     => 'application/vnd.github+json',
					'User-Agent' => 'Backdrop-Updater/0.1.0',
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return new \WP_Error( 'github_unreachable', __( 'GitHub could not be reached. Check the connection and try again.', 'backdrop-updater' ) );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );

		if ( 404 === $code ) {
			return new \WP_Error(
				'no_release',
				sprintf(
					/* translators: %s: owner/repo. */
					__( 'No release found for %s. Check the slug, or the repo may not have any releases yet.', 'backdrop-updater' ),
					$owner . '/' . $repo
				)
			);
		}

		if ( 200 !== $code ) {
			return new \WP_Error(
				'github_error',
				sprintf(
					/* translators: %s: HTTP status code. */
					__( 'GitHub returned an error (HTTP %s). Try again.', 'backdrop-updater' ),
					$code
				)
			);
		}

		$release = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $release ) || empty( $release['tag_name'] ) ) {
			return new \WP_Error( 'github_error', __( 'GitHub returned a release without a version. Try again.', 'backdrop-updater' ) );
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
			'version'      => $version,
			'package'      => $package,
			'url'          => isset( $release['html_url'] ) ? $release['html_url'] : '',
			'requires'     => '',
			'tested'       => '',
			'requires_php' => '',
		);

		// The header file at the release tag declares the compatibility
		// fields: style.css for a theme, {slug}.php for a plugin. A
		// missing header is not an error — the release fields above
		// are still returned.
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

		if ( ! is_wp_error( $header ) && 200 === (int) wp_remote_retrieve_response_code( $header ) ) {
			$body = wp_remote_retrieve_body( $header );

			if ( preg_match( '/^[ \t\/*#@]*Requires at least:[ \t]*([^\r\n]+)/mi', $body, $matches ) ) {
				$data['requires'] = trim( $matches[1] );
			}

			if ( preg_match( '/^[ \t\/*#@]*Tested up to:[ \t]*([^\r\n]+)/mi', $body, $matches ) ) {
				$data['tested'] = trim( $matches[1] );
			}

			if ( preg_match( '/^[ \t\/*#@]*Requires PHP:[ \t]*([^\r\n]+)/mi', $body, $matches ) ) {
				$data['requires_php'] = trim( $matches[1] );
			}
		}

		return $data;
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
			wp_die( esc_html__( 'You do not have permission to do this.', 'backdrop-updater' ) );
		}

		check_admin_referer( 'backdrop_updater_save_entry' );

		$type = isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : 'theme';
		$type = ( 'plugin' === $type ) ? 'plugin' : 'theme';

		$slug = isset( $_POST['slug'] ) ? sanitize_key( wp_unslash( $_POST['slug'] ) ) : '';

		if ( '' === $slug ) {
			wp_safe_redirect( add_query_arg( 'error', 'slug', admin_url( 'admin.php?page=backdrop-updater' ) ) );
			exit;
		}

		$entry = array(
			'type'         => $type,
			'slug'         => $slug,
			'version'      => isset( $_POST['version'] ) ? sanitize_text_field( wp_unslash( $_POST['version'] ) ) : '',
			'package'      => isset( $_POST['package'] ) ? esc_url_raw( trim( wp_unslash( $_POST['package'] ) ) ) : '',
			'url'          => isset( $_POST['url'] ) ? esc_url_raw( trim( wp_unslash( $_POST['url'] ) ) ) : '',
			'requires'     => isset( $_POST['requires'] ) ? sanitize_text_field( wp_unslash( $_POST['requires'] ) ) : '',
			'tested'       => isset( $_POST['tested'] ) ? sanitize_text_field( wp_unslash( $_POST['tested'] ) ) : '',
			'requires_php' => isset( $_POST['requires_php'] ) ? sanitize_text_field( wp_unslash( $_POST['requires_php'] ) ) : '',
		);

		$entries                       = self::get_entries();
		$entries[ $type . ':' . $slug ] = $entry;
		update_option( self::OPTION, $entries );

		wp_safe_redirect( add_query_arg( 'saved', '1', admin_url( 'admin.php?page=backdrop-updater' ) ) );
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
			wp_die( esc_html__( 'You do not have permission to do this.', 'backdrop-updater' ) );
		}

		check_admin_referer( 'backdrop_updater_delete_entry' );

		$type = isset( $_GET['type'] ) ? sanitize_key( wp_unslash( $_GET['type'] ) ) : 'theme'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$slug = isset( $_GET['slug'] ) ? sanitize_key( wp_unslash( $_GET['slug'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( '' !== $slug ) {
			$entries = self::get_entries();
			unset( $entries[ $type . ':' . $slug ] );
			update_option( self::OPTION, $entries );
		}

		wp_safe_redirect( add_query_arg( 'deleted', '1', admin_url( 'admin.php?page=backdrop-updater' ) ) );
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

		$entries = self::get_entries();

		$editing = null;

		if ( isset( $_GET['edit'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$parts = explode( ':', sanitize_key( wp_unslash( $_GET['edit'] ) ), 2 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

			if ( 2 === count( $parts ) ) {
				$editing = self::get_entry( $parts[0], $parts[1] );
			}
		}

		$form = $editing ? $editing : array(
			'type'         => 'theme',
			'slug'         => '',
			'version'      => '',
			'package'      => '',
			'url'          => '',
			'requires'     => '',
			'tested'       => '',
			'requires_php' => '',
		);
		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
			<p><?php esc_html_e( 'Each entry is one theme or plugin your sites can update. The client file inside a theme or plugin asks this site for its entry and offers the update when the version here is newer.', 'backdrop-updater' ); ?></p>
			<?php if ( isset( $_GET['saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Entry saved.', 'backdrop-updater' ); ?></p></div>
			<?php endif; ?>
			<?php if ( isset( $_GET['deleted'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Entry deleted.', 'backdrop-updater' ); ?></p></div>
			<?php endif; ?>
			<?php if ( isset( $_GET['error'] ) && 'slug' === $_GET['error'] ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-error is-dismissible"><p><?php esc_html_e( 'A slug is required.', 'backdrop-updater' ); ?></p></div>
			<?php endif; ?>

			<h2><?php esc_html_e( 'Entries', 'backdrop-updater' ); ?></h2>
			<?php if ( empty( $entries ) ) : ?>
				<p><?php esc_html_e( 'No entries yet. Add one below.', 'backdrop-updater' ); ?></p>
			<?php else : ?>
				<table class="widefat striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Type', 'backdrop-updater' ); ?></th>
							<th><?php esc_html_e( 'Slug', 'backdrop-updater' ); ?></th>
							<th><?php esc_html_e( 'Version', 'backdrop-updater' ); ?></th>
							<th><?php esc_html_e( 'Package', 'backdrop-updater' ); ?></th>
							<th><?php esc_html_e( 'Actions', 'backdrop-updater' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $entries as $entry ) : ?>
							<tr>
								<td><?php echo esc_html( $entry['type'] ); ?></td>
								<td><?php echo esc_html( $entry['slug'] ); ?></td>
								<td><?php echo esc_html( $entry['version'] ); ?></td>
								<td><?php echo esc_html( $entry['package'] ); ?></td>
								<td>
									<a href="<?php echo esc_url( add_query_arg( 'edit', $entry['type'] . ':' . $entry['slug'], admin_url( 'admin.php?page=backdrop-updater' ) ) ); ?>"><?php esc_html_e( 'Edit', 'backdrop-updater' ); ?></a>
									|
									<a href="<?php echo esc_url( wp_nonce_url( add_query_arg( array( 'action' => 'backdrop_updater_delete_entry', 'type' => $entry['type'], 'slug' => $entry['slug'] ), admin_url( 'admin-post.php' ) ), 'backdrop_updater_delete_entry' ) ); ?>" onclick="return confirm('<?php echo esc_js( __( 'Delete this entry?', 'backdrop-updater' ) ); ?>');"><?php esc_html_e( 'Delete', 'backdrop-updater' ); ?></a>
									|
									<a href="<?php echo esc_url( add_query_arg( array( 'backdrop-updater-check' => 1, 'slug' => $entry['slug'], 'type' => $entry['type'] ), home_url( '/' ) ) ); ?>" target="_blank"><?php esc_html_e( 'View endpoint', 'backdrop-updater' ); ?></a>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>

			<h2><?php echo $editing ? esc_html__( 'Edit Entry', 'backdrop-updater' ) : esc_html__( 'Add Entry', 'backdrop-updater' ); ?></h2>
			<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
				<?php wp_nonce_field( 'backdrop_updater_save_entry' ); ?>
				<input type="hidden" name="action" value="backdrop_updater_save_entry">
				<table class="form-table">
					<tr>
						<th scope="row"><label for="backdrop-updater-type"><?php esc_html_e( 'Type', 'backdrop-updater' ); ?></label></th>
						<td>
							<select name="type" id="backdrop-updater-type">
								<option value="theme"<?php selected( $form['type'], 'theme' ); ?>><?php esc_html_e( 'Theme', 'backdrop-updater' ); ?></option>
								<option value="plugin"<?php selected( $form['type'], 'plugin' ); ?>><?php esc_html_e( 'Plugin', 'backdrop-updater' ); ?></option>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="backdrop-updater-slug"><?php esc_html_e( 'Slug', 'backdrop-updater' ); ?></label></th>
						<td><input type="text" name="slug" id="backdrop-updater-slug" value="<?php echo esc_attr( $form['slug'] ); ?>" class="regular-text" required>
						<button type="button" id="backdrop-updater-fetch-github" class="button"><?php esc_html_e( 'Update', 'backdrop-updater' ); ?></button>
						<span id="backdrop-updater-fetch-error" style="color: #d63638; margin-left: 8px;"></span>
						<p class="description"><?php esc_html_e( 'Fill in the slug, then use Update to pull the version, package link, and details from the latest GitHub release. Only blank fields are filled in.', 'backdrop-updater' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><label for="backdrop-updater-version"><?php esc_html_e( 'Version', 'backdrop-updater' ); ?></label></th>
						<td><input type="text" name="version" id="backdrop-updater-version" value="<?php echo esc_attr( $form['version'] ); ?>" class="regular-text" required></td>
					</tr>
					<tr>
						<th scope="row"><label for="backdrop-updater-package"><?php esc_html_e( 'Package (zip URL)', 'backdrop-updater' ); ?></label></th>
						<td><input type="url" name="package" id="backdrop-updater-package" value="<?php echo esc_attr( $form['package'] ); ?>" class="large-text" required>
						<p class="description"><?php esc_html_e( 'Direct link to the zip file. Only version and package are required.', 'backdrop-updater' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><label for="backdrop-updater-url"><?php esc_html_e( 'Details URL', 'backdrop-updater' ); ?></label></th>
						<td><input type="url" name="url" id="backdrop-updater-url" value="<?php echo esc_attr( $form['url'] ); ?>" class="large-text"></td>
					</tr>
					<tr>
						<th scope="row"><label for="backdrop-updater-requires"><?php esc_html_e( 'Requires (ClassicPress)', 'backdrop-updater' ); ?></label></th>
						<td><input type="text" name="requires" id="backdrop-updater-requires" value="<?php echo esc_attr( $form['requires'] ); ?>" class="regular-text"></td>
					</tr>
					<tr>
						<th scope="row"><label for="backdrop-updater-tested"><?php esc_html_e( 'Tested up to', 'backdrop-updater' ); ?></label></th>
						<td><input type="text" name="tested" id="backdrop-updater-tested" value="<?php echo esc_attr( $form['tested'] ); ?>" class="regular-text"></td>
					</tr>
					<tr>
						<th scope="row"><label for="backdrop-updater-requires-php"><?php esc_html_e( 'Requires PHP', 'backdrop-updater' ); ?></label></th>
						<td><input type="text" name="requires_php" id="backdrop-updater-requires-php" value="<?php echo esc_attr( $form['requires_php'] ); ?>" class="regular-text"></td>
					</tr>
				</table>
				<?php submit_button( $editing ? __( 'Update Entry', 'backdrop-updater' ) : __( 'Add Entry', 'backdrop-updater' ) ); ?>
			</form>
			<script>
			(function() {
				var button = document.getElementById( 'backdrop-updater-fetch-github' );

				if ( ! button ) {
					return;
				}

				var errorBox = document.getElementById( 'backdrop-updater-fetch-error' );
				var fields = {
					version: 'backdrop-updater-version',
					package: 'backdrop-updater-package',
					url: 'backdrop-updater-url',
					requires: 'backdrop-updater-requires',
					tested: 'backdrop-updater-tested',
					requires_php: 'backdrop-updater-requires-php'
				};

				button.addEventListener( 'click', function() {
					var slug = document.getElementById( 'backdrop-updater-slug' ).value.trim();
					var type = document.getElementById( 'backdrop-updater-type' ).value;

					errorBox.textContent = '';

					if ( ! slug ) {
						errorBox.textContent = <?php echo wp_json_encode( __( 'Enter a slug first.', 'backdrop-updater' ) ); ?>;
						return;
					}

					button.disabled = true;
					button.textContent = <?php echo wp_json_encode( __( 'Fetching…', 'backdrop-updater' ) ); ?>;

					var body = new URLSearchParams();
					body.append( 'action', 'backdrop_updater_fetch_github' );
					body.append( '_ajax_nonce', <?php echo wp_json_encode( wp_create_nonce( 'backdrop_updater_fetch_github' ) ); ?> );
					body.append( 'type', type );
					body.append( 'slug', slug );

					fetch( ajaxurl, {
						method: 'POST',
						credentials: 'same-origin',
						body: body
					} )
					.then( function( response ) { return response.json(); } )
					.then( function( result ) {
						if ( ! result.success ) {
							errorBox.textContent = ( result.data && result.data.message ) ? result.data.message : <?php echo wp_json_encode( __( 'Could not fetch the release. Try again.', 'backdrop-updater' ) ); ?>;
							return;
						}

						Object.keys( fields ).forEach( function( key ) {
							var input = document.getElementById( fields[ key ] );

							if ( input && ! input.value.trim() && result.data[ key ] ) {
								input.value = result.data[ key ];
							}
						} );
					} )
					.catch( function() {
						errorBox.textContent = <?php echo wp_json_encode( __( 'Could not reach the server. Try again.', 'backdrop-updater' ) ); ?>;
					} )
					.finally( function() {
						button.disabled = false;
						button.textContent = <?php echo wp_json_encode( __( 'Update', 'backdrop-updater' ) ); ?>;
					} );
				} );
			})();
			</script>
		</div>
		<?php
	}
}

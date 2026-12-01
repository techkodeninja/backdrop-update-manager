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
						<td><input type="text" name="slug" id="backdrop-updater-slug" value="<?php echo esc_attr( $form['slug'] ); ?>" class="regular-text" required></td>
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
		</div>
		<?php
	}
}

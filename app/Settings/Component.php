<?php
/**
 * Admin settings page for Backdrop Updater.
 *
 * @package   Backdrop Updater
 * @author    Benjamin Lu <benlumia007@gmail.com>
 * @copyright 2026. Benjamin Lu
 * @license   https://www.gnu.org/licenses/gpl-2.0.html
 * @link      https://github.com/techkodeninja/backdrop-updater
 */

namespace BackdropUpdater\Settings;

use Backdrop\Contracts\Bootable;
use BackdropUpdater\Updater\Component as UpdaterComponent;

// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings component.
 *
 * @since  0.1.0
 * @access public
 */
class Component implements Bootable {

	/**
	 * Boots the class by running the `add_action()` and `add_filter()` calls.
	 *
	 * @since  0.1.0
	 * @access public
	 * @return void
	 */
	public function boot(): void {
		add_action( 'admin_menu', array( $this, 'admin_menu' ) );
		add_action( 'admin_init', array( $this, 'admin_init' ) );
		add_action( 'admin_notices', array( $this, 'server_notice' ) );
		add_action( 'admin_post_backdrop_updater_check_now', array( $this, 'check_now' ) );
	}

	/**
	 * Add the settings page under Settings.
	 *
	 * @since  0.1.0
	 * @access public
	 * @return void
	 */
	public function admin_menu() {
		add_options_page(
			__( 'Backdrop Updater', 'backdrop-updater' ),
			__( 'Backdrop Updater', 'backdrop-updater' ),
			'manage_options',
			'backdrop-updater',
			array( $this, 'settings_page' )
		);
	}

	/**
	 * Register the server URL setting.
	 *
	 * @since  0.1.0
	 * @access public
	 * @return void
	 */
	public function admin_init() {
		register_setting(
			'backdrop_updater',
			'backdrop_updater_server_url',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_server_url' ),
				'default'           => '',
			)
		);

		add_settings_section(
			'backdrop_updater_server',
			__( 'Update Server', 'backdrop-updater' ),
			array( $this, 'server_section_callback' ),
			'backdrop-updater'
		);

		add_settings_field(
			'backdrop_updater_server_url',
			__( 'Server URL', 'backdrop-updater' ),
			array( $this, 'server_url_field_callback' ),
			'backdrop-updater',
			'backdrop_updater_server'
		);
	}

	/**
	 * Sanitize the server URL.
	 *
	 * @since  0.1.0
	 * @access public
	 * @param string $url The submitted URL.
	 * @return string The cleaned URL without a trailing slash, or ''.
	 */
	public function sanitize_server_url( $url ) {
		$url = trim( $url );

		if ( '' === $url ) {
			return '';
		}

		return esc_url_raw( untrailingslashit( $url ) );
	}

	/**
	 * Output the settings section description.
	 *
	 * @since  0.1.0
	 * @access public
	 * @return void
	 */
	public function server_section_callback() {
		echo '<p>' . esc_html__( 'Enter the base URL of your update server. The plugin fetches updates.json from this server to check for new versions of your custom themes and plugins.', 'backdrop-updater' ) . '</p>';
	}

	/**
	 * Output the server URL field.
	 *
	 * @since  0.1.0
	 * @access public
	 * @return void
	 */
	public function server_url_field_callback() {
		$url = get_option( 'backdrop_updater_server_url', '' );
		?>
		<input type="url" name="backdrop_updater_server_url" id="backdrop_updater_server_url" value="<?php echo esc_attr( $url ); ?>" class="regular-text" placeholder="https://updates.example.com">
		<p class="description"><?php esc_html_e( 'The plugin fetches {server}/updates.json from this address.', 'backdrop-updater' ); ?></p>
		<?php
	}

	/**
	 * Render the settings page.
	 *
	 * @since  0.1.0
	 * @access public
	 * @return void
	 */
	public function settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
			<?php if ( isset( $_GET['checked'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Update cache cleared. The next update check will fetch fresh data from your server.', 'backdrop-updater' ); ?></p></div>
			<?php endif; ?>
			<form action="options.php" method="post">
				<?php
				settings_fields( 'backdrop_updater' );
				do_settings_sections( 'backdrop-updater' );
				submit_button( __( 'Save Settings', 'backdrop-updater' ) );
				?>
			</form>
			<hr>
			<h2><?php esc_html_e( 'Check for Updates', 'backdrop-updater' ); ?></h2>
			<p><?php esc_html_e( 'Clear the cached update data and check your server again right away.', 'backdrop-updater' ); ?></p>
			<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
				<?php wp_nonce_field( 'backdrop_updater_check_now' ); ?>
				<input type="hidden" name="action" value="backdrop_updater_check_now">
				<?php submit_button( __( 'Check for updates now', 'backdrop-updater' ), 'secondary', 'submit', false ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Show an admin notice until a server URL is set.
	 *
	 * @since  0.1.0
	 * @access public
	 * @return void
	 */
	public function server_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( '' !== UpdaterComponent::get_server_url() ) {
			return;
		}

		$url = admin_url( 'options-general.php?page=backdrop-updater' );

		printf(
			'<div class="notice notice-warning is-dismissible"><p>%s</p></div>',
			sprintf(
				/* translators: %s: link to the Backdrop Updater settings page. */
				__( 'Backdrop Updater has no update server set yet. <a href="%s">Set your server URL</a> to start receiving updates for your custom themes and plugins.', 'backdrop-updater' ),
				esc_url( $url )
			)
		);
	}

	/**
	 * Handle the "Check for updates now" button.
	 *
	 * Clears the cached JSON data and the core update transients, then
	 * redirects back to the settings page.
	 *
	 * @since  0.1.0
	 * @access public
	 * @return void
	 */
	public function check_now() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'backdrop-updater' ) );
		}

		check_admin_referer( 'backdrop_updater_check_now' );

		delete_transient( UpdaterComponent::TRANSIENT );
		delete_site_transient( 'update_themes' );
		delete_site_transient( 'update_plugins' );

		wp_safe_redirect( add_query_arg( 'checked', '1', admin_url( 'options-general.php?page=backdrop-updater' ) ) );
		exit;
	}
}

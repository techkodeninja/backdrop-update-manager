<?php
/**
 * Plugin Name:       Backdrop Updater
 * Plugin URI:        https://github.com/techkodeninja/backdrop-updater
 * Description:       Updates custom themes and plugins that are not in the ClassicPress Directory or any repository, from a JSON file on your own server.
 * Version:           0.1.0
 * Requires at least: 1.0
 * Requires PHP:      7.4
 * Author:            Benjamin Lu
 * Author URI:        https://luthemes.com/
 * License:           GPL-2.0+
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       backdrop-updater
 * Domain Path:       /languages
 *
 * @package Backdrop_Updater
 */

// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'BACKDROP_UPDATER_VERSION', '0.1.0' );
define( 'BACKDROP_UPDATER_FILE', __FILE__ );
define( 'BACKDROP_UPDATER_DIR', plugin_dir_path( __FILE__ ) );
define( 'BACKDROP_UPDATER_URL', plugin_dir_url( __FILE__ ) );

require_once BACKDROP_UPDATER_DIR . 'includes/class-updater.php';
require_once BACKDROP_UPDATER_DIR . 'includes/settings.php';

/**
 * Load the plugin text domain.
 */
function backdrop_updater_load_textdomain() {
	load_plugin_textdomain( 'backdrop-updater', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
}
add_action( 'plugins_loaded', 'backdrop_updater_load_textdomain' );
add_action( 'plugins_loaded', array( 'Backdrop_Updater', 'init' ) );

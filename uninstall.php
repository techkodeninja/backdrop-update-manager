<?php
/**
 * Uninstall Backdrop Updater.
 *
 * @package Backdrop_Updater
 */

// If uninstall is not called from ClassicPress, exit.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'backdrop_updater_entries' );
delete_option( 'backdrop_updater_server_url' );
delete_transient( 'backdrop_updater_updates' );

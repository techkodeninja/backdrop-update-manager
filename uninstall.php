<?php
/**
 * Uninstall Backdrop Update Manager.
 *
 * @package Backdrop_Update_Manager
 */

// If uninstall is not called from ClassicPress, exit.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'backdrop_update_manager_entries' );
delete_option( 'backdrop_update_manager_github_token' );
delete_transient( 'backdrop_update_manager_updates' );

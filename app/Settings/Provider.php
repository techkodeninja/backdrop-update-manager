<?php
/**
 * Updater service provider.
 *
 * @package   Backdrop Updater
 * @author    Benjamin Lu <benlumia007@gmail.com>
 * @copyright 2026. Benjamin Lu
 * @license   https://www.gnu.org/licenses/gpl-2.0.html
 * @link      https://github.com/techkodeninja/backdrop-updater
 */

namespace BackdropUpdater\Settings;

use Backdrop\Core\ServiceProvider;

/**
 * Settings provider.
 *
 * @since  0.1.0
 * @access public
 */
class Provider extends ServiceProvider {

	/**
	 * Binds the settings component to the container.
	 *
	 * @since  0.1.0
	 * @access public
	 * @return void
	 */
	public function register(): void {
		$this->app->singleton( 'backdrop-updater/settings', Component::class );
	}

	/**
	 * Boots the settings component.
	 *
	 * @since  0.1.0
	 * @access public
	 * @return void
	 */
	public function boot(): void {
		$this->app->resolve( 'backdrop-updater/settings' )->boot();
	}
}

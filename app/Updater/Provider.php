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

namespace BackdropUpdater\Updater;

use Backdrop\Core\ServiceProvider;

/**
 * Updater provider.
 *
 * @since  0.1.0
 * @access public
 */
class Provider extends ServiceProvider {

	/**
	 * Binds the updater to the container.
	 *
	 * @since  0.1.0
	 * @access public
	 * @return void
	 */
	public function register(): void {
		$this->app->singleton( 'backdrop-updater/updater', Component::class );
	}

	/**
	 * Boots the updater.
	 *
	 * @since  0.1.0
	 * @access public
	 * @return void
	 */
	public function boot(): void {
		$this->app->resolve( 'backdrop-updater/updater' )->boot();
	}
}

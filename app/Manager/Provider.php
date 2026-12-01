<?php
/**
 * Manager service provider.
 *
 * @package   Backdrop Update Manager
 * @author    Benjamin Lu <benlumia007@gmail.com>
 * @copyright 2026. Benjamin Lu
 * @license   https://www.gnu.org/licenses/gpl-2.0.html
 * @link      https://github.com/techkodeninja/backdrop-update-manager
 */

namespace BackdropUpdateManager\Manager;

use Backdrop\Core\ServiceProvider;

/**
 * Manager provider.
 *
 * @since  0.1.0
 * @access public
 */
class Provider extends ServiceProvider {

	/**
	 * Binds the manager to the container.
	 *
	 * @since  0.1.0
	 * @access public
	 * @return void
	 */
	public function register(): void {
		$this->app->singleton( 'backdrop-update-manager/manager', Component::class );
	}

	/**
	 * Boots the manager.
	 *
	 * @since  0.1.0
	 * @access public
	 * @return void
	 */
	public function boot(): void {
		$this->app->resolve( 'backdrop-update-manager/manager' )->boot();
	}
}

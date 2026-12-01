=== Backdrop Updater ===
Contributors:      techkodeninja
Tags:              updates, themes, plugins, classicpress
Requires at least: 1.0
Tested up to:      2.7
Requires PHP:      7.4
Stable tag:        0.1.0
License:           GPLv2 or later
License URI:       https://www.gnu.org/licenses/gpl-2.0.html

Update manager for custom themes and plugins that are not in the ClassicPress Directory or any repository. Themes and plugins carry a small client file that checks this plugin for updates.

== Description ==

Backdrop Updater gives your custom themes and plugins an update channel of their own. If a theme or plugin is not in the ClassicPress Directory or any repository, it normally never gets update notices at all. This plugin is the update server: you add one entry per theme or plugin on its admin screen, and each theme or plugin carries a small client file that asks this plugin for its latest version. When a newer version is listed, the update appears on the theme or plugin's own site, on the Dashboard > Updates screen and on the Themes and Plugins screens, ready to install with one click. It runs on the Backdrop framework 2.0, bundled with the plugin and shared with the active theme when one is present.

How it works:

1. Install and activate this plugin on your own site. That site is the update manager.
2. Go to Update Manager in the admin menu and add an entry for each theme or plugin: slug, type, version, and the download link to the zip.
3. Copy the client file (`client/backdrop-updater-client.php`) into the theme or plugin and require it (see below). The client asks this plugin for its entry.
4. When the version in the entry is newer than the installed version, the update is offered on the site running the theme or plugin.

There is no file to edit by hand and no JSON file: entries are managed on the admin screen, and the client checks the endpoint this plugin serves at `{site}/?backdrop-updater-check=1&slug={slug}&type={type}`.

The client checks at most once every 12 hours and caches the answer. If the manager cannot be reached, nothing breaks: no update is offered and no error is shown. Updates already offered from elsewhere are never overridden. Downloaded zips that unzip to a folder like `slug-1.2.0` are renamed to the theme or plugin slug automatically, so the update installs into the right directory.

== Installation ==

Install the manager on your own site:

1. Upload the `backdrop-updater` folder to your `/wp-content/plugins/` directory.
2. Activate the plugin through the Plugins screen.
3. Go to Update Manager in the admin menu and add an entry for each theme or plugin you want to update.

== Frequently Asked Questions ==

= How do I add the client to a theme? =

Copy `client/backdrop-updater-client.php` into your theme (for example, into an `inc/` folder) and require it from `functions.php`:

require_once __DIR__ . '/inc/backdrop-updater-client.php';

That is all. The client finds the theme's slug and version by itself, and checks the manager for a newer version.

= How do I add the client to a plugin? =

Copy `client/backdrop-updater-client.php` into your plugin and require it from the main plugin file, then register the plugin with its slug and version:

require_once __DIR__ . '/backdrop-updater-client.php';
backdrop_updater_client_init( array(
    'type'        => 'plugin',
    'slug'        => 'my-plugin',
    'version'     => '1.0.0',
    'plugin_file' => plugin_basename( __FILE__ ),
) );

The `plugin_file` value is optional when the main plugin file is named after its folder (the usual layout); pass it when the file name differs.

= Where does the client look for updates? =

The manager URL is set with the `BACKDROP_UPDATER_SERVER_URL` constant (define it before including the client file), with the `backdrop_updater_server_url` filter, or left at the default `https://uploads.luthemes.com`.

define( 'BACKDROP_UPDATER_SERVER_URL', 'https://updates.example.com' );
require_once __DIR__ . '/inc/backdrop-updater-client.php';

= What does an entry need? =

A slug, a type (theme or plugin), a version, and a package URL pointing directly at a zip file containing the theme or plugin. The details URL, requires, tested, and requires PHP fields are optional. An update is offered only when the listed version is newer than the installed version.

= How does the Update button next to Slug work? =

Type the slug (or an owner/repo, like `luthemes/beyond-expectations`), pick the type, and press Update. It asks GitHub for the latest release and fills in any fields you left blank: the version, the package link to the release zip, the details link, and the requires, tested, and requires PHP values from the theme or plugin header. Anything you already typed is left alone. A plain slug looks up themes under `luthemes/` and plugins under `techkodeninja/`.

= How do I check the endpoint in a browser? =

On the Update Manager screen, use the "View endpoint" link next to an entry. It opens the endpoint URL, which should show the entry as JSON. If it shows an empty object, there is no entry for that slug.

= How do I force a fresh check? =

There is no settings page on the site running the theme or plugin, so clear the cache from wp-cli:

wp eval 'Backdrop_Updater_Client::clear_cache();'

That deletes the cached manager data and the update transients, so the next check fetches fresh data from the manager.

= What if the manager is down? =

Nothing breaks. The client fails silently: no update is offered and no error is shown on the updates screen. The next scheduled check will try again.

= Does this work for themes and plugins in the ClassicPress Directory? =

It is meant for themes and plugins that are NOT in the directory or any repository — those already get updates from the directory. If a directory theme also carries the client, the directory's update still wins: the client never overrides an update already offered from elsewhere.

== Changelog ==

= 0.1.0 =
* Initial release. Update manager with an admin screen and a client file for themes and plugins. Runs on the Backdrop framework 2.0.
* The entry form has an Update button next to Slug that fills in the blanks from the latest GitHub release.

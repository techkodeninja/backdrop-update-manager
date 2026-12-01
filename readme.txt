=== Backdrop Updater ===
Contributors:      techkodeninja
Tags:              updates, themes, plugins, classicpress
Requires at least: 1.0
Tested up to:      2.7
Requires PHP:      7.4
Stable tag:        0.1.0
License:           GPLv2 or later
License URI:       https://www.gnu.org/licenses/gpl-2.0.html

A small update client for custom themes and plugins that are not in the ClassicPress Directory or any repository. Copy one file into your theme or plugin and it checks a JSON file on your own server for updates.

== Description ==

Backdrop Updater gives your custom themes and plugins an update channel of their own. If a theme or plugin is not in the ClassicPress Directory or any repository, it normally never gets update notices at all. This client checks a JSON file on your own server and offers updates for the themes and plugins listed there, using the same update screens you already know.

There is no plugin to install and no settings page. The client is a single file, `client/backdrop-updater-client.php`, that lives inside your theme or plugin. It runs on plain ClassicPress APIs only — no framework, no Composer, nothing else to install.

How it works:

1. Copy the client file into your theme or plugin and require it (see below).
2. Put an `updates.json` file on your update server listing your themes and plugins with their latest versions and download links.
3. When a newer version is listed, the update appears on the Dashboard > Updates screen and on the Themes and Plugins screens, ready to install with one click.

The JSON file is fetched at most once every 12 hours and cached. If the server cannot be reached, nothing breaks: no update is offered and no error is shown. Updates already offered from elsewhere are never overridden. Downloaded zips that unzip to a folder like `slug-1.2.0` are renamed to the theme or plugin slug automatically, so the update installs into the right directory.

The update server URL is set with the `BACKDROP_UPDATER_SERVER_URL` constant, with the `backdrop_updater_server_url` filter, or left at the default `https://uploads.luthemes.com`.

== Adding the client to a theme ==

Copy `client/backdrop-updater-client.php` into your theme (for example, into an `inc/` folder) and require it from `functions.php`:

require_once __DIR__ . '/inc/backdrop-updater-client.php';

That is all. The client finds the theme's slug and version by itself, and checks the update server for a newer version.

To use a different update server, define the URL before the require:

define( 'BACKDROP_UPDATER_SERVER_URL', 'https://updates.example.com' );
require_once __DIR__ . '/inc/backdrop-updater-client.php';

== Adding the client to a plugin ==

Copy `client/backdrop-updater-client.php` into your plugin and require it from the main plugin file, then register the plugin with its slug and version:

require_once __DIR__ . '/backdrop-updater-client.php';
backdrop_updater_client_init( array(
    'type'        => 'plugin',
    'slug'        => 'my-plugin',
    'version'     => '1.0.0',
    'plugin_file' => plugin_basename( __FILE__ ),
) );

The `plugin_file` value is optional when the main plugin file is named after its folder (the usual layout); pass it when the file name differs.

== Frequently Asked Questions ==

= What does the updates.json file look like? =

The file lives at `{server}/updates.json` and lists the themes and plugins you want to update, keyed by slug:

{
    "themes": {
        "my-theme": {
            "version": "1.2.0",
            "package": "https://example.com/my-theme-1.2.0.zip",
            "url": "https://example.com/my-theme/",
            "requires": "1.0",
            "tested": "2.7",
            "requires_php": "7.4"
        }
    },
    "plugins": {
        "my-plugin": {
            "version": "1.0.0",
            "package": "https://example.com/my-plugin-1.0.0.zip",
            "url": "https://example.com/my-plugin/",
            "requires": "1.0",
            "tested": "2.7",
            "requires_php": "7.4"
        }
    }
}

Only `version` and `package` are required for each entry. An update is offered only when the listed version is newer than the installed version. The `package` URL must point directly at a zip file containing the theme or plugin.

= Do I have to write updates.json by hand? =

No. The `server/generate-updates.php` script in this repository writes it for you: put your theme zips in a `themes/` folder and your plugin zips in a `plugins/` folder next to it, run `php generate-updates.php`, and it reads the version out of each zip and writes `updates.json`. Any extra fields you added by hand are kept. Run it whenever you add a new zip, or put it on a cron.

= How do I force a fresh check? =

There is no settings page, so clear the cache from wp-cli:

wp eval 'Backdrop_Updater_Client::clear_cache();'

That deletes the cached JSON data and the update transients, so the next check fetches fresh data from your server.

= What if my server is down? =

Nothing breaks. The client fails silently: no update is offered and no error is shown on the updates screen. The next scheduled check will try again.

= Can I set the server URL in code instead of using the default? =

Yes. Define the `BACKDROP_UPDATER_SERVER_URL` constant before including the client file, or use the `backdrop_updater_server_url` filter:

add_filter( 'backdrop_updater_server_url', function() {
    return 'https://updates.example.com';
} );

A filtered URL takes the place of the constant and the default.

= Does this work for themes and plugins in the ClassicPress Directory? =

It is meant for themes and plugins that are NOT in the directory or any repository — those already get updates from the directory. If a directory theme also carries the client, the directory's update still wins: the client never overrides an update already offered from elsewhere.

== Changelog ==

= 0.1.0 =
* Initial release. A single update client file for custom themes and plugins: copy it into a theme or plugin and it checks a JSON file on your own server for updates.

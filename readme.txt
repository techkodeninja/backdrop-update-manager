=== Backdrop Updater ===
Contributors:      techkodeninja
Tags:              updates, themes, plugins, classicpress
Requires at least: 1.0
Tested up to:      2.7
Requires PHP:      7.4
Stable tag:        0.1.0
License:           GPLv2 or later
License URI:       https://www.gnu.org/licenses/gpl-2.0.html

Updates custom themes and plugins that are not in the ClassicPress Directory or any repository, from a JSON file on your own server.

== Description ==

Backdrop Updater gives your custom themes and plugins an update channel of their own. If a theme or plugin is not in the ClassicPress Directory or any repository, it normally never gets update notices at all. This plugin checks a JSON file on your own server and offers updates for the themes and plugins listed there, using the same update screens you already know. It runs on the Backdrop framework 2.0, bundled with the plugin and shared with the active theme when one is present.

How it works:

1. Set your update server URL on the settings page (Settings > Backdrop Updater).
2. Put an `updates.json` file on that server listing your themes and plugins with their latest versions and download links.
3. When a newer version is listed, the update appears on the Dashboard > Updates screen and on the Themes and Plugins screens, ready to install with one click.

The JSON file is fetched at most once every 12 hours and cached. If the server cannot be reached, nothing breaks: no update is offered and no error is shown. Updates already offered from elsewhere are never overridden. Downloaded zips that unzip to a folder like `slug-1.2.0` are renamed to the theme or plugin slug automatically, so the update installs into the right directory.

The server URL can also be set in code with the `backdrop_updater_server_url` filter, instead of on the settings page.

== Installation ==

1. Upload the `backdrop-updater` folder to your `/wp-content/plugins/` directory.
2. Activate the plugin through the Plugins screen.
3. Go to Settings > Backdrop Updater and enter your update server URL.
4. Put an `updates.json` file on that server (see the FAQ for the format).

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

On the settings page (Settings > Backdrop Updater), use the "Check for updates now" button. It clears the cached JSON data and the update transients, so the next check fetches fresh data from your server.

= What if my server is down? =

Nothing breaks. The plugin fails silently: no update is offered and no error is shown on the updates screen. The next scheduled check will try again.

= Can I set the server URL in code instead of on the settings page? =

Yes. Use the `backdrop_updater_server_url` filter:

add_filter( 'backdrop_updater_server_url', function() {
    return 'https://updates.example.com';
} );

A filtered URL takes the place of the saved setting.

== Changelog ==

= 0.1.0 =
* Initial release. Runs on the Backdrop framework 2.0.

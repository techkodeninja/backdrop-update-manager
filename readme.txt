=== Backdrop Update Manager ===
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

Backdrop Update Manager gives your custom themes and plugins an update channel of their own. If a theme or plugin is not in the ClassicPress Directory or any repository, it normally never gets update notices at all. This plugin is the update server: you add one entry per theme or plugin on its admin screen, and each theme or plugin carries a small client file that asks this plugin for its latest version. When a newer version is listed, the update appears on the theme or plugin's own site, on the Dashboard > Updates screen and on the Themes and Plugins screens, ready to install with one click. It runs on the Backdrop framework 2.0, bundled with the plugin and shared with the active theme when one is present.

How it works:

1. Install and activate this plugin on your own site. That site is the update manager.
2. Go to Update Manager in the admin menu and add an entry for each theme or plugin: slug, type, version, and the download link to the zip.
3. Copy the client file (`client/backdrop-update-manager-client.php`) into the theme or plugin and require it (see below). The client asks this plugin for its entry.
4. When the version in the entry is newer than the installed version, the update is offered on the site running the theme or plugin.

There is no file to edit by hand and no JSON file: entries are managed on the admin screen, and the client checks the endpoint this plugin serves at `{site}/?backdrop-update-manager-check=1&slug={slug}&type={type}`. Each check is recorded, and the Entries list shows when each entry was last checked.

The client checks at most once every 12 hours and caches the answer. If the manager cannot be reached, nothing breaks: no update is offered and no error is shown. Updates already offered from elsewhere are never overridden. Downloaded zips that unzip to a folder like `slug-1.2.0` are renamed to the theme or plugin slug automatically, so the update installs into the right directory.

== Installation ==

Install the manager on your own site:

1. Upload the `backdrop-update-manager` folder to your `/wp-content/plugins/` directory.
2. Activate the plugin through the Plugins screen.
3. Go to Update Manager in the admin menu and add an entry for each theme or plugin you want to update.

== Frequently Asked Questions ==

= How do I add the client to a theme? =

Copy `client/backdrop-update-manager-client.php` into your theme (for example, into an `inc/` folder) and require it from `functions.php`:

require_once __DIR__ . '/inc/backdrop-update-manager-client.php';

That is all. The client finds the theme's slug and version by itself, and checks the manager for a newer version.

= How do I add the client to a plugin? =

Copy `client/backdrop-update-manager-client.php` into your plugin and require it from the main plugin file, then register the plugin with its slug and version:

require_once __DIR__ . '/backdrop-update-manager-client.php';
backdrop_update_manager_client_init( array(
    'type'        => 'plugin',
    'slug'        => 'my-plugin',
    'version'     => '1.0.0',
    'plugin_file' => plugin_basename( __FILE__ ),
) );

The `plugin_file` value is optional when the main plugin file is named after its folder (the usual layout); pass it when the file name differs.

= Where does the client look for updates? =

The manager URL is set with the `BACKDROP_UPDATE_MANAGER_SERVER_URL` constant (define it before including the client file), with the `backdrop_update_manager_server_url` filter, or left at the default `https://updates.luthemes.com`.

define( 'BACKDROP_UPDATE_MANAGER_SERVER_URL', 'https://updates.example.com' );
require_once __DIR__ . '/inc/backdrop-update-manager-client.php';

= What does an entry need? =

A slug, a type (theme or plugin), a version, and a package URL pointing directly at a zip file containing the theme or plugin. The details URL, name, requires, and requires PHP fields are optional. An update is offered only when the listed version is newer than the installed version.

= How does the Update button next to Slug work? =

Type the repo as `owner/repo`, like `luthemes/beyond-expectations`, pick the type, and press Update. It asks GitHub for the latest release and fills in any fields you left blank: the name, the version, the package link to the release zip, the details link, and the requires and requires PHP values from the theme or plugin header. Anything you already typed is left alone. On an existing entry, the button reads Refresh and pulls the latest release over the saved fields instead of only filling in the blanks. The entry remembers the repo it came from, so Refresh looks it up again without retyping it. The entry is always saved under the plain slug — that is the slug the theme or plugin asks the endpoint for.

= How do I check the endpoint in a browser? =

On the Update Manager screen, use the "View endpoint" link next to an entry. It opens the endpoint URL, which should show the entry as JSON. If it shows an empty object, there is no entry for that slug.

= How do I force a fresh check? =

There is no settings page on the site running the theme or plugin, so clear the cache from wp-cli:

wp eval 'Backdrop_Update_Manager_Client::clear_cache();'

That deletes the cached manager data and the update transients, so the next check fetches fresh data from the manager.

= What if the manager is down? =

Nothing breaks. The client fails silently: no update is offered and no error is shown on the updates screen. The next scheduled check will try again.

= Does this work for themes and plugins in the ClassicPress Directory? =

It is meant for themes and plugins that are NOT in the directory or any repository — those already get updates from the directory. If a directory theme also carries the client, the directory's update still wins: the client never overrides an update already offered from elsewhere.

== Changelog ==

= 0.1.0 =
* Initial release. Update manager with an admin screen and a client file for themes and plugins. Runs on the Backdrop framework 2.0.
* The manager screen nests under Backdrop Manager when it is active, and keeps its own top-level "Update Manager" menu when it is not.
* The entry form has an Update button next to Slug that fills in the blanks from the latest GitHub release.
* The entry's name is pulled from the theme or plugin header and included when the entry is saved, and the form no longer asks for Tested up to.
* Update also checks the ClassicPress Directory and warns when the theme or plugin is already listed there; in that case only the warning is shown and the rest of the form stays hidden.
* A Clear button next to Update empties the form so you can start over.
* The Add Entry form shows only Type and Slug until you click Update; the directory warning and any error appear right under the slug help text. If the theme is already in the Directory, or no release is found, only the message is shown and the rest stays hidden.
* Once Update fills in the fields, the Update button is greyed out until you change the slug or type, or click Clear.
* A GitHub Token section on the manager page: paste a personal access token and Update sends it with the GitHub lookup, raising the limit from 60 lookups an hour to 5,000. The token is never shown back on the page, and saving an empty field removes it. A rate-limit error now says when the limit resets.
* Update checks the repo is the kind you picked: a theme must have style.css at its root, a plugin its main {slug}.php file. When the file is missing it checks the other kind and says which one the repo looks like; when neither is there it says the repo does not look like a theme or a plugin.

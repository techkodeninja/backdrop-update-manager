# Backdrop Update Manager

Update your custom ClassicPress themes and plugins from your own server — no directory listing, no repo required.

The plugin is the update server. Each theme or plugin you want to update gets one entry here (slug, version, download link). A theme or plugin carrying the small client file asks this site for its entry and offers the update when the version here is newer.

## How it works

- **Update Manager** (this plugin): an admin screen where you add one entry per theme or plugin, and an endpoint your sites call to check for updates. When Backdrop Manager is active, the screen nests under its menu; otherwise it keeps its own top-level "Update Manager" menu.
- **Client file** (`client/backdrop-update-manager-client.php`): one self-contained file a theme or plugin carries. It phones home, offers the update when a newer version exists, and installs it with the folder name fixed.

## Adding an entry

1. Pick the Type (Theme or Plugin) and fill in the Slug.
2. Type the repo as `owner/repo`, like `luthemes/amicable`, and click **Update** to pull the name, version, package link, and details from the latest GitHub release. On an existing entry, the button reads **Refresh** and pulls the latest release over the saved fields instead of only filling in the blanks. The entry remembers the repo it came from, so Refresh looks it up again without retyping it. The entry is always saved under the plain slug — that is the slug the theme or plugin asks the endpoint for.
3. Click **Add Entry** to save it.

Update only fills blank fields, and it checks that the repo is the kind you picked — a theme must have `style.css` at its root, a plugin its main `{slug}.php` file. If the theme or plugin is already in the ClassicPress Directory, you get a warning instead of the fields, since the directory already updates it.

## GitHub token

Without a token, GitHub allows 60 lookups an hour from this server; with a token, 5,000. Paste a personal access token (classic, no scopes needed for public repos) in the GitHub Token section at the bottom of the manager page. The token is only sent to `api.github.com` and is never shown back on the page.

## The update endpoint

`GET {site}/?backdrop-update-manager-check=1&slug={slug}&type={type}` returns the entry as JSON, or an empty object with a 404 when there is no entry for that slug. Each check is recorded, and the Entries list shows when each entry was last checked (or Never).

## Carrying the client in a theme

In `functions.php`:

```php
define( 'BACKDROP_UPDATE_MANAGER_SERVER_URL', 'https://updates.example.com' );
require_once __DIR__ . '/inc/backdrop-update-manager-client.php';
```

The server URL is optional — it defaults to `https://updates.luthemes.com`. The slug and version are detected from the theme automatically.

For a plugin, call `backdrop_update_manager_client_init( array( 'type' => 'plugin', 'slug' => 'my-plugin', 'version' => '1.0.0', 'plugin_file' => plugin_basename( __FILE__ ) ) );`.

## Changelog

See `readme.txt` for the full changelog. Current version: 0.1.0 (unreleased).

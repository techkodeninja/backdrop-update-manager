# Changelog

## 0.1.0 - 2026-12-01

- Initial release. Update manager with an admin screen and a client file for themes and plugins. Runs on the Backdrop framework 2.0.
- The manager screen nests under Backdrop Manager when it is active, and keeps its own top-level "Update Manager" menu when it is not.
- The entry form has an Update button next to GitHub repo that fills in the blanks from the latest GitHub release.
- The entry's name is pulled from the theme or plugin header and included when the entry is saved, and the form no longer asks for Tested up to.
- Update also checks the ClassicPress Directory and warns when the theme or plugin is already listed there; in that case only the warning is shown and the rest of the form stays hidden.
- A Clear button next to Update empties the form so you can start over.
- The Add Entry form shows only Type and Slug until you click Update; the directory warning and any error appear right under the slug help text. If the theme is already in the Directory, or no release is found, only the message is shown and the rest stays hidden.
- Once Update fills in the fields, the Update button is greyed out until you change the slug or type, or click Clear.
- A GitHub Token section on the manager page: paste a personal access token and Update sends it with the GitHub lookup, raising the limit from 60 lookups an hour to 5,000. The token is never shown back on the page, and saving an empty field removes it. A rate-limit error now says when the limit resets.
- Update checks the repo is the kind you picked: a theme must have style.css at its root, a plugin its main {slug}.php file. When the file is missing it checks the other kind and says which one the repo looks like; when neither is there it says the repo does not look like a theme or a plugin.
- On an existing entry, the button reads Refresh and pulls the latest release over the saved version, package link, and details; on a new entry, Update still only fills in the blanks.
- The entry now remembers the repo it came from, so Refresh on an existing entry looks up the same owner/repo instead of failing on the bare slug.
- The endpoint records when each entry was last checked, and the Entries list shows it in a Last checked column (Never until the first check). Editing an entry keeps its last-checked time.

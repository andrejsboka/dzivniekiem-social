# Maniem dzīvniekiem 🐾

A Latvian-language pet community built as a standalone WordPress plugin.

**Beta snapshot: 0.9.1.** This public repository is a versioned recovery copy of the plugin and a place for community suggestions. The live WordPress installation is the operational source of truth. Nothing in this repository is deployed automatically, and the snapshot may lag behind the live site.

## Install on a test WordPress site

Requires WordPress 6.4 or newer and PHP 7.4 or newer. Account email requires working WordPress mail delivery. Avatar processing requires PHP GD with WebP support.

1. Download this repository snapshot and extract it.
2. ZIP the `maniem-dzivniekiem/` folder itself, with that folder at the root of the archive.
3. In a test WordPress site, open **Plugins → Add New → Upload Plugin**, upload the ZIP and activate it. The plugin supplies the front-page community, so test before enabling it on an existing site.

## Recovery

Record and use the exact commit for the desired version. Back up the current plugin, database and media before reinstalling any prior version. Restore the plugin files from the chosen snapshot and check the front page, sign-in and existing records. This is a **code-only** snapshot: it does not restore WordPress settings, accounts, posts, uploaded media or any other live data. Keep those backups separately on protected storage. A code rollback does not roll back database changes.

## Feedback

Suggestions and non-security bugs are welcome in [GitHub Issues](https://github.com/andrejsboka/dzivniekiem-social/issues). Include the plugin version and what you expected to happen. Do not post passwords, user data or security findings in public issues. This is a beta with no guaranteed support.

Plugin source: [GPLv2 or later](COPYING). The live site, its domain and branding, visitor content, and user data are not conveyed by this source release.

See [PROJECT.md](PROJECT.md) for historical project notes.

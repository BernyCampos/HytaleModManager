# Hytale Mod Manager

Browse, install, and maintain CurseForge mods for Hytale servers from Pelican Panel. Search the catalog, review the selected archive and its required dependencies, and follow each job in installation history.

**Target: Pelican Panel 1.0.0-rc.5 · Plugin API 1 · MIT · By BernyC · 0.1.2-rc.1 (release candidate; staging validation pending)**

![The Discover tab showing the CurseForge catalog, search, and version filters on a Hytale server](docs/screenshots/discover.png)

[Previous rc.4 release (not compatible with rc.5)](https://github.com/BernyCampos/HytaleModManager/releases/tag/v0.1.1) · [Installation guide](docs/INSTALLATION.md) · [Screenshot gallery](docs/SCREENSHOTS.md) · [Report an issue](https://github.com/BernyCampos/HytaleModManager/issues/new)

## What you can do

- Browse CurseForge projects, compare published files, and filter by category or declared game version.
- Review the full installation plan, including required dependencies, before queuing changes.
- Update, reinstall, enable, disable, or uninstall tracked archives. Batch actions cover up to 20 archives.
- Link a manually uploaded archive when it matches the selected official file. Restore an archive removed outside the manager or forget its saved record.
- Check for compatible updates and review installation history. Optional scheduled checks report updates for you to review.

## Quick start

1. Download the **installable ZIP** from the release and verify its SHA-256 checksum. In Pelican, open **Admin → Plugins → Import**, select the ZIP, then choose **Install**.
2. Once Pelican finishes, reload the supervised queue worker as the panel service account. See [installation and upgrades](docs/INSTALLATION.md#install).
3. In the plugin's **Settings**, save an approved CurseForge API key, enable the manager, and configure any custom Hytale eggs you want to support.
4. Open **Hytale Mods** for a supported server. Stop the game server before changing mods, review the plan, then use **Installation history → Refresh** to check progress.

The recognized official Hytale egg can read the installed game version automatically. Custom eggs need a verified working directory and an administrator-maintained version variable. Standard JAR and ZIP archives are supported. Early Plugins and alpha files are excluded. Mod hashes verify file integrity and identity. Installed Java mods still execute code when Hytale starts.

## Documentation

| Guide | What it covers |
| --- | --- |
| [Installation and upgrades](docs/INSTALLATION.md) | Requirements, configuration, worker reload, and rollback |
| [Server operator guide](docs/ADMINISTRATOR_GUIDE.md) | Discover, Installed, Updates, and Installation history |
| [Compatibility and limits](docs/COMPATIBILITY_RC5.md) | Panel API, egg detection, game versions, and archive policies |
| [Troubleshooting](docs/TROUBLESHOOTING.md) | Missing files, failed jobs, and cache permissions |
| [Pelican Hub listing](docs/MARKETPLACE.md) | Listing copy, screenshots, and submission details |

Hytale Mod Manager is a community plugin. Pelican, Hytale, and CurseForge are separate projects. See the [MIT license](LICENSE) and [changelog](CHANGELOG.md).

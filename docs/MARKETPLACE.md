# Pelican Hub listing

| Field | Value |
| --- | --- |
| Name | Hytale Mod Manager |
| Author | BernyC |
| Suggested category | Game Integrations |
| Plugin ID | `hytale-mod-manager` |
| Release | `0.1.0-rc.24` · release candidate |
| Compatibility | Pelican Panel `1.0.0-rc.4`, plugin API `1` |
| License | MIT |
| Keywords | Hytale, CurseForge, mods, mod manager, server management, Wings |
| Source and support | [GitHub repository](https://github.com/BernyCampos/HytaleModManager) · [Issues](https://github.com/BernyCampos/HytaleModManager/issues) |
| Download | [GitHub prerelease and SHA-256](https://github.com/BernyCampos/HytaleModManager/releases/tag/v0.1.0-rc.24) |

## Short description

Browse CurseForge, install compatible Hytale mod archives, and manage updates from Pelican Panel.

## Listing description

Hytale Mod Manager adds **Hytale Mods** to supported Pelican servers. Browse CurseForge, compare published files, and review an installation plan with required dependencies before committing any changes.

From **Installed**, enable, disable, reinstall, or uninstall tracked archives. Link manually uploaded archives after verifying their identity. Use **Updates** to find compatible versions and **Installation history** to follow queued operations and their results. The plugin uses Pelican's existing worker and Wings connection.

**Requirements:** Pelican Panel 1.0.0-rc.4, an approved CurseForge API key, and a working asynchronous queue. The official Hytale egg can detect the installed build. Custom eggs need an administrator-controlled version variable. Supports standard JAR and ZIP mods. Early Plugins are excluded.

The plugin contacts CurseForge for catalog data and authorized downloads from public Forge CDN hosts. The browser loads project artwork from `media.forgecdn.net` when displayed. The plugin includes no telemetry.

## Screenshots

Use [Discover](screenshots/discover.png) as the cover. Add [Installed](screenshots/installed.png), [Updates](screenshots/updates.png), [Installation history](screenshots/history.png), [Version filter](screenshots/version-filter.png), and [Administrator settings](screenshots/settings.png) to the gallery.

## Submission and update URL

Submit the installable release asset, not GitHub's automatically generated source archive. Its root contains `hytale-mod-manager/plugin.json`. The install ZIP excludes repository docs, screenshots, tests, and development tools.

Version 0.1.0-rc.24 checks for updates using the project's [GitHub update feed](https://raw.githubusercontent.com/BernyCampos/HytaleModManager/main/update.json). The feed advertises the matching release ZIP and SHA-256 for Pelican 1.0.0-rc.4 only. Installations that predate this feed must import rc.24 once.

The canonical Pelican marketplace is [pelican.dev/plugins](https://pelican.dev/plugins). Once the listing is approved and its update feed returns valid JSON, a later release can set the manifest's update URL to https://pelican.dev/plugins/<approved-slug>/update.json. The expected plugin endpoint currently returns HTTP 404.

Hub review and approval are separate from a GitHub release. See the [official plugin manifest and publishing reference](https://pelican.dev/docs/panel/advanced/plugins/).

# Changelog

## 0.1.3 — 2026-12-07

Works on Pelican Panel 1.0.0-rc.5 and any later 1.x release (plugin API 1).

- Fix: the plugin no longer shows as **incompatible** after a panel upgrade. `panel_version` now uses a caret range (`^1.0.0-rc.5`) instead of an exact pin.
- Fix: the update feed (`update.json`) now points at this release for every panel version instead of an old rc.4 build.
- Spanish translation. The interface follows each user's panel language and falls back to English.
- Settings and the CurseForge game ID are loaded once per request or job instead of on every check, which reduces database and API cache lookups on each page render.
- The plugin no longer errors if it is enabled before its migration has run; it uses the default settings until then.
- `preflight.php` accepts any panel version that satisfies the manifest range and prints the exact command to repair the `random_int.php` Composer autoload error.

## 0.1.2 — 2026-12-06

Release targeting Pelican Panel 1.0.0-rc.5 (plugin API 1). Live staging validation pending.

- Recheck native tenant access and current user/server records before authorized operations.
- Disable Hytale mod management and plugin settings in Pelican's public demo mode.
- Reject oversized Wings responses at headers and during transfer while retaining archive timeout.
- Document native environment checks and keep the existing queue routing and database schema.


## 0.1.1 — 2026-12-06

First release prepared for stable distribution on Pelican Hub. Supports Pelican Panel 1.0.0-rc.4 and plugin API 1.

- Browse CurseForge, review required dependencies, and install compatible Hytale mod archives.
- Manage tracked archives, check for updates, and follow queued operations in installation history.
- Link verified manually uploaded archives and recover or forget missing files.
- Follow the English installation guide, troubleshooting guide, and screenshot gallery.

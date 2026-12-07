# Compatibility and limits

| Item | Supported behavior |
| --- | --- |
| Pelican Panel | **1.0.0-rc.5 or any later 1.x release** with plugin API 1. The manifest uses the caret range `^1.0.0-rc.5`. A version without `^` is an exact pin and makes Pelican mark the plugin **incompatible** after any panel upgrade. |
| Languages | English and Spanish, following each user's panel language. |
| Theme support | The plugin adds a server page and inherits Pelican's active theme. The theme switcher remains available for theme plugins. |
| Hytale eggs | The recognized official egg reads the actual installed build from `Server/.version`. Custom eggs use an administrator-controlled version variable. |
| Archives | Standard JAR and ZIP archives containing a root `manifest.json` and a supported published hash. |
| Release channels | Stable releases. Beta files require administrator opt-in. Alpha files and Early Plugins are excluded. |

A CurseForge version tag is evidence for file selection. An exact tag is preferred. A stable build such as `0.7.7` can match a file explicitly tagged for the `0.7` family. Prereleases require an exact tag. Changes in game APIs and undeclared mod conflicts can still affect runtime behavior.

The plugin rechecks the server version, permissions, archive metadata, and planned files before applying changes. Files are staged through Wings, verified, and moved into place. Backups and recovery journals record archive moves. During maintenance, avoid simultaneous changes through SFTP or the file manager.

The manager uses an asynchronous queue and cache locks. On its default database, Redis, or Beanstalkd connection, the plugin raises Laravel's in-process `retry_after` to at least 4,200 seconds to cover jobs with a 3,600-second timeout. This can affect how quickly other abandoned jobs on the same connection become available again. On SQS, the operator configures equivalent visibility.

The previous rc.4 release screenshots show discovery, a tracked installation, an update check, and completed install, uninstall, and forget operations. Full recovery testing across production setups, other panel versions, and compatibility with individual mods remains outside those screenshots' evidence.

See the [Pelican rc.5 release](https://github.com/pelican/panel/releases/tag/v1.0.0-rc.5) and [plugin API reference](https://pelican.dev/docs/panel/advanced/plugins/).

In rc.5, native tenant access is rechecked and public demo mode disables the plugin. Administrative access respects the server update policy and direct owner/subuser access retains its existing semantics. Validate restricted-node administrators, revoked membership, queue execution, oversized files, and the native import/update lifecycle on staging before release.

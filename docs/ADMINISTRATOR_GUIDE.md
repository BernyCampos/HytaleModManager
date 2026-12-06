# Server operator guide

Open **Hytale Mods** from the server menu. The displayed server version is the build used for compatibility checks.

| Tab | What to do |
| --- | --- |
| **Discover** | Search CurseForge, open a project, choose a published file, and review the proposed changes and required dependencies. |
| **Installed** | Manage tracked archives, inspect **Missing files**, and scan for unmanaged archives. |
| **Updates** | Run **Check for updates**, then review and confirm the compatible changes you want to apply. |
| **Installation history** | Follow queued work. Use **Refresh** to fetch current progress and read the operation result. |

## Change a mod

Keep the game server stopped while archives are changing. Select the action and review the confirmation. If the server is running, the plugin requires explicit approval and the necessary Pelican permission before requesting a graceful stop. Start the server again after the operation completes and verify the mod in Hytale.

**Disable** moves the managed archive out of the active mods directory. **Uninstall** moves the managed archive into the operation's backup directory and removes its active record. These actions leave world files and mod configurations in place. Backups consume server quota and remain available for administrator review.

## Manage manually uploaded or deleted archives

Use **Installed → Scan files** to find an unmanaged archive. To link it to the manager, supply the exact CurseForge project and file IDs. The manager checks the existing archive against the published checksums.

If you delete a managed JAR or ZIP through the file manager, click **Refresh**. Under **Missing files**, **Restore** reinstalls the archive and **Forget** removes its saved record after rechecking its absence. Deleting a mod's configuration directory leaves its archive installed.

## Check updates and history

**Check for updates** refreshes metadata. Changes are applied only after you approve them, including when using the batch update action. With daily checks enabled, Pelican uses its existing scheduler to queue checks.

Managers can clear finished history for the current server. Pending operations and records that require recovery are kept.

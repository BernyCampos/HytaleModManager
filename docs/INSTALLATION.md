# Installation and upgrades

Hytale Mod Manager 0.1.2-rc.1 targets **Pelican Panel 1.0.0-rc.5**, plugin API 1. This is a release candidate; validate on staging before production. Check the panel version before importing the ZIP.

## Requirements

- Pelican's supported PHP 8.4 or 8.5 runtime with cURL, ZIP, OpenSSL, and fileinfo available to both the web app and queue worker.
- A working Wings connection, a supervised asynchronous worker consuming the configured queue, and a shared cache that supports locks and is writable by the relevant service accounts.
- An approved third-party CurseForge API key. Follow the application link in the [CurseForge API documentation](https://docs.curseforge.com/rest-api/).
- Outbound HTTPS to `api.curseforge.com` and supported public `*.forgecdn.net` download hosts. The browser fetches project artwork from `media.forgecdn.net` when displayed.
- A working Pelican scheduler if you enable daily update checks.

## Install

1. Download the release ZIP and its matching `.sha256` file. In the download directory, run `sha256sum -c hytale-mod-manager-0.1.2-rc.1.zip.sha256` on Linux. For an optional read-only compatibility check, extract the ZIP outside the panel and run `php hytale-mod-manager/preflight.php /var/www/pelican` from the extraction directory.
2. Run `sudo -u www-data php artisan p:environment:preflight --with-database` from the standalone panel directory (adapt the service account as needed). Back up the panel database and configuration. On a shared panel, test native installation with the same plugin set first. Pelican can reconcile other enabled plugins' Composer requirements and rebuild assets during its native installation cycle.
3. Open **Admin → Plugins → Import** and select the ZIP. Click **Install** for a new or previously unsuccessful installation. Wait for Pelican to report **Enabled**.
4. Reload the queue worker from the panel directory as the service user. On a standalone installation using `www-data`:

   ```bash
   sudo -u www-data php artisan queue:restart
   ```

   The worker exits after its current job. Wait for the supervisor to start a fresh process. For Docker or other setups, run the same Artisan command in the panel environment as its service account.
5. Run `sudo -u www-data php artisan p:environment:health` and `sudo -u www-data php artisan hmm:queue-status`. New jobs use the configured default queue; keep consuming `hytale-mods` if legacy jobs remain. Do not clear or retry all pending jobs indiscriminately. Open the plugin's [**Settings**](SCREENSHOTS.md#administrator-settings). Save the CurseForge key, enable the manager, and test the saved connection. Approve custom eggs only if needed. Open a supported server and choose **Hytale Mods**.

## Configure eggs and permissions

The recognized official egg detects `Server/.version` and uses `Server/mods`. For a custom egg, add its egg ID, its relative working directory, and a protected egg variable containing the exact installed build. A blank working directory means the server container root. Values such as `latest` or `release` cannot establish the installed version.

Grant subusers `hytale-mods.read` for access and `hytale-mods.manage` for changes. Stopping a running server through the plugin requires `control.stop` and explicit approval. Global settings require Pelican's `update plugin` permission. The public demo mode disables this plugin's server functions and settings.

## Upgrade or retire

Let active mod operations finish, back up the panel, and import the new ZIP over the existing copy. Pelican rc.5 retains install state and queues the reinstall when replacing an installed plugin. After it finishes, reload the worker. Once the Pelican Hub feed is live, later compatible releases can also be installed with Pelican’s **Update** action. The upgrade preserves the stored key, tracked mods, and history. Keep the panel `APP_KEY` when migrating the installation.

To retire the manager without triggering native uninstall, wait until its operations have finished and run `php artisan hmm:retire` as the service user. This disables the manager and keeps its files, settings, and mod records. For interrupted jobs, follow [troubleshooting](TROUBLESHOOTING.md#interrupted-operation).

See [Pelican's plugin installation reference](https://pelican.dev/docs/panel/advanced/plugins/) for platform-specific paths.

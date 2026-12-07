# Troubleshooting

| Symptom | What to check |
| --- | --- |
| The plugin shows **Incompatible** | The manifest's `panel_version` must be a range such as `^1.0.0-rc.5`. Install 0.1.3 or later. |
| Fatal error: `tests/Integration/Api/Fixtures/random_int.php` not found, `php artisan` stops working | Composer rebuilt Pelican's autoload with development entries. As the panel service account, run `composer dump-autoload --no-dev --optimize` in the panel directory, then `php artisan optimize:clear`. |
| **Hytale Mods** is missing | Confirm the plugin is enabled, the egg is recognized or approved, and the user can access it. |
| The server version is missing or incorrect | Check `Server/.version` for the recognized egg, or the exact protected version variable for a custom egg. |
| No compatible file is offered | Open project details and review the published tags, archive eligibility, and the installed Hytale build. |
| A mod still appears after manual deletion | Check the tracked JAR or ZIP in the expected mods directory, then click **Refresh**. A remaining archive can still load even if its configuration folder was deleted. |
| A previous seeder error appears after import | Pelican can retain the previous install status and message. If the new version shows **Not Installed**, complete **Install** and check the new result. |

## Queue diagnostics

Run Artisan as the service account that runs your worker. This example uses `www-data`:

```bash
sudo -u www-data php artisan hmm:queue-status OPERATION_ID
```

The command reports the configured connection, queue, and recorded operation state. Check the actual supervised worker and its logs as well. A process can be running with an old copy of the plugin. After an install or upgrade, request a graceful reload with `php artisan queue:restart` as that same account and verify that the worker has a new process ID.

If a job fails before claim with `Permission denied` or a missing `LockableFile`, inspect the exact cache path in the error and its parent directories using `namei -l`. A parent owned by `root` with mode `0755` can prevent a PHP service account from creating the next directory. Fix the confirmed directory for your hosting setup, then verify write access as the worker user. Avoid a recursive permission change across the panel.

If an operation is still queued, its job has failed, and the diagnostic shows it was never claimed, use `php artisan hmm:cancel-queued OPERATION_ID` as the service user. The command rechecks that the operation has not started before releasing its reservation. Confirm a new operation from Hytale Mods after the worker is healthy.

## Interrupted operation

Keep the game server offline. If a worker stopped after claiming an operation, stop the relevant worker before attempting journal recovery:

```bash
sudo -u www-data php artisan hmm:recover OPERATION_ID --worker-stopped
```

Use the flag only when the worker is stopped. If recovery reports a conflict, inspect the server files and the operation journal before acting. Preserve operation backups until the restored server state is verified.

Report reproducible issues with the Pelican and plugin versions, the operation ID, and relevant log lines with secrets removed. [GitHub issues](https://github.com/BernyCampos/HytaleModManager/issues/new).

# Development and release checks

Use an isolated checkout of [Pelican Panel 1.0.0-rc.4](https://github.com/pelican/panel/releases/tag/v1.0.0-rc.4) with dependencies installed from its lockfile. Tests use in-memory SQLite and mocked CurseForge and Wings interactions. Use a separate checkout rather than any production configuration.

From the GitHub checkout:

```bash
export HMM_PANEL_PATH=/path/to/isolated/pelican
php "$HMM_PANEL_PATH/vendor/phpunit/phpunit/phpunit" -c phpunit.xml
python build-release.py
```

The builder packages the runtime files and the standalone preflight, then writes the archive and SHA-256 sidecar under `dist/`. Source tests and the screenshot gallery are available in the repository. Before publishing an update, check the ZIP layout, `panel_version`, installer and queue behavior, and verified release download links.

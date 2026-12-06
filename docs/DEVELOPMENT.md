# Building the plugin

Run this from the repository root with Python 3.10 or later:

```bash
python build-release.py
```

The builder writes the install ZIP and its SHA-256 file to `dist/`. It includes the native plugin files and the standalone preflight check. The repository also holds the English user guides and screenshot gallery.

The regression suite is maintained in a separate development workspace. It uses an isolated Pelican 1.0.0-rc.4 checkout, in-memory SQLite, and simulated CurseForge and Wings interactions. The distribution tree excludes development fixtures. Before each release, verify the native ZIP layout, exact panel version, downloadable assets, and checksum.

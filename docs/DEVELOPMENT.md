# Building the plugin

Run this from the repository root with Python 3.10 or later:

```bash
python build-release.py
```

The builder writes the install ZIP and its SHA-256 file to `dist/`. It includes the native plugin files and the standalone preflight check. The repository also holds the English user guides and screenshot gallery.

The previous regression suite is maintained in a separate development workspace. Port and run it against an isolated Pelican 1.0.0-rc.5 checkout, in-memory SQLite, and simulated CurseForge and Wings interactions. The distribution tree excludes development fixtures. Before each release, verify the native ZIP layout, exact panel version, downloadable assets, and checksum.

For rc.5 acceptance, verify owner and read/manage subusers, restricted-node administrators with and without direct membership, revoked permissions before queue claim, demo mode, native import over rc.4, Wings size limits, and the default and legacy queues. Run `p:environment:health` after the worker reload. Do not publish the Hub feed until the install ZIP and checksum exist and staging passes.

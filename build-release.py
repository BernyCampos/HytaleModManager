from pathlib import Path
import hashlib
import json
import re
import zipfile

root = Path(__file__).resolve().parent
plugin = root if (root / "plugin.json").is_file() else root / "hytale-mod-manager"
manifest = json.loads((plugin / "plugin.json").read_text(encoding="utf-8"))
assert manifest["id"] == "hytale-mod-manager" and "meta" not in manifest
assert manifest["panel_version"].startswith("^1.0.0-rc."), "Use a caret range (^) so Pelican does not mark the plugin incompatible on newer panel releases"
assert manifest["api_version"] == 1 and manifest["category"] == "plugin"
assert manifest.get("composer_packages") == {}, "This plugin must not request Composer packages"
assert not (plugin / "composer.json").exists(), "Runtime dependencies belong to the panel"
runtime_dirs = ("src", "database", "resources", "lang", "config")
files = [plugin / name for name in ("plugin.json", "LICENSE", "preflight.php", "README.md", "CHANGELOG.md")]
files.extend(path for name in runtime_dirs for path in (plugin / name).rglob("*") if path.is_file())
blocked_calls = re.compile(r"(?<![\w>:])(?:exec|system|shell_exec|passthru|proc_open|popen|fwrite|mkdir|rmdir|file_put_contents|chmod|chown|rename|unlink|tempnam)\s*\(")
for source in files:
    if source.suffix == ".php":
        code = source.read_text(encoding="utf-8")
        assert not blocked_calls.search(code), f"Unexpected direct file or process operation: {source}"
        assert "Process::" not in code and "manageComposerPackages(" not in code, f"Unexpected process/dependency lifecycle access: {source}"
output = root / "dist"
output.mkdir(exist_ok=True)
archive = output / f"hytale-mod-manager-{manifest['version']}.zip"
with zipfile.ZipFile(archive, "w", zipfile.ZIP_DEFLATED) as target:
    for source in sorted(files):
        assert not source.is_symlink() and not source.name.startswith(".")
        target.write(source, f"{manifest['id']}/{source.relative_to(plugin).as_posix()}")
with zipfile.ZipFile(archive) as target:
    assert target.testzip() is None
    assert "hytale-mod-manager/plugin.json" in target.namelist()
    assert "hytale-mod-manager/preflight.php" in target.namelist()
    assert all(name.startswith("hytale-mod-manager/") and ".." not in Path(name).parts for name in target.namelist())
digest = hashlib.sha256(archive.read_bytes()).hexdigest()
archive.with_suffix(".zip.sha256").write_text(f"{digest}  {archive.name}\n", encoding="ascii")
print(f"{archive}\nSHA256 {digest}")

<?php

namespace HytaleTools\HytaleModManager\Support;

final class Preflight
{
    public function inspect(string $panel, string $expectedVersion): array
    {
        $errors = [];
        $notes = [];
        foreach (['artisan', 'config/app.php', 'composer.json', 'composer.lock', 'vendor/autoload.php', 'vendor/composer/autoload_files.php', 'app/Contracts/Plugins/HasTheme.php'] as $file) {
            if (!is_file($panel.'/'.$file) || !is_readable($panel.'/'.$file)) {
                $errors[] = 'Missing or unreadable panel file: '.$file;
            }
        }
        $config = $this->read($panel.'/config/app.php');
        preg_match('/[\'\"]version[\'\"]\s*=>\s*[\'\"]([^\'\"]+)[\'\"]/', $config, $matches);
        $version = $matches[1] ?? 'unknown';
        if (in_array($version, ['unknown', 'canary'], true)) {
            $notes[] = 'Panel source version is '.$version.'; Pelican treats this as compatible, so this check is skipped.';
        } elseif (!self::satisfies($version, $expectedVersion)) {
            $errors[] = 'Panel source version '.$version.' does not satisfy '.$expectedVersion.'. Pelican would mark the plugin as incompatible.';
        }

        $cached = $this->read($panel.'/bootstrap/cache/config.php');
        if ($cached !== '') {
            preg_match('/[\'\"]app[\'\"]\s*=>\s*(?:array\s*\(|\[)\s*[\'\"]version[\'\"]\s*=>\s*[\'\"]([^\'\"]+)[\'\"]/', $cached, $cachedVersion);
            if (($cachedVersion[1] ?? null) !== $version) {
                $errors[] = 'Cached panel version differs or cannot be verified statically. Review it before installation; this tool does not clear caches.';
            }
        }
        $autoload = $this->read($panel.'/vendor/composer/autoload_files.php').$this->read($panel.'/vendor/composer/autoload_static.php');
        if (str_contains($autoload, 'tests/Integration/Api/Fixtures/random_int.php')
            && !is_file($panel.'/tests/Integration/Api/Fixtures/random_int.php')) {
            $errors[] = 'Composer autoload references the missing dev fixture tests/Integration/Api/Fixtures/random_int.php. As the panel service account run: composer dump-autoload --no-dev --optimize (or composer install --no-dev --optimize-autoloader), then php artisan optimize:clear.';
        }
        foreach (['bootstrap/cache/services.php', 'bootstrap/cache/packages.php'] as $file) {
            if (str_contains($this->read($panel.'/'.$file), 'IdeHelperServiceProvider')
                && !is_file($panel.'/vendor/barryvdh/laravel-ide-helper/src/IdeHelperServiceProvider.php')) {
                $errors[] = 'Cached development provider is missing: IDE Helper. Review the repaired dependency state.';
            }
        }
        foreach (glob($panel.'/plugins/*/plugin.json') ?: [] as $file) {
            $manifest = json_decode($this->read($file), true);
            if (!is_array($manifest)) {
                $errors[] = 'Unreadable plugin manifest: '.basename(dirname($file));
                continue;
            }
            $status = $manifest['meta']['status'] ?? 'not_installed';
            if (in_array($status, ['enabled', 'incompatible'], true) && !empty($manifest['composer_packages'])) {
                $errors[] = 'Native installation may run Composer for active plugin: '.basename(dirname($file)).'. Validate this combination on staging before proceeding.';
            }
            if (($manifest['id'] ?? '') === 'hytale-mod-manager') {
                $notes[] = 'Existing Hytale Mod Manager detected. Follow the update procedure and preserve its meta; do not overwrite blindly.';
            }
        }
        $notes[] = 'Native Pelican installation can run yarn install/build even for this dependency-free plugin. Only a staging lifecycle test verifies the resulting assets.';
        $notes[] = 'Pelican rc.5 adds native p:environment:preflight --with-database and p:environment:health; run them as the panel service account before and after import.';
        $notes[] = 'Not checked: database, effective environment overrides, queue health/pending jobs, FPM extensions, all autoload entries, permissions, CurseForge or Wings connectivity.';
        return ['version' => $version, 'errors' => $errors, 'notes' => $notes];
    }

    /**
     * Mirrors App\Models\Plugin::isCompatible(): a bare version is an exact pin,
     * "^X.Y.Z" means at least X.Y.Z and below the next major release.
     */
    public static function satisfies(string $version, string $constraint): bool
    {
        if (!str_starts_with($constraint, '^')) {
            return version_compare($version, $constraint, '=');
        }
        $minimum = substr($constraint, 1);
        if (!version_compare($version, $minimum, '>=')) {
            return false;
        }
        $major = (int) explode('.', $minimum)[0];
        return $major === 0 || version_compare($version, ($major + 1).'.0.0-dev', '<');
    }

    private function read(string $path): string
    {
        return is_file($path) && is_readable($path) ? (string) file_get_contents($path) : '';
    }
}

<?php

namespace HytaleTools\HytaleModManager\Services;

use HytaleTools\HytaleModManager\Domain\Failure;
use HytaleTools\HytaleModManager\Domain\Paths;
use ZipArchive;

class ArchiveValidator
{
    public function validate(string $path, array $file): string
    {
        Paths::archive($file['fileName']);
        $magic = file_get_contents($path, false, null, 0, 4);
        if ($magic !== "PK\x03\x04") {
            throw new Failure('unsupported_archive');
        }
        if (filesize($path) !== $file['fileLength']) {
            throw new Failure('size_mismatch');
        }
        $verified = false;
        foreach ($file['hashes'] ?? [] as $hash) {
            $algorithm = match ($hash['algo'] ?? null) { 1 => 'sha1', 2 => 'md5', default => null };
            if ($algorithm !== null) {
                if (!hash_equals(strtolower($hash['value'] ?? ''), hash_file($algorithm, $path))) {
                    throw new Failure('hash_mismatch');
                }
                $verified = true;
            }
        }
        if (!$verified) {
            throw new Failure('missing_hash');
        }
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::CHECKCONS) !== true) {
            throw new Failure('unsupported_archive');
        }
        try {
            if ($zip->numFiles < 1 || $zip->numFiles > 20000) {
                throw new Failure('archive_limit');
            }
            $total = 0;
            $seen = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry = $zip->statIndex($i);
                $name = $entry['name'];
                if (str_contains($name, '\\') || str_starts_with($name, '/') || preg_match('~(^|/)\.\.?(/|$)|[\x00-\x1f:]~', $name)
                    || isset($seen[strtolower($name)])) {
                    throw new Failure('unsafe_archive');
                }
                $seen[strtolower($name)] = true;
                $zip->getExternalAttributesIndex($i, $opsys, $attrs);
                if (($attrs >> 16 & 0170000) === 0120000 || ($entry['encryption_method'] ?? 0) !== 0) {
                    throw new Failure('unsafe_archive');
                }
                $total += $entry['size'];
                if ($total > 1073741824 || $entry['size'] > max(1048576, $entry['comp_size'] * 200)) {
                    throw new Failure('archive_limit');
                }
                if (str_contains(strtolower($name), 'com.hypixel.hytale.plugin.early.classtransformer') || str_starts_with(strtolower($name), 'earlyplugins/')) {
                    throw new Failure('early_plugins_unsupported');
                }
            }
            $manifest = $zip->statName('manifest.json');
            if ($manifest === false || $manifest['size'] > 65536) {
                throw new Failure('manifest_missing');
            }
            $data = json_decode($zip->getFromName('manifest.json'), true);
            if (!is_array($data) || !is_string($data['Name'] ?? null) || !is_string($data['Group'] ?? null) || !is_string($data['Version'] ?? null)) {
                throw new Failure('manifest_invalid');
            }
            return hash_file('sha256', $path);
        } finally {
            $zip->close();
        }
    }
}

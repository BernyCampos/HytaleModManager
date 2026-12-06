<?php

namespace HytaleTools\HytaleModManager\Domain;

final class Compatibility
{
    public static function matchVersion(string $installed, array $declared): ?string
    {
        if ($installed === '' || in_array(strtolower($installed), ['latest', 'release', 'unknown', '*', 'early access'], true)) {
            return null;
        }
        if (in_array($installed, $declared, true)) {
            return 'exact';
        }
        if (preg_match('/^(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)$/D', $installed, $parts)
            && in_array($parts[1].'.'.$parts[2], $declared, true)) {
            return 'family';
        }
        return null;
    }

    public static function assertFile(array $file, int $gameId, int $modId, string $version, bool $beta, int $maxBytes): void
    {
        if (($file['gameId'] ?? null) !== $gameId || ($file['modId'] ?? null) !== $modId || !is_int($file['id'] ?? null)) {
            throw new Failure('invalid_response');
        }
        if (self::matchVersion($version, $file['gameVersions'] ?? []) === null) {
            throw new Failure('incompatible_version');
        }
        if (($file['isAvailable'] ?? false) !== true || !in_array($file['releaseType'] ?? 0, $beta ? [1, 2] : [1], true)) {
            throw new Failure('unavailable_file');
        }
        Paths::archive($file['fileName'] ?? '');
        if (!is_int($file['fileLength'] ?? null) || $file['fileLength'] < 1 || $file['fileLength'] > $maxBytes) {
            throw new Failure('download_limit');
        }
        if (!array_filter($file['hashes'] ?? [], fn ($hash) => in_array($hash['algo'] ?? null, [1, 2], true))) {
            throw new Failure('missing_hash');
        }
    }

    public static function latest(array $files): ?array
    {
        usort($files, fn ($a, $b) => strcmp($b['fileDate'], $a['fileDate']) ?: ($b['id'] <=> $a['id']));
        return $files[0] ?? null;
    }
}

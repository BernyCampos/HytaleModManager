<?php

namespace HytaleTools\HytaleModManager\Tests;

use ZipArchive;

class Fixture
{
    public static function project(int $id = 100): array
    {
        return ['id' => $id, 'gameId' => 42, 'name' => 'Test fixture '.$id, 'categories' => [], 'allowModDistribution' => true, 'links' => ['websiteUrl' => 'https://www.curseforge.com/hytale/mods/test-fixture'], 'summary' => 'Test fixture only'];
    }

    public static function archive(array $extra = []): string
    {
        $path = tempnam(sys_get_temp_dir(), 'hmm-test-');
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('manifest.json', json_encode(['Group' => 'Fixture', 'Name' => 'Fixture', 'Version' => '1.0.0']));
        foreach ($extra as $name => $bytes) {
            $zip->addFromString($name, $bytes);
        }
        $zip->close();
        return $path;
    }

    public static function file(int $id = 200, int $mod = 100, ?string $archive = null, array $dependencies = []): array
    {
        return ['id' => $id, 'modId' => $mod, 'gameId' => 42, 'isAvailable' => true, 'releaseType' => 1,
            'fileName' => 'fixture-'.$id.'.jar', 'displayName' => 'Fixture '.$id, 'fileDate' => '2026-10-29T00:00:00Z',
            'gameVersions' => ['2026.10-test'], 'fileLength' => $archive ? filesize($archive) : 100,
            'hashes' => [['algo' => 1, 'value' => $archive ? hash_file('sha1', $archive) : str_repeat('a', 40)]], 'dependencies' => $dependencies];
    }
}

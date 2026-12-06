<?php

namespace HytaleTools\HytaleModManager\Tests;

use HytaleTools\HytaleModManager\Domain\Compatibility;
use HytaleTools\HytaleModManager\Domain\Failure;
use HytaleTools\HytaleModManager\Domain\Paths;
use HytaleTools\HytaleModManager\Services\ArchiveValidator;
use HytaleTools\HytaleModManager\Services\Downloader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DomainTest extends TestCase
{
    public static function versionMatches(): array
    {
        return [
            ['0.7.5', ['0.7'], 'family'], ['0.7.5', ['0.7.5'], 'exact'],
            ['0.7.5', ['0.7', '0.7.5'], 'exact'], ['0.7.5', ['0.6'], null],
            ['0.7.5', ['0.8'], null], ['0.7.5', ['0.7.4'], null],
            ['0.7.5', ['Early Access'], null], ['0.7.5-rc.1', ['0.7'], null],
            ['0.7.5+build', ['0.7'], null], ['0.7', ['0.7.5'], null],
            ['2026.10.30-abcd', ['0.7'], null], ['latest', ['latest'], null],
            ['Early Access', ['Early Access'], null], ['0.7.5', ['0.70'], null],
            ['0.7.5', ['0'], null],
        ];
    }

    #[DataProvider('versionMatches')]
    public function test_exact_and_declared_family_matching(string $installed, array $declared, ?string $expected): void
    {
        $this->assertSame($expected, Compatibility::matchVersion($installed, $declared));
    }

    public static function unsafePaths(): array
    {
        return array_map(fn ($path) => [$path], ['../mods', '/mods', 'a/../../b', 'C:\\temp', 'a//b', 'a/./b', 'https://host', "a\0b", 'a/%2e%2e/b', ' mods', 'mods/[safe]/../outside.jar', 'mods/file.jar;command', 'mods/$(command).jar']);
    }

    public static function publishedArchiveNames(): array
    {
        return [['Extended Backpacks (v.4.3.1).jar'], ['Example [1.0]+release.jar'], ['Example, 1.0.zip']];
    }

    #[DataProvider('publishedArchiveNames')]
    public function test_archive_names_preserve_safe_published_punctuation(string $name): void
    {
        $this->assertSame($name, Paths::archive($name));
        $this->assertSame('Server/mods/'.$name, Paths::relative('Server/mods/'.$name));
        $file = Fixture::file();
        $file['fileName'] = $name;
        $file['gameVersions'] = ['0.7'];
        Compatibility::assertFile($file, 42, 100, '0.7.5', false, 1024);
    }

    #[DataProvider('unsafePaths')]
    public function test_paths_reject_traversal_and_absolute_input(string $path): void
    {
        $this->expectException(Failure::class);
        Paths::relative($path);
    }

    public function test_exact_compatibility_and_beta_policy(): void
    {
        $file = Fixture::file();
        Compatibility::assertFile($file, 42, 100, '2026.10-test', false, 1024);
        $file['releaseType'] = 2;
        Compatibility::assertFile($file, 42, 100, '2026.10-test', true, 1024);
        $this->expectExceptionMessage('unavailable_file');
        Compatibility::assertFile($file, 42, 100, '2026.10-test', false, 1024);
    }

    public function test_latest_never_implies_compatibility(): void
    {
        $this->expectExceptionMessage('incompatible_version');
        Compatibility::assertFile(Fixture::file(), 42, 100, 'latest', false, 1024);
    }

    public function test_valid_archive_and_hash(): void
    {
        $path = Fixture::archive();
        try {
            $this->assertSame(hash_file('sha256', $path), (new ArchiveValidator())->validate($path, Fixture::file(archive: $path)));
        } finally {
            unlink($path);
        }
    }

    public static function maliciousEntries(): array
    {
        return [['../outside'], ['/absolute'], ['a\\b'], ['META-INF/services/com.hypixel.hytale.plugin.early.ClassTransformer'], ['earlyplugins/unsafe.jar']];
    }

    #[DataProvider('maliciousEntries')]
    public function test_malicious_archives_and_early_plugins_are_blocked(string $name): void
    {
        $path = Fixture::archive([$name => 'test']);
        try {
            $this->expectException(Failure::class);
            (new ArchiveValidator())->validate($path, Fixture::file(archive: $path));
        } finally {
            unlink($path);
        }
    }

    public function test_tampered_archive_hash_is_blocked(): void
    {
        $path = Fixture::archive();
        try {
            $file = Fixture::file(archive: $path);
            $file['hashes'][0]['value'] = str_repeat('0', 40);
            $this->expectExceptionMessage('hash_mismatch');
            (new ArchiveValidator())->validate($path, $file);
        } finally {
            unlink($path);
        }
    }

    public static function unsafeUrls(): array
    {
        return array_map(fn ($url) => [$url], ['http://edge.forgecdn.net/a.jar', 'https://127.0.0.1/a', 'https://edge.forgecdn.net.evil.test/a', 'https://user@edge.forgecdn.net/a', 'https://edge.forgecdn.net:443/a', 'file:///etc/passwd', 'https://localhost/a']);
    }

    #[DataProvider('unsafeUrls')]
    public function test_ssrf_urls_are_rejected_without_network(string $url): void
    {
        $this->expectExceptionMessage('unsafe_download_url');
        (new Downloader())->endpoint($url);
    }

    public function test_public_html_links_reject_userinfo(): void
    {
        $this->assertNull(Paths::publicUrl('https://user@www.curseforge.com/a', ['www.curseforge.com']));
        $this->assertNull(Paths::publicUrl('javascript:alert(1)', ['www.curseforge.com']));
    }
}

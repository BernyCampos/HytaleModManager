<?php

namespace HytaleTools\HytaleModManager\Domain;

final class Paths
{
    public static function relative(string $path): string
    {
        if ($path === '' || strlen($path) > 240 || !preg_match('~^[A-Za-z0-9_. /()+,\[\]-]+$~D', $path)) {
            throw new Failure('unsafe_path');
        }
        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..' || trim($segment) !== $segment) {
                throw new Failure('unsafe_path');
            }
        }
        return $path;
    }

    public static function archive(string $name): string
    {
        self::relative($name);
        if (str_contains($name, '/') || !in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), ['jar', 'zip'], true)) {
            throw new Failure('unsupported_archive');
        }
        return $name;
    }

    public static function publicUrl(?string $url, array $hosts): ?string
    {
        $parts = parse_url($url ?? '');
        return is_array($parts) && ($parts['scheme'] ?? '') === 'https'
            && in_array(strtolower($parts['host'] ?? ''), $hosts, true)
            && !isset($parts['user']) && !isset($parts['pass']) && !isset($parts['port']) ? $url : null;
    }
}

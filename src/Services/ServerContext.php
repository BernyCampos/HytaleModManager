<?php

namespace HytaleTools\HytaleModManager\Services;

use App\Models\Server;
use App\Models\User;
use HytaleTools\HytaleModManager\Contracts\ServerFiles;
use HytaleTools\HytaleModManager\Domain\Failure;
use HytaleTools\HytaleModManager\Domain\Paths;

class ServerContext
{
    public function __construct(private Settings $settings, private ServerFiles $files) {}

    private function knownProfile(Server $server): bool
    {
        return $server->egg?->uuid === '6dfb0986-d542-47a4-aea6-c89255926d64'
            && preg_match('~^ghcr\.io/pelican-eggs/games:hytale(?:@sha256:[a-f0-9]{64})?$~D', $server->image ?? '') === 1;
    }

    public function egg(Server $server): array
    {
        $options = $this->settings->options();
        if (config('panel.demo') || !$options['enabled'] || $server->isInConflictState()) {
            throw new Failure('server_unavailable');
        }
        foreach ($options['eggs'] as $egg) {
            if ((int) $egg['egg_id'] === (int) $server->egg_id) {
                return $egg;
            }
        }
        if ($this->knownProfile($server)) {
            return ['egg_id' => $server->egg_id, 'root' => 'Server', 'version_variable' => null];
        }
        throw new Failure('unsupported_egg');
    }

    public function resolve(Server $server): array
    {
        $egg = $this->egg($server);
        if ($this->knownProfile($server) && ($egg['root'] ?? '') === 'Server') {
            $entries = $this->files->listing($server, 'Server');
            $jar = collect($entries)->firstWhere('name', 'HytaleServer.jar');
            if (!$jar || !($jar['file'] ?? false) || ($jar['symlink'] ?? true)) {
                throw new Failure('autodetection_missing');
            }
            try {
                $version = trim($this->files->read($server, 'Server/.version', 256));
            } catch (\Throwable) {
                throw new Failure('autodetection_missing');
            }
            if (!preg_match('/^(?:\d+\.\d+\.\d+(?:[-+][A-Za-z0-9.-]+)?|\d{4}\.\d{2}\.\d{2}-[a-f0-9]+)$/D', $version)) {
                throw new Failure('autodetection_invalid');
            }
            return ['version' => $version, 'mods' => 'Server/mods', 'egg_id' => (int) $server->egg_id];
        }
        if (empty($egg['version_variable'])) {
            throw new Failure('version_missing');
        }
        $variable = $server->variables()->where('env_variable', $egg['version_variable'])->first();
        if (!$variable || $variable->user_editable) {
            throw new Failure('version_missing');
        }
        $version = trim($variable?->server_value ?? $variable?->default_value ?? '');
        if ($version === '' || in_array(strtolower($version), ['latest', 'release', 'unknown', '*'], true)) {
            throw new Failure('version_missing');
        }
        $root = trim($egg['root'] ?? '');
        $mods = Paths::relative(($root === '' ? '' : $root.'/').'mods');
        return ['version' => $version, 'mods' => $mods, 'egg_id' => (int) $server->egg_id];
    }

    public function authorize(User $user, Server $server, string $ability = 'read'): void
    {
        // Re-read membership and node/role state: queued operations can outlive a permission change.
        $user = $user->fresh();
        $server = $server->fresh();
        if (!$user || !$server || !in_array($ability, ['read', 'manage'], true)
            || !$user->canAccessTenant($server)) {
            throw new Failure('permission_denied');
        }
        $this->egg($server);
        // Direct owner/subuser access is independent of an administrator's node scope.
        // Administrative access still goes through Pelican's server update policy.
        $allowed = $server->owner_id === $user->id || $user->can('update', $server)
            || $server->subusers()->where('user_id', $user->id)->get()->contains(
                fn ($subuser) => in_array('hytale-mods.'.$ability, $subuser->permissions ?? [], true)
            );
        if (!$allowed) {
            throw new Failure('permission_denied');
        }
    }
}

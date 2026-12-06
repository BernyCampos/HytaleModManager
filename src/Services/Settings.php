<?php

namespace HytaleTools\HytaleModManager\Services;

use HytaleTools\HytaleModManager\Domain\Failure;
use HytaleTools\HytaleModManager\Domain\Paths;
use HytaleTools\HytaleModManager\Models\Setting;
use Illuminate\Support\Facades\Validator;

class Settings
{
    public function options(): array
    {
        return array_replace(require __DIR__.'/../../config/hytale-mod-manager.php', Setting::find(1)?->options ?? [], ['locale' => 'en']);
    }

    public function key(): string
    {
        $key = Setting::find(1)?->api_key;
        if (!$key) {
            throw new Failure('api_key_missing');
        }
        return $key;
    }

    public function save(array $input): void
    {
        abort_unless(!config('panel.demo') && auth()->user()?->can('update plugin'), 403);
        $data = Validator::make($input, [
            'api_key' => 'nullable|string|max:512', 'clear_key' => 'boolean',
            'enabled' => 'required|boolean', 'allow_beta' => 'required|boolean',
            'check_updates' => 'required|boolean', 'locale' => 'required|in:en',
            'max_mib' => 'required|integer|min:1|max:128', 'cache_seconds' => 'required|integer|min:30|max:3600',
            'max_concurrent' => 'required|integer|min:1|max:8', 'eggs' => 'array|max:50',
            'eggs.*.egg_id' => 'required|integer|exists:eggs,id|distinct',
            'eggs.*.root' => 'nullable|string|max:100',
            'eggs.*.version_variable' => 'nullable|regex:/^[A-Z][A-Z0-9_]*$/|max:100',
        ])->validate();
        $data['eggs'] ??= [];
        foreach ($data['eggs'] as &$egg) {
            $egg['root'] = trim($egg['root'] ?? '');
            if ($egg['root'] !== '') {
                Paths::relative($egg['root']);
            }
        }
        unset($egg);
        $settings = Setting::firstOrNew(['id' => 1]);
        if (!empty($data['clear_key'])) {
            $settings->api_key = null;
        } elseif (!empty($data['api_key'])) {
            $settings->api_key = $data['api_key'];
        }
        unset($data['api_key'], $data['clear_key']);
        $settings->options = $data;
        $settings->save();
    }
}

<?php

namespace HytaleTools\HytaleModManager\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Operation extends Model
{
    protected $table = 'hmm_operations';
    protected $guarded = [];

    public static function waitingToStart(): Builder
    {
        return static::query()->where('status', 'queued')->whereNull('started_at')
            ->whereNull('finished_at')->whereNotNull('active_server')->whereJsonLength('journal', 0);
    }

    protected function casts(): array
    {
        return ['plan' => 'array', 'journal' => 'array', 'stop_approved' => 'boolean', 'started_at' => 'datetime', 'finished_at' => 'datetime'];
    }
}

<?php

namespace HytaleTools\HytaleModManager\Models;

use Illuminate\Database\Eloquent\Model;

class Installation extends Model
{
    protected $table = 'hmm_installations';
    protected $guarded = [];

    protected function casts(): array
    {
        return ['metadata' => 'array', 'enabled' => 'boolean', 'checked_at' => 'datetime', 'available' => 'array'];
    }
}

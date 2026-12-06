<?php

namespace HytaleTools\HytaleModManager\Models;

use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    protected $table = 'hmm_settings';
    protected $guarded = [];
    protected $hidden = ['api_key'];

    protected function casts(): array
    {
        return ['api_key' => 'encrypted', 'options' => 'array'];
    }
}

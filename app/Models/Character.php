<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Character extends Model
{
    protected $fillable = ['character_set_id', 'character', 'readings', 'meanings', 'active', 'position'];

    protected function casts(): array
    {
        return [
            'readings' => 'array',
            'meanings' => 'array',
            'active' => 'boolean',
            'position' => 'integer',
        ];
    }

    public function characterSet(): BelongsTo
    {
        return $this->belongsTo(CharacterSet::class);
    }
}

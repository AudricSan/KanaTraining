<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CharacterStat extends Model
{
    protected $fillable = ['user_id', 'character_id', 'attempts', 'successes', 'last_answered_at', 'last_correct'];

    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'successes' => 'integer',
            'last_answered_at' => 'datetime',
            'last_correct' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function character(): BelongsTo
    {
        return $this->belongsTo(Character::class);
    }
}

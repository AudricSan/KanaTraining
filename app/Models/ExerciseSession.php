<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExerciseSession extends Model
{
    protected $table = 'sessions_exercice';

    protected $fillable = ['user_id', 'mode', 'set_keys', 'size', 'started_at', 'ended_at', 'answered', 'correct', 'source'];

    protected function casts(): array
    {
        return [
            'set_keys' => 'array',
            'size' => 'integer',
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'answered' => 'integer',
            'correct' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CharacterSet extends Model
{
    protected $fillable = ['key', 'label', 'kind', 'script', 'jlpt_level', 'position'];

    protected function casts(): array
    {
        return ['jlpt_level' => 'integer', 'position' => 'integer'];
    }

    public function characters(): HasMany
    {
        return $this->hasMany(Character::class)->orderBy('position');
    }
}

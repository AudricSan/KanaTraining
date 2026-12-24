<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** @property-read int|null $active_count nombre de caractères actifs, présent seulement après le `withCount` de l'accueil */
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

    /** Trois premiers caractères actifs, pour l'aperçu de l'accueil (chargeables en une requête pour tous les jeux). */
    public function sampleCharacters(): HasMany
    {
        return $this->characters()->where('active', true)->limit(3);
    }
}

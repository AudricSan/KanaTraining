<?php

namespace App\Services;

use App\Exercise\CharacterItem;
use App\Models\Character;

/** Charge les caractères des sets choisis pour le moteur (un seul chargement par requête). */
final class ExerciseCharacters
{
    /**
     * @param  list<string>  $setKeys
     * @return list<CharacterItem>
     */
    public function load(array $setKeys): array
    {
        return Character::query()
            ->join('character_sets', 'character_sets.id', '=', 'characters.character_set_id')
            ->whereIn('character_sets.key', $setKeys)
            ->orderBy('character_sets.position')
            ->orderBy('characters.position')
            ->get(['characters.id', 'characters.character', 'characters.readings', 'characters.meanings', 'characters.active'])
            ->map(fn (Character $c) => CharacterItem::fromArray($c->toArray()))
            ->all();
    }
}

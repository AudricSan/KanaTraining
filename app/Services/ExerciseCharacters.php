<?php

namespace App\Services;

use App\Exercise\CharacterItem;
use App\Models\Character;

/**
 * Charge les caractères des sets choisis pour le moteur (un seul chargement par requête).
 * Seules les significations de la langue demandée (puis de la langue de repli) sont lues en base.
 */
final class ExerciseCharacters
{
    /**
     * @param  list<string>  $setKeys
     * @param  string|null  $locale  langue des significations ; null = langue courante de l'interface
     * @return list<CharacterItem>
     */
    public function load(array $setKeys, ?string $locale = null): array
    {
        $locale = $this->safeCode($locale ?? app()->getLocale());
        $fallback = $this->safeCode((string) config('app.fallback_locale'));

        return Character::query()
            ->join('character_sets', 'character_sets.id', '=', 'characters.character_set_id')
            ->whereIn('character_sets.key', $setKeys)
            ->orderBy('character_sets.position')
            ->orderBy('characters.position')
            ->select(['characters.id', 'characters.character', 'characters.readings', 'characters.active'])
            ->selectRaw('json_extract(characters.meanings, ?) as meanings_current', ['$."'.$locale.'"'])
            ->selectRaw('json_extract(characters.meanings, ?) as meanings_fallback', ['$."'.$fallback.'"'])
            ->get()
            ->map(function (Character $c) {
                $data = $c->only(['id', 'character', 'readings', 'active']);
                $data['meanings'] = $this->decodeList($c->getAttribute('meanings_current'))
                    ?: $this->decodeList($c->getAttribute('meanings_fallback'));

                return CharacterItem::fromArray($data);
            })
            ->all();
    }

    /** @return list<string> */
    private function decodeList(mixed $json): array
    {
        $list = is_string($json) ? json_decode($json, true) : null;

        return is_array($list) ? array_values(array_filter($list, 'is_string')) : [];
    }

    /** Code de langue sûr pour un chemin JSON (le code vient de l'application, mais on ne s'y fie pas). */
    private function safeCode(string $code): string
    {
        return preg_match('/^[a-z]{2,5}$/', $code) ? $code : 'fr';
    }
}

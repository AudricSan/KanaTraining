<?php

namespace App\Exercise;

use InvalidArgumentException;

/**
 * Représentation simple d'un caractère pour le moteur (aucune dépendance à Eloquent).
 *
 * `readings` a la forme stockée en base : `['romaji' => [...]]` pour un kana,
 * `['on' => [...], 'kun' => [...]]` pour un kanji. `meanings` : significations d'un kanji dans une seule langue
 * (celle de l'interface, avec repli : voir ExerciseCharacters).
 */
final readonly class CharacterItem
{
    /**
     * @param  array<string, list<string>>  $readings
     * @param  list<string>  $meanings
     */
    public function __construct(
        public int|string $id,
        public string $character,
        public array $readings,
        public array $meanings = [],
        public bool $active = true,
    ) {}

    /**
     * Construit depuis `Character::toArray()` ou un tableau de même forme.
     *
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        if (! isset($data['id'], $data['character'], $data['readings']) || ! is_array($data['readings'])) {
            throw new InvalidArgumentException('Caractère invalide : « id », « character » et « readings » sont requis.');
        }

        return new self(
            $data['id'],
            (string) $data['character'],
            $data['readings'],
            array_values($data['meanings'] ?? []),
            (bool) ($data['active'] ?? true),
        );
    }

    public function isKana(): bool
    {
        return isset($this->readings['romaji']);
    }
}

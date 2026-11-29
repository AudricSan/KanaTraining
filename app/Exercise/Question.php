<?php

namespace App\Exercise;

/** Question posée à l'utilisateur. Immuable. */
final readonly class Question
{
    /**
     * @param  string  $prompt  énoncé affiché (caractère, ou lecture en mode inverse)
     * @param  list<string>  $choices  vide en mode saisie ; sinon 4 textes distincts, déjà mélangés
     * @param  list<string>  $acceptedAnswers  réponses acceptées (brutes, avant normalisation)
     * @param  int|null  $correctChoice  index de la bonne réponse dans `choices` (null en saisie)
     */
    public function __construct(
        public int|string $characterId,
        public Mode $mode,
        public string $prompt,
        public array $choices,
        public array $acceptedAnswers,
        public ?int $correctChoice = null,
    ) {}
}

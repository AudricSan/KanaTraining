<?php

namespace App\Exercise;

/** Réponse donnée à une question et son verdict. */
final readonly class AnswerResult
{
    public function __construct(
        public Question $question,
        public string $response,
        public bool $correct,
    ) {}
}

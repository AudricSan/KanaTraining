<?php

namespace App\Exercise;

use InvalidArgumentException;
use LogicException;

/** Session d'exercice : suit questions et réponses, calcule le score. */
final class Session
{
    /** Tailles autorisées ; `null` = session libre (jusqu'à `finish()`). */
    public const SIZES = [10, 20, null];

    /** @var list<AnswerResult> */
    private array $results = [];

    private ?Question $current = null;

    private bool $finished = false;

    private function __construct(
        private readonly QuestionPicker $picker,
        private readonly ?int $size,
        private readonly AnswerChecker $checker,
    ) {}

    /** @throws InvalidArgumentException taille hors 10, 20 ou libre (null) */
    public static function start(QuestionPicker $picker, ?int $size = 10, AnswerChecker $checker = new AnswerChecker): self
    {
        if (! in_array($size, self::SIZES, true)) {
            throw new InvalidArgumentException('Taille de session invalide : 10, 20 ou libre (null).');
        }

        return new self($picker, $size, $checker);
    }

    public function size(): ?int
    {
        return $this->size;
    }

    public function isFinished(): bool
    {
        return $this->finished || ($this->size !== null && count($this->results) >= $this->size);
    }

    /** Question en attente de réponse, ou null si la session est terminée. */
    public function current(): ?Question
    {
        if ($this->isFinished()) {
            return null;
        }

        return $this->current ??= $this->picker->next();
    }

    /**
     * Enregistre la réponse à la question courante : texte saisi, ou texte du choix en QCM / inverse.
     *
     * @throws LogicException session terminée
     */
    public function answer(string $response): AnswerResult
    {
        $question = $this->current() ?? throw new LogicException('La session est terminée.');
        $correct = $this->checker->isCorrect($question, $response);
        $result = new AnswerResult($question, $response, $correct);
        $this->results[] = $result;
        $this->current = null;

        return $result;
    }

    /** Termine une session (utile pour une session libre). */
    public function finish(): void
    {
        $this->finished = true;
    }

    /** @return list<AnswerResult> */
    public function results(): array
    {
        return $this->results;
    }

    public function answeredCount(): int
    {
        return count($this->results);
    }

    public function correctCount(): int
    {
        return count(array_filter($this->results, fn (AnswerResult $r) => $r->correct));
    }

    /** Score = bonnes réponses / questions répondues (0.0 si aucune réponse). */
    public function score(): float
    {
        return $this->results === [] ? 0.0 : $this->correctCount() / count($this->results);
    }

    /**
     * Récapitulatif : les réponses erronées, dans l'ordre.
     *
     * @return list<AnswerResult>
     */
    public function recap(): array
    {
        return array_values(array_filter($this->results, fn (AnswerResult $r) => ! $r->correct));
    }

    /**
     * Nouvelle session limitée aux caractères ratés (un passage par caractère),
     * ou null s'il n'y a aucune erreur.
     */
    public function retryOnErrors(): ?self
    {
        $ids = [];
        foreach ($this->recap() as $result) {
            $ids[$result->question->characterId] = $result->question->characterId;
        }
        if ($ids === []) {
            return null;
        }

        return new self($this->picker->restrictedTo(array_values($ids)), count($ids), $this->checker);
    }
}

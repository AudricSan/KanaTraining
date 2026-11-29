<?php

namespace App\Exercise;

use InvalidArgumentException;
use Random\Randomizer;

/**
 * Tire des caractères actifs sans répétition tant que le set n'est pas épuisé,
 * puis recommence un cycle, et construit la question selon le mode.
 */
final class QuestionPicker
{
    private const CHOICES = 4;

    /** @var list<CharacterItem> caractères actifs (source des distracteurs) */
    private array $pool;

    /** @var list<CharacterItem> caractères pouvant être tirés (sous-ensemble du pool) */
    private array $drawable;

    /** @var list<CharacterItem> file du cycle en cours */
    private array $queue = [];

    private ?CharacterItem $last = null;

    /**
     * @param  list<CharacterItem>  $characters
     * @param  list<int|string>|null  $onlyIds  restreint le tirage à ces caractères (les distracteurs restent pris dans tout le set)
     *
     * @throws InvalidArgumentException aucun caractère actif à tirer
     * @throws NotEnoughChoicesException moins de 4 caractères actifs en mode à choix
     */
    public function __construct(
        array $characters,
        private readonly Mode $mode,
        private readonly Randomizer $random,
        private readonly AnswerChecker $checker = new AnswerChecker,
        ?array $onlyIds = null,
    ) {
        $this->pool = array_values(array_filter($characters, fn (CharacterItem $c) => $c->active));
        $this->drawable = $onlyIds === null
            ? $this->pool
            : array_values(array_filter($this->pool, fn (CharacterItem $c) => in_array($c->id, $onlyIds, true)));

        if ($this->drawable === []) {
            throw new InvalidArgumentException('Aucun caractère actif à tirer.');
        }
        if ($mode->hasChoices() && count($this->pool) < self::CHOICES) {
            throw new NotEnoughChoicesException(sprintf(
                'Le mode « %s » demande au moins %d caractères actifs, %d disponible(s).',
                $mode->value, self::CHOICES, count($this->pool)
            ));
        }
    }

    /**
     * Nouveau tireur limité à ces caractères (relance sur les erreurs), même mode et même aléa.
     *
     * @param  list<int|string>  $ids
     */
    public function restrictedTo(array $ids): self
    {
        return new self($this->pool, $this->mode, $this->random, $this->checker, $ids);
    }

    public function mode(): Mode
    {
        return $this->mode;
    }

    /** Nombre de caractères distincts tirables. */
    public function size(): int
    {
        return count($this->drawable);
    }

    public function next(): Question
    {
        if ($this->queue === []) {
            $this->queue = $this->newCycle();
        }
        $item = array_shift($this->queue);
        $this->last = $item;

        return $this->build($item);
    }

    /**
     * Point d'extension pour la pondération (jalon M5) : aujourd'hui poids égaux,
     * donc simple permutation. Une pondération remplacera ce tirage.
     *
     * @return list<CharacterItem>
     */
    protected function newCycle(): array
    {
        $cycle = $this->random->shuffleArray($this->drawable);
        // Évite d'enchaîner le même caractère à la jonction de deux cycles.
        if (count($cycle) > 1 && $this->last !== null && $cycle[0]->id === $this->last->id) {
            [$cycle[0], $cycle[count($cycle) - 1]] = [$cycle[count($cycle) - 1], $cycle[0]];
        }

        return $cycle;
    }

    private function build(CharacterItem $item): Question
    {
        if ($this->mode === Mode::Saisie) {
            return new Question($item->id, $this->mode, $item->character, [], $this->checker->acceptedAnswers($item));
        }

        $inverse = $this->mode === Mode::Inverse;
        $correct = $inverse ? $item->character : $this->label($item);
        $texts = [$correct];
        $seen = [$correct => true];
        $itemReadings = $this->normalizedReadings($item);
        $itemLabel = $this->checker->normalize($this->label($item));

        foreach ($this->random->shuffleArray($this->pool) as $other) {
            if (count($texts) === self::CHOICES) {
                break;
            }
            if ($other->id === $item->id) {
                continue;
            }
            $text = $inverse ? $other->character : $this->label($other);
            $otherLabel = $this->checker->normalize($this->label($other));
            // Écarte les doublons de texte et les distracteurs aussi « justes » que la bonne réponse
            // (deux caractères partageant une lecture).
            if (isset($seen[$text])
                || in_array($otherLabel, $itemReadings, true)
                || in_array($itemLabel, $this->normalizedReadings($other), true)) {
                continue;
            }
            $seen[$text] = true;
            $texts[] = $text;
        }

        if (count($texts) < self::CHOICES) {
            throw new NotEnoughChoicesException(sprintf(
                'Impossible de composer %d choix distincts pour « %s ».', self::CHOICES, $item->character
            ));
        }

        $choices = $this->random->shuffleArray($texts);
        $index = array_search($correct, $choices, true);

        return new Question($item->id, $this->mode, $inverse ? $this->label($item) : $item->character, $choices, [$correct], $index);
    }

    /** Lecture affichée : premier romaji (canonique), ou première lecture on/kun d'un kanji. */
    private function label(CharacterItem $item): string
    {
        if ($item->isKana()) {
            return $item->readings['romaji'][0];
        }
        foreach (array_merge($item->readings['on'] ?? [], $item->readings['kun'] ?? []) as $reading) {
            $clean = str_replace(['-', '.'], '', $reading);
            if ($clean !== '') {
                return $clean;
            }
        }

        return $item->meanings[0] ?? $item->character;
    }

    /** @return list<string> */
    private function normalizedReadings(CharacterItem $item): array
    {
        return array_map($this->checker->normalize(...), $this->checker->readings($item));
    }
}

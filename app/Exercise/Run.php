<?php

namespace App\Exercise;

use InvalidArgumentException;
use LogicException;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Déroulement d'un exercice reconstruit par rejeu (PLAN.md, D12).
 *
 * L'état persistable ne contient que la configuration, la graine et les réponses par étape
 * (étape 0 = session initiale, puis une étape par relance sur les erreurs). La `Session` du moteur
 * est recréée par rejeu : même graine + mêmes réponses = même état. Aucune dépendance HTTP ni base.
 *
 * Forme de l'état :
 * `['config' => ['set_keys' => list<string>, 'mode' => string, 'size' => 10|20|null, 'seed' => int,
 *               'locale' => string (optionnel : langue des significations figée au départ, PLAN.md D40),
 *               'weights' => array<int, float> (optionnel : poids figés au départ, PLAN.md D15)],
 *   'steps' => list<['answers' => list<string>, 'finished' => bool]>]`
 */
final class Run
{
    /** @var list<Session> une session par étape, la dernière est la courante */
    private array $sessions = [];

    /**
     * @param  array<string, mixed>  $config
     * @param  list<array{answers: list<string>, finished: bool}>  $steps
     * @param  list<CharacterItem>  $characters
     */
    private function __construct(private readonly array $config, private array $steps, private readonly array $characters)
    {
        $this->replay();
    }

    /**
     * Nouvel exercice.
     *
     * @param  array{set_keys: list<string>, mode: string, size: int|null, seed: int}  $config
     * @param  list<CharacterItem>  $characters
     *
     * @throws InvalidArgumentException configuration ou jeu de caractères inutilisable
     * @throws NotEnoughChoicesException moins de 4 caractères actifs en mode à choix
     */
    public static function start(array $config, array $characters): self
    {
        $run = new self($config, [['answers' => [], 'finished' => false]], $characters);
        $run->session()->current(); // révèle tout de suite un jeu de choix impossible

        return $run;
    }

    /**
     * Reconstruit depuis un état persisté.
     *
     * @param  array<string, mixed>  $state
     * @param  list<CharacterItem>  $characters
     *
     * @throws InvalidArgumentException état corrompu
     */
    public static function fromState(array $state, array $characters): self
    {
        $config = $state['config'] ?? null;
        $steps = $state['steps'] ?? null;
        if (! is_array($config) || ! is_array($steps) || $steps === []
            || ! isset($config['mode'], $config['seed'], $config['set_keys']) || ! array_key_exists('size', $config)
            || Mode::tryFrom((string) $config['mode']) === null) {
            throw new InvalidArgumentException("État d'exercice invalide.");
        }

        try {
            return new self($config, array_values($steps), $characters);
        } catch (LogicException $e) { // réponse en trop pour une session terminée
            throw new InvalidArgumentException("État d'exercice incohérent.", 0, $e);
        }
    }

    /** @return array{config: array<string, mixed>, steps: list<array{answers: list<string>, finished: bool}>} */
    public function state(): array
    {
        return ['config' => $this->config, 'steps' => $this->steps];
    }

    /** Index de l'étape courante (0 = session initiale). */
    public function stepIndex(): int
    {
        return count($this->steps) - 1;
    }

    public function session(): Session
    {
        return $this->sessions[$this->stepIndex()];
    }

    /** Nombre de réponses déjà données dans l'étape courante (sert à repérer les envois périmés). */
    public function answered(): int
    {
        return $this->session()->answeredCount();
    }

    public function mode(): Mode
    {
        return Mode::from($this->config['mode']);
    }

    /** Enregistre la réponse à la question courante. */
    public function answer(string $response): AnswerResult
    {
        $result = $this->session()->answer($response);
        $this->steps[$this->stepIndex()]['answers'][] = $response;

        return $result;
    }

    /** Termine l'étape courante (session libre). */
    public function finish(): void
    {
        $this->session()->finish();
        $this->steps[$this->stepIndex()]['finished'] = true;
    }

    /** Ouvre une étape limitée aux caractères ratés ; false s'il n'y a rien à rejouer. */
    public function retryOnErrors(): bool
    {
        $session = $this->session();
        if (! $session->isFinished() || ($next = $session->retryOnErrors()) === null) {
            return false;
        }
        $this->sessions[] = $next;
        $this->steps[] = ['answers' => [], 'finished' => false];

        return true;
    }

    private function replay(): void
    {
        $random = new Randomizer(new Mt19937((int) $this->config['seed']));
        $weights = $this->config['weights'] ?? null;
        $picker = new QuestionPicker(
            $this->characters, Mode::from($this->config['mode']), $random,
            weights: is_array($weights) ? $weights : null,
        );
        $session = Session::start($picker, $this->config['size']);

        $last = count($this->steps) - 1;
        foreach ($this->steps as $i => $step) {
            foreach ($step['answers'] as $response) {
                $session->answer((string) $response);
            }
            if ($step['finished']) {
                $session->finish();
            }
            $this->sessions[$i] = $session;
            if ($i < $last) {
                $session = $session->retryOnErrors()
                    ?? throw new InvalidArgumentException('Étape de relance sans erreur à rejouer.');
            }
        }
    }
}

<?php

namespace App\Http\Controllers;

use App\Exercise\NotEnoughChoicesException;
use App\Exercise\Run;
use App\Http\Requests\StartExerciseRequest;
use App\Models\CharacterSet;
use App\Progress\ProgressReader;
use App\Progress\ProgressRecorder;
use App\Services\ExerciseCharacters;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use InvalidArgumentException;

/**
 * Contrôleur mince : l'état de l'exercice (configuration, graine, réponses) vit en session Laravel,
 * la `Session` du moteur est reconstruite par rejeu dans `Run` à chaque requête (PLAN.md, D12).
 */
class ExerciseController extends Controller
{
    private const KEY = 'exercise';

    /** Étape => horodatage ISO du début de l'étape (pour tous les visiteurs). */
    private const STARTED = 'exercise_started';

    /** Liste des étapes déjà enregistrées comme session. */
    private const RECORDED = 'exercise_recorded';

    private const EXPIRED = 'Ta session a expiré : choisis de nouveau tes caractères pour recommencer.';

    public function __construct(
        private readonly ExerciseCharacters $characters,
        private readonly ProgressRecorder $recorder,
        private readonly ProgressReader $reader,
    ) {}

    /** Accueil : configuration de la session. */
    public function home(): Response
    {
        $sets = CharacterSet::query()
            ->withCount(['characters as active_count' => fn ($q) => $q->where('active', true)])
            ->orderBy('position')
            ->get();

        $groups = [
            'Hiragana' => $sets->where('kind', 'kana')->where('script', 'hiragana'),
            'Katakana' => $sets->where('kind', 'kana')->where('script', 'katakana'),
            'Kanji JLPT' => $sets->where('kind', 'kanji'),
        ];

        return response()->view('exercise.home', ['groups' => array_filter($groups, fn ($g) => $g->isNotEmpty())]);
    }

    /** Démarre une session. */
    public function start(StartExerciseRequest $request): RedirectResponse
    {
        $config = $request->config() + ['seed' => random_int(1, 2147483647)];
        $items = $this->characters->load($config['set_keys']);

        // Connecté : poids de tirage figés au départ (rejeu déterministe, PLAN.md D15). Invité : poids égaux.
        if (Auth::check()) {
            $config['weights'] = $this->reader->weightsFor(Auth::user(), array_map(fn ($c) => $c->id, $items));
        }

        try {
            $run = Run::start($config, $items);
        } catch (NotEnoughChoicesException) {
            $active = count(array_filter($items, fn ($c) => $c->active));

            return back()->withInput()->withErrors(['set_keys' => sprintf(
                'Ce mode demande au moins 4 caractères actifs ; les jeux choisis en contiennent %d. Ajoute un jeu ou choisis le mode « saisie ».',
                $active
            )]);
        } catch (InvalidArgumentException) {
            return back()->withInput()->withErrors(['set_keys' => 'Les jeux choisis ne contiennent aucun caractère actif.']);
        }

        $this->save($run);
        // Nouveau départ : l'heure de début de l'étape 0 est mémorisée, rien n'est encore enregistré.
        Session::put(self::STARTED, [0 => now()->toIso8601String()]);
        Session::put(self::RECORDED, []);

        return redirect()->route('exercise.show');
    }

    /** Question courante, ou retour immédiat après une réponse (flash). */
    public function show(): Response|RedirectResponse
    {
        if (($run = $this->run()) === null) {
            return $this->expired();
        }

        if (($feedback = Session::get('feedback')) !== null) {
            return response()->view('exercise.feedback', [
                'feedback' => $feedback,
                'etape' => $run->stepIndex(),
                'size' => $run->session()->size(),
                'finished' => $run->session()->isFinished(),
            ]);
        }
        if ($run->session()->isFinished()) {
            return redirect()->route('exercise.recap');
        }

        return response()->view('exercise.question', [
            'question' => $run->session()->current(),
            'etape' => $run->stepIndex(),
            'rang' => $run->answered(),
            'size' => $run->session()->size(),
        ]);
    }

    public function answer(Request $request): RedirectResponse
    {
        if (($run = $this->run()) === null) {
            return $this->expired();
        }

        // Envoi périmé (rechargement, double clic) : on ignore la réponse.
        if ($this->isStale($request, $run) || $run->session()->isFinished()) {
            return redirect()->route('exercise.show');
        }

        $question = $run->session()->current();
        if ($question->mode->hasChoices()) {
            $choice = $request->input('choix');
            if (! is_string($choice) || ! ctype_digit($choice) || ! isset($question->choices[(int) $choice])) {
                return redirect()->route('exercise.show')->withErrors(['reponse' => 'Choisis une des réponses proposées.']);
            }
            $response = $question->choices[(int) $choice];
        } else {
            $response = trim((string) $request->input('reponse', ''));
            if ($response === '') {
                return redirect()->route('exercise.show')->withErrors(['reponse' => 'Saisis une réponse.']);
            }
        }

        $rank = $run->answered();
        $result = $run->answer($response);
        $this->save($run);
        if (Auth::check()) {
            $this->recorder->recordAnswer(Auth::user(), (int) $question->characterId, $result->correct);
            $this->recordStepIfFinished($run);
        }

        return redirect()->route('exercise.show')->with('feedback', [
            'prompt' => $question->prompt,
            'response' => $result->response,
            'correct' => $result->correct,
            'expected' => $question->acceptedAnswers,
            'inverse' => $question->mode->value === 'inverse',
            // Pour le balisage invité (progression en localStorage) : identifiant d'événement unique.
            'characterId' => (int) $question->characterId,
            'rang' => $rank,
            'seed' => $run->state()['config']['seed'],
        ]);
    }

    /** Termine une session libre. */
    public function finish(Request $request): RedirectResponse
    {
        if (($run = $this->run()) === null) {
            return $this->expired();
        }
        if ($run->session()->size() === null && ! $this->isStale($request, $run, false)) {
            $run->finish();
            $this->save($run);
            if (Auth::check()) {
                $this->recordStepIfFinished($run);
            }

            return redirect()->route('exercise.recap');
        }

        return redirect()->route('exercise.show');
    }

    public function recap(): Response|RedirectResponse
    {
        if (($run = $this->run()) === null) {
            return $this->expired();
        }
        $session = $run->session();
        if (! $session->isFinished()) {
            return redirect()->route('exercise.show');
        }

        $step = $run->stepIndex();
        $startedAt = Session::get(self::STARTED.'.'.$step);

        return response()->view('exercise.recap', [
            'answered' => $session->answeredCount(),
            'correct' => $session->correctCount(),
            'percent' => (int) round($session->score() * 100),
            'mistakes' => $session->recap(),
            'etape' => $step,
            'mode' => $run->mode()->value,
            'size' => $session->size(),
            'startedAt' => $startedAt ? Carbon::parse($startedAt)->toIso8601String() : now()->toIso8601String(),
            'endedAt' => now()->toIso8601String(),
            'eventKey' => $run->state()['config']['seed'].':'.$step.':session',
        ]);
    }

    /** Relance sur les erreurs. */
    public function retry(Request $request): RedirectResponse
    {
        if (($run = $this->run()) === null) {
            return $this->expired();
        }
        if ($this->isStale($request, $run, false)) {
            return redirect()->route('exercise.show');
        }
        if (! $run->retryOnErrors()) {
            return redirect()->route('exercise.recap');
        }
        $this->save($run);
        Session::put(self::STARTED.'.'.$run->stepIndex(), now()->toIso8601String());

        return redirect()->route('exercise.show');
    }

    /** Reconstruit le déroulement depuis la session Laravel ; null si absent ou corrompu. */
    private function run(): ?Run
    {
        $state = Session::get(self::KEY);
        if (! is_array($state) || ! is_array($state['config']['set_keys'] ?? null)) {
            return null;
        }

        try {
            return Run::fromState($state, $this->characters->load($state['config']['set_keys']));
        } catch (InvalidArgumentException|NotEnoughChoicesException) {
            Session::forget(self::KEY);

            return null;
        }
    }

    private function save(Run $run): void
    {
        Session::put(self::KEY, $run->state());
    }

    /** Enregistre l'étape comme session si elle est terminée, une seule fois par étape. */
    private function recordStepIfFinished(Run $run): void
    {
        $step = $run->stepIndex();
        $session = $run->session();
        $recorded = Session::get(self::RECORDED, []);
        if (! $session->isFinished() || in_array($step, $recorded, true)) {
            return;
        }

        $startedAt = Session::get(self::STARTED.'.'.$step);
        $this->recorder->recordSession(
            Auth::user(),
            $run->mode(),
            $session->size(),
            $startedAt ? Carbon::parse($startedAt) : now(),
            now(),
            $session->answeredCount(),
            $session->correctCount(),
        );
        Session::put(self::RECORDED, [...$recorded, $step]);
    }

    private function expired(): RedirectResponse
    {
        Session::forget(self::KEY);

        return redirect()->route('home')->withErrors(['session' => self::EXPIRED]);
    }

    /** Vrai si le formulaire ne correspond plus à l'étape (et au rang) courants. */
    private function isStale(Request $request, Run $run, bool $withRank = true): bool
    {
        $etape = $request->input('etape');
        $rang = $request->input('rang');

        if (! is_string($etape) || $etape !== (string) $run->stepIndex()) {
            return true;
        }

        return $withRank && (! is_string($rang) || $rang !== (string) $run->answered());
    }
}

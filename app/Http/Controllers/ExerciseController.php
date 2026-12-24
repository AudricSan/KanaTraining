<?php

namespace App\Http\Controllers;

use App\Exercise\HomeCatalog;
use App\Exercise\Mode;
use App\Exercise\NotEnoughChoicesException;
use App\Exercise\Question;
use App\Exercise\Run;
use App\Http\Requests\StartExerciseRequest;
use App\Models\CharacterSet;
use App\Progress\ProgressReader;
use App\Progress\ProgressRecorder;
use App\Services\ExerciseCharacters;
use App\Support\Japanese;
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
    /** Clé de traduction du message de session expirée (affiché sur l'accueil par `exercise/home`). */
    public const EXPIRED = 'Ta session a expiré : choisis de nouveau tes caractères pour recommencer.';

    private const KEY = 'exercise';

    /** Étape => horodatage ISO du début de l'étape (pour tous les visiteurs). */
    private const STARTED = 'exercise_started';

    /** Liste des étapes déjà enregistrées comme session. */
    private const RECORDED = 'exercise_recorded';

    public function __construct(
        private readonly ExerciseCharacters $characters,
        private readonly ProgressRecorder $recorder,
        private readonly ProgressReader $reader,
    ) {}

    /** Accueil : objectifs prêts à lancer, reprise (compte connecté) et personnalisation de la session. */
    public function home(): Response
    {
        $sets = CharacterSet::query()
            ->withCount(['characters as active_count' => fn ($q) => $q->where('active', true)])
            ->with('sampleCharacters')
            ->orderBy('position')
            ->get();
        $catalog = new HomeCatalog($sets);

        $selected = old('set_keys', $catalog->defaultKeys());

        return response()->view('exercise.home', [
            'goals' => $catalog->goals(),
            'groups' => $catalog->groups(),
            'resume' => $catalog->resume(Auth::user()),
            'selected' => is_array($selected) ? array_map('strval', $selected) : [],
            'mode' => (Mode::tryFrom((string) old('mode', 'saisie')) ?? Mode::Saisie)->value,
            'size' => in_array((string) old('size', '10'), ['10', '20', 'libre'], true) ? (string) old('size', '10') : '10',
            // Après une saisie renvoyée (erreur de validation), la personnalisation reste ouverte.
            'customOpen' => old('set_keys') !== null || old('mode') !== null,
            'hasSets' => $sets->isNotEmpty(),
        ]);
    }

    /** Démarre une session. */
    public function start(StartExerciseRequest $request): RedirectResponse
    {
        // La langue des significations est figée au départ, comme les poids : le rejeu compare les réponses déjà
        // données aux mêmes réponses acceptées, même si le visiteur change de langue ensuite (PLAN.md D40).
        $config = $request->config() + ['seed' => random_int(1, 2147483647), 'locale' => app()->getLocale()];
        $items = $this->characters->load($config['set_keys'], $config['locale']);

        // Connecté : poids de tirage figés au départ (rejeu déterministe, PLAN.md D15). Invité : poids égaux.
        if (Auth::check()) {
            $config['weights'] = $this->reader->weightsFor(Auth::user(), array_map(fn ($c) => $c->id, $items));
        }

        try {
            $run = Run::start($config, $items);
        } catch (NotEnoughChoicesException) {
            $active = count(array_filter($items, fn ($c) => $c->active));

            return back()->withInput()->withErrors(['set_keys' => __(
                'Ce mode demande au moins 4 caractères actifs ; les jeux choisis en contiennent :count. Ajoute un jeu ou choisis le mode « saisie ».',
                ['count' => $active]
            )]);
        } catch (InvalidArgumentException) {
            return back()->withInput()->withErrors(['set_keys' => __('Les jeux choisis ne contiennent aucun caractère actif.')]);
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

        $question = $run->session()->current();

        return response()->view('exercise.question', [
            'question' => $question,
            'romaji' => $this->isRomaji($question),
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
        $chosen = null;
        if ($question->mode->hasChoices()) {
            $choice = $request->input('choix');
            if (! is_string($choice) || ! ctype_digit($choice) || ! isset($question->choices[(int) $choice])) {
                return redirect()->route('exercise.show')->withErrors(['reponse' => __('Choisis une des réponses proposées.')]);
            }
            $chosen = (int) $choice;
            $response = $question->choices[$chosen];
        } else {
            $response = trim((string) $request->input('reponse', ''));
            if ($response === '') {
                return redirect()->route('exercise.show')->withErrors(['reponse' => __('Écris une réponse avant de valider.')]);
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
            'mode' => $question->mode->value,
            'choices' => $question->choices,
            'correctChoice' => $question->correctChoice,
            'chosen' => $chosen,
            'romaji' => $this->isRomaji($question),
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

    /** Vrai si les lectures de la question sont du romaji (question portant sur un kana) : sert à la balise `lang`. */
    private function isRomaji(Question $question): bool
    {
        $kana = $question->mode === Mode::Inverse
            ? ($question->choices[$question->correctChoice] ?? '')
            : $question->prompt;

        return Japanese::isKana($kana);
    }

    /** Reconstruit le déroulement depuis la session Laravel ; null si absent ou corrompu. */
    private function run(): ?Run
    {
        $state = Session::get(self::KEY);
        if (! is_array($state) || ! is_array($state['config']['set_keys'] ?? null)) {
            return null;
        }

        // Session commencée avant D40 : pas de langue figée, on garde la langue courante.
        $locale = $state['config']['locale'] ?? null;

        try {
            return Run::fromState($state, $this->characters->load($state['config']['set_keys'], is_string($locale) ? $locale : null));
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
            // Seule l'étape 0 couvre les jeux choisis ; une relance sur les erreurs a une taille propre (reprise impossible).
            $step === 0 ? $run->state()['config']['set_keys'] : null,
        );
        Session::put(self::RECORDED, [...$recorded, $step]);
    }

    private function expired(): RedirectResponse
    {
        Session::forget(self::KEY);

        return redirect()->route('home')->withErrors(['session' => __(self::EXPIRED)]);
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

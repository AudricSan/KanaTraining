<?php

namespace App\Http\Requests;

use App\Exercise\Mode;
use App\Models\Character;
use Carbon\Carbon;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Import de la progression d'un invité (PLAN.md, D14). Le client n'est pas fiable : tout est revalidé.
 *
 * Choix hors plan : un import sans aucune statistique ni session est refusé (422, « rien à importer »),
 * un corps de plus de 256 Ko est refusé avec 413, les champs en trop sont ignorés (jamais transmis à l'importeur),
 * les dates doivent tomber entre 2000-01-01 et maintenant + 1 minute (tolérance d'horloge),
 * un caractère inconnu ou désactivé est ignoré sans bloquer le reste (D40), et chaque statistique
 * accepte en option `last_answered_at` / `last_correct` (nécessaires à l'importeur pour la « dernière réponse »).
 */
class ImportProgressRequest extends FormRequest
{
    public const MAX_BYTES = 256 * 1024;

    public const MAX_STATS = 1000;

    public const MAX_SESSIONS = 200;

    /** @var array<int, int> identifiants existants et actifs parmi ceux reçus (en clés), remplis par la validation */
    private array $knownIds = [];

    private const ISO_8601 = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d{1,9})?(Z|[+-]\d{2}:\d{2})$/';

    public function authorize(): bool
    {
        return true;
    }

    /** Refuse un corps trop gros avant toute analyse (le `Content-Length` est déclaratif, on mesure le corps reçu). */
    protected function prepareForValidation(): void
    {
        if (strlen($this->getContent()) > self::MAX_BYTES) {
            throw new HttpResponseException(response()->json(['message' => 'Progression trop volumineuse.'], 413));
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'import_id' => ['required', 'string', 'uuid:4'],
            // `present` et non `required` : un objet JSON vide est légitime quand seules les sessions sont envoyées.
            'stats' => ['present', 'array', 'max:'.self::MAX_STATS],
            'sessions' => ['present', 'array', 'max:'.self::MAX_SESSIONS],
            'sessions.*' => ['array'],
            'sessions.*.mode' => ['required', 'string', Rule::enum(Mode::class)],
            'sessions.*.size' => ['present', 'nullable', Rule::in(['10', '20'])],
            'sessions.*.started_at' => ['required', 'string', 'regex:'.self::ISO_8601],
            'sessions.*.ended_at' => ['required', 'string', 'regex:'.self::ISO_8601],
            'sessions.*.answered' => ['required', 'integer', 'between:0,1000'],
            'sessions.*.correct' => ['required', 'integer', 'min:0', 'lte:sessions.*.answered'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'stats.max' => 'Trop de caractères dans la progression importée.',
            'sessions.max' => 'Trop de sessions dans la progression importée.',
            'sessions.*.correct.lte' => 'Le nombre de réussites dépasse le nombre de réponses.',
        ];
    }

    /** @return array<int, callable> */
    public function after(): array
    {
        return [function (ValidatorContract $validator) {
            /** @var \Illuminate\Validation\Validator $validator */
            $data = $validator->getData();
            $stats = $data['stats'] ?? null;
            $sessions = $data['sessions'] ?? null;
            if (! is_array($stats) || ! is_array($sessions)) {
                return;
            }

            if ($stats === [] && $sessions === []) {
                $validator->errors()->add('stats', 'Rien à importer.');

                return;
            }
            if (! array_is_list($sessions)) {
                $validator->errors()->add('sessions', 'Les sessions doivent former une liste.');

                return;
            }
            if (count($sessions) <= self::MAX_SESSIONS) {
                $this->checkSessionDates($validator, $sessions);
            }
            // Pas de parcours ni de requête pour un corps déjà hors limites.
            if (count($stats) <= self::MAX_STATS) {
                $this->checkStats($validator, $stats);
            }
        }];
    }

    /** @param array<mixed> $sessions */
    private function checkSessionDates(ValidatorContract $validator, array $sessions): void
    {
        foreach ($sessions as $index => $session) {
            if (! is_array($session)) {
                continue;
            }
            $dates = [];
            foreach (['started_at', 'ended_at'] as $field) {
                $value = $session[$field] ?? null;
                if (! is_string($value) || ! preg_match(self::ISO_8601, $value)) {
                    continue; // format déjà signalé par les règles
                }
                $dates[$field] = $this->parseDate($value);
                if ($dates[$field] === null) {
                    $validator->errors()->add("sessions.$index.$field", 'Date invalide ou hors limites.');
                }
            }
            if (isset($dates['started_at'], $dates['ended_at']) && $dates['started_at']->greaterThan($dates['ended_at'])) {
                $validator->errors()->add("sessions.$index.started_at", 'Le début de la session doit précéder sa fin.');
            }
        }
    }

    /** @param array<mixed> $stats */
    private function checkStats(ValidatorContract $validator, array $stats): void
    {
        $ids = [];
        foreach ($stats as $key => $entry) {
            // Une clé JSON entière canonique devient un `int` PHP ; « 007 », « 1.5 », « -3 » ou une liste restent refusées.
            if (! is_int($key) || $key < 1 || ! is_array($entry)) {
                $validator->errors()->add('stats', 'Identifiant de caractère invalide.');

                return;
            }
            $entryValidator = Validator::make($entry, [
                'attempts' => ['required', 'integer', 'between:0,100000'],
                'successes' => ['required', 'integer', 'min:0', 'lte:attempts'],
                'last_answered_at' => ['nullable', 'string', 'regex:'.self::ISO_8601],
                'last_correct' => ['nullable', 'boolean'],
            ]);
            if ($entryValidator->fails() || (isset($entry['last_answered_at']) && $this->parseDate($entry['last_answered_at']) === null)) {
                $validator->errors()->add('stats', "Statistiques invalides pour le caractère $key.");

                return;
            }
            $ids[] = $key;
        }

        // Une seule requête pour tous les identifiants. Un caractère retiré du jeu depuis la visite de l'invité ne doit
        // pas faire refuser tout l'import (que le navigateur renverrait à chaque page) : importData() l'écarte.
        if ($ids !== []) {
            $this->knownIds = Character::whereIn('id', $ids)->where('active', true)->pluck('id')->flip()->all();
        }
    }

    /** Date ISO 8601 comprise entre 2000-01-01 et maintenant + 1 minute ; null sinon. */
    private function parseDate(mixed $value): ?Carbon
    {
        if (! is_string($value) || ! preg_match(self::ISO_8601, $value)) {
            return null;
        }
        try {
            $date = Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }

        return $date->between(Carbon::create(2000, 1, 1, 0, 0, 0, 'UTC'), now()->addMinute()) ? $date : null;
    }

    /**
     * Données nettoyées pour l'importeur : uniquement les champs connus, typés. À appeler après validation.
     *
     * @return array{0: array<int, array<string, mixed>>, 1: array<int, array<string, mixed>>}
     */
    public function importData(): array
    {
        $stats = [];
        foreach (array_intersect_key($this->input('stats'), $this->knownIds) as $id => $entry) {
            $stats[(int) $id] = [
                'attempts' => (int) $entry['attempts'],
                'successes' => (int) $entry['successes'],
                'last_answered_at' => $entry['last_answered_at'] ?? null,
                'last_correct' => isset($entry['last_correct']) ? filter_var($entry['last_correct'], FILTER_VALIDATE_BOOLEAN) : null,
            ];
        }

        $sessions = [];
        foreach ($this->input('sessions') as $session) {
            $sessions[] = [
                'mode' => (string) $session['mode'],
                'size' => isset($session['size']) ? (int) $session['size'] : null,
                'started_at' => $session['started_at'],
                'ended_at' => $session['ended_at'],
                'answered' => (int) $session['answered'],
                'correct' => (int) $session['correct'],
            ];
        }

        return [$stats, $sessions];
    }
}

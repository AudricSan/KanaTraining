<?php

namespace App\Http\Requests;

use App\Exercise\Mode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Configuration d'une session d'exercice (écran d'accueil). */
class StartExerciseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'set_keys' => ['required', 'array', 'min:1'],
            'set_keys.*' => ['string', Rule::exists('character_sets', 'key')],
            'mode' => ['required', Rule::enum(Mode::class)],
            'size' => ['required', Rule::in(['10', '20', 'libre'])],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'set_keys.required' => 'Choisis au moins un jeu de caractères.',
            'set_keys.min' => 'Choisis au moins un jeu de caractères.',
            'set_keys.*.exists' => "Un des jeux choisis n'existe pas.",
            'mode.required' => 'Choisis un mode.',
            'mode.enum' => "Ce mode n'existe pas.",
            'size.required' => 'Choisis une taille de session.',
            'size.in' => 'La taille de la session doit être 10, 20 ou libre.',
        ];
    }

    /** @return array{set_keys: list<string>, mode: string, size: int|null} */
    public function config(): array
    {
        $keys = array_values(array_unique($this->validated('set_keys')));
        sort($keys);
        $size = $this->validated('size');

        return [
            'set_keys' => $keys,
            'mode' => $this->validated('mode'),
            'size' => $size === 'libre' ? null : (int) $size,
        ];
    }
}

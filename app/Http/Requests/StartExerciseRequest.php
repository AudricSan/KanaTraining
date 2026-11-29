<?php

namespace App\Http\Requests;

use App\Exercise\Mode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Configuration d'une session d'exercice (écran d'accueil : objectifs et personnalisation). */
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
            'set_keys.required' => __('Choisis au moins un jeu de caractères.'),
            'set_keys.min' => __('Choisis au moins un jeu de caractères.'),
            'set_keys.*.exists' => __("Un des jeux choisis n'existe pas."),
            'mode.required' => __('Choisis un mode.'),
            'mode.enum' => __("Ce mode n'existe pas."),
            'size.required' => __('Choisis une taille de session.'),
            'size.in' => __('La taille de la session doit être 10, 20 ou libre.'),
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

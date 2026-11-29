<?php

namespace App\Exercise;

/** Mode d'exercice (PLAN.md, D10). */
enum Mode: string
{
    /** Caractère affiché, l'utilisateur tape la lecture. */
    case Saisie = 'saisie';

    /** Caractère affiché, 4 choix de lecture dont 1 bonne. */
    case Qcm = 'qcm';

    /** Lecture affichée, 4 caractères au choix. */
    case Inverse = 'inverse';

    /** Vrai si la question propose des choix. */
    public function hasChoices(): bool
    {
        return $this !== self::Saisie;
    }
}

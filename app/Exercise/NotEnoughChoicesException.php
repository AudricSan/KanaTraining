<?php

namespace App\Exercise;

use RuntimeException;

/** Pas assez de caractères distincts pour composer 4 choix (QCM / inverse). */
final class NotEnoughChoicesException extends RuntimeException {}

<?php

namespace App\Support;

use Random\Randomizer;

/**
 * Choix de la pose de mascotte (PLAN.md D25, D26) : renvoie le chemin public d'un PNG exporté
 * (`assets/img/mascot/<jeu>/<contexte>.png`). Sans HTTP : l'aléa et le dossier de base sont injectables.
 *
 * - « mix » : jeu tiré au hasard à chaque appel, sans persistance ;
 * - un jeu précis : ce jeu, sauf si le fichier manque pour ce contexte ;
 * - repli sur l'autre jeu, puis `null` (rien n'est affiché).
 */
class Mascot
{
    public const DIR = 'assets/img/mascot';

    /**
     * @param  list<string>  $sets  Jeux disponibles (noms de sous-dossiers).
     * @param  string  $mode  « mix » ou le nom d'un jeu.
     * @param  string  $publicPath  Dossier public contenant `assets/img/mascot/`.
     */
    public function __construct(
        private readonly Randomizer $random,
        private readonly array $sets,
        private readonly string $mode,
        private readonly string $publicPath,
    ) {}

    /** Chemin public relatif de la pose, ou `null` si le contexte est invalide ou le fichier absent. */
    public function path(string $context): ?string
    {
        // Identifiant simple uniquement : jamais de chemin libre (pas de traversée).
        if (preg_match('/\A[a-z0-9_]+\z/', $context) !== 1) {
            return null;
        }

        foreach ($this->order() as $set) {
            $path = self::DIR.'/'.$set.'/'.$context.'.png';
            if (is_file($this->publicPath.'/'.$path)) {
                return $path;
            }
        }

        return null;
    }

    /**
     * Chemin et dimensions du PNG, pour réserver la place dans la mise en page.
     *
     * @return array{path: string, width: int, height: int}|null
     */
    public function image(string $context): ?array
    {
        $path = $this->path($context);
        $size = $path === null ? false : @getimagesize($this->publicPath.'/'.$path);

        return $size === false ? null : ['path' => $path, 'width' => $size[0], 'height' => $size[1]];
    }

    /**
     * Jeux à essayer, dans l'ordre : le jeu figé puis les autres, ou tous dans un ordre aléatoire en « mix ».
     *
     * @return list<string>
     */
    private function order(): array
    {
        if (in_array($this->mode, $this->sets, true)) {
            return [$this->mode, ...array_values(array_diff($this->sets, [$this->mode]))];
        }

        return $this->random->shuffleArray(array_values($this->sets));
    }
}

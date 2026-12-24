<?php

namespace Tests\Unit;

use App\Support\Mascot;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

/** Choix de la mascotte (PLAN.md D25, D26), sans HTTP : dossier public temporaire et aléa à graine fixe. */
class MascotTest extends TestCase
{
    private string $public;

    protected function setUp(): void
    {
        $this->public = sys_get_temp_dir().'/mascot-test-'.bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        foreach (glob($this->public.'/assets/img/mascot/*/*') ?: [] as $file) {
            unlink($file);
        }
        foreach (glob($this->public.'/assets/img/mascot/*', GLOB_ONLYDIR) ?: [] as $dir) {
            rmdir($dir);
        }
        foreach (['/assets/img/mascot', '/assets/img', '/assets', ''] as $dir) {
            @rmdir($this->public.$dir);
        }
    }

    /** Crée une petite image PNG pour chaque jeu listé. */
    private function files(string $context, array $sets): void
    {
        foreach ($sets as $set) {
            $dir = $this->public.'/assets/img/mascot/'.$set;
            @mkdir($dir, 0777, true);
            imagepng(imagecreatetruecolor(3, 5), $dir.'/'.$context.'.png');
        }
    }

    private function mascot(string $mode, int $seed = 1): Mascot
    {
        return new Mascot(new Randomizer(new Mt19937($seed)), ['kitsune', 'tanuki'], $mode, $this->public);
    }

    public function test_mode_fige_renvoie_toujours_ce_jeu(): void
    {
        $this->files('heureux', ['kitsune', 'tanuki']);

        foreach (['kitsune', 'tanuki'] as $set) {
            $mascot = $this->mascot($set);
            for ($i = 0; $i < 20; $i++) {
                $this->assertSame("assets/img/mascot/$set/heureux.png", $mascot->path('heureux'));
            }
        }
    }

    public function test_mix_est_deterministe_avec_une_graine_et_produit_les_deux_jeux(): void
    {
        $this->files('heureux', ['kitsune', 'tanuki']);

        $draw = function (int $seed): array {
            $mascot = $this->mascot('mix', $seed);

            return array_map(fn () => $mascot->path('heureux'), range(1, 60));
        };

        $this->assertSame($draw(42), $draw(42));
        $sets = array_unique(array_map(fn ($p) => explode('/', $p)[3], $draw(42)));
        sort($sets);
        $this->assertSame(['kitsune', 'tanuki'], $sets);
    }

    public function test_mode_inconnu_vaut_mix(): void
    {
        $this->files('heureux', ['kitsune', 'tanuki']);
        $mascot = $this->mascot('nimporte', 3);

        $sets = array_unique(array_map(fn () => explode('/', $mascot->path('heureux'))[3], range(1, 60)));
        $this->assertCount(2, $sets);
    }

    public function test_repli_sur_l_autre_jeu_quand_le_fichier_manque(): void
    {
        $this->files('decu', ['tanuki']);

        $this->assertSame('assets/img/mascot/tanuki/decu.png', $this->mascot('kitsune')->path('decu'));
        for ($seed = 1; $seed <= 20; $seed++) {
            $this->assertSame('assets/img/mascot/tanuki/decu.png', $this->mascot('mix', $seed)->path('decu'));
        }
    }

    public function test_null_si_aucun_fichier(): void
    {
        $this->assertNull($this->mascot('mix')->path('decu'));
        $this->assertNull($this->mascot('kitsune')->image('decu'));
    }

    public function test_les_contextes_invalides_sont_refuses(): void
    {
        $this->files('decu', ['kitsune']);
        // Un fichier existant hors du dossier des jeux ne doit jamais être atteignable.
        file_put_contents($this->public.'/x.png', 'x');

        foreach (['', '../x', '..', 'a/b', 'Decu', 'decu.png', "decu\n", 'décu', '..\\x'] as $context) {
            $this->assertNull($this->mascot('kitsune')->path($context), "contexte « $context »");
        }
        $this->assertSame('assets/img/mascot/kitsune/decu.png', $this->mascot('kitsune')->path('decu'));

        unlink($this->public.'/x.png');
    }

    public function test_image_donne_les_dimensions(): void
    {
        $this->files('decu', ['kitsune']);

        $this->assertSame(
            ['path' => 'assets/img/mascot/kitsune/decu.png', 'width' => 3, 'height' => 5],
            $this->mascot('kitsune')->image('decu'),
        );
    }
}

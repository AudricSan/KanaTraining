<?php

namespace Tests\Unit\Exercise;

use App\Exercise\Mode;
use App\Exercise\QuestionPicker;
use App\Exercise\Session;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\TestCase;

class SessionTest extends TestCase
{
    use ExerciseFixtures;

    private function session(?int $size = 10, Mode $mode = Mode::Saisie, int $seed = 1): Session
    {
        return Session::start(new QuestionPicker($this->kana(8), $mode, $this->randomizer($seed)), $size);
    }

    /** Bonne réponse (premier romaji) d'après l'identifiant du caractère. */
    private function good(int $id): string
    {
        return $this->kana(8)[$id - 1]->readings['romaji'][0];
    }

    public function test_tailles_10_et_20_se_terminent_apres_le_bon_nombre_de_questions(): void
    {
        foreach ([10, 20] as $size) {
            $session = $this->session($size);
            while (($q = $session->current()) !== null) {
                $session->answer($this->good($q->characterId));
            }
            $this->assertTrue($session->isFinished());
            $this->assertSame($size, $session->answeredCount());
            $this->assertNull($session->current());
        }
    }

    public function test_taille_invalide_refusee(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->session(15);
    }

    public function test_session_libre_ne_se_termine_que_sur_demande(): void
    {
        $session = $this->session(null);
        for ($i = 0; $i < 30; $i++) {
            $session->answer($this->good($session->current()->characterId));
        }
        $this->assertFalse($session->isFinished());

        $session->finish();

        $this->assertTrue($session->isFinished());
        $this->assertNull($session->current());
        $this->assertSame(30, $session->answeredCount());
    }

    public function test_repondre_apres_la_fin_leve_une_exception(): void
    {
        $session = $this->session(10);
        $session->finish();

        $this->expectException(LogicException::class);

        $session->answer('a');
    }

    public function test_la_question_courante_reste_stable_jusqu_a_la_reponse(): void
    {
        $session = $this->session();

        $this->assertSame($session->current(), $session->current());
    }

    public function test_score_bonnes_sur_repondues(): void
    {
        $session = $this->session(10);
        $this->assertSame(0.0, $session->score());

        for ($i = 0; $i < 4; $i++) {
            $q = $session->current();
            $session->answer($i % 2 === 0 ? $this->good($q->characterId) : 'zzz');
        }

        $this->assertSame(2, $session->correctCount());
        $this->assertSame(4, $session->answeredCount());
        $this->assertSame(0.5, $session->score());
    }

    public function test_recap_liste_les_erreurs(): void
    {
        $session = $this->session(10);
        $first = $session->current();
        $session->answer('zzz');
        $session->answer($this->good($session->current()->characterId));

        $recap = $session->recap();

        $this->assertCount(1, $recap);
        $this->assertSame($first, $recap[0]->question);
        $this->assertSame('zzz', $recap[0]->response);
        $this->assertFalse($recap[0]->correct);
    }

    public function test_session_en_mode_qcm_corrige_par_choix(): void
    {
        $session = $this->session(10, Mode::Qcm);
        $q = $session->current();

        $this->assertTrue($session->answer($q->choices[$q->correctChoice])->correct);

        $q = $session->current();
        $wrong = $q->choices[($q->correctChoice + 1) % 4];
        $this->assertFalse($session->answer($wrong)->correct);
    }

    public function test_relance_sur_les_erreurs_limitee_aux_caracteres_rates(): void
    {
        $session = $this->session(10);
        $missed = [];
        for ($i = 0; $i < 10; $i++) {
            $q = $session->current();
            if ($i < 3) {
                $missed[] = $q->characterId;
                $session->answer('zzz');
            } else {
                $session->answer($this->good($q->characterId));
            }
        }

        $retry = $session->retryOnErrors();

        $this->assertNotNull($retry);
        $this->assertSame(3, $retry->size());
        $drawn = [];
        while (($q = $retry->current()) !== null) {
            $drawn[] = $q->characterId;
            $retry->answer($this->good($q->characterId));
        }
        sort($missed);
        sort($drawn);
        $this->assertSame($missed, $drawn);
        $this->assertSame(1.0, $retry->score());
    }

    public function test_relance_en_qcm_garde_quatre_choix_malgre_un_seul_caractere_rate(): void
    {
        $session = $this->session(10, Mode::Qcm);
        $session->answer('zzz');
        $retry = $session->retryOnErrors();

        $this->assertSame(1, $retry->size());
        $this->assertCount(4, $retry->current()->choices);
    }

    public function test_relance_sans_erreur_retourne_null(): void
    {
        $session = $this->session(10);
        $session->answer($this->good($session->current()->characterId));

        $this->assertNull($session->retryOnErrors());
        $this->assertNull($this->session()->retryOnErrors());
    }

    public function test_session_deterministe_avec_seed_fixe(): void
    {
        $run = function (int $seed): array {
            $session = $this->session(10, Mode::Qcm, $seed);
            $ids = [];
            while (($q = $session->current()) !== null) {
                $ids[] = [$q->characterId, $q->choices];
                $session->answer('x');
            }

            return $ids;
        };

        $this->assertSame($run(3), $run(3));
    }
}

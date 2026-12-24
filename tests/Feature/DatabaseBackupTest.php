<?php

namespace Tests\Feature;

use App\Models\Character;
use App\Models\CharacterSet;
use App\Services\DatabaseBackup;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DatabaseBackupTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'kana-backup-'.uniqid();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        File::deleteDirectory(storage_path('app/backups-test'));
        parent::tearDown();
    }

    private function seedCharacters(): void
    {
        $set = CharacterSet::create([
            'key' => 'hira', 'label' => 'Hiragana', 'kind' => 'kana', 'script' => 'hiragana', 'position' => 1,
        ]);
        Character::create([
            'character_set_id' => $set->id, 'character' => '漢', 'readings' => ['romaji' => ['kan']],
            'meanings' => ['fr' => ["l'homme \"sage\" 🎌"], 'en' => ['wise']], 'active' => true, 'position' => 1,
        ]);
    }

    /** Restaure le dump dans une base vierge du même moteur que celui des tests (SQLite ou MySQL/MariaDB). */
    private function restoreInFreshDatabase(string $sql): PDO
    {
        if (DB::getDriverName() === 'sqlite') {
            $fresh = new PDO('sqlite::memory:');
            $fresh->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $fresh->exec($sql);

            return $fresh;
        }

        $config = DB::connection()->getConfig();
        $database = $config['database'].'_restore';
        $fresh = new PDO("mysql:host={$config['host']};port={$config['port']};charset=utf8mb4", $config['username'], $config['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
        $fresh->exec("DROP DATABASE IF EXISTS `{$database}`");
        $fresh->exec("CREATE DATABASE `{$database}` CHARACTER SET utf8mb4");
        $fresh->exec("USE `{$database}`");
        // Parcourir tous les résultats : sinon l'erreur d'une instruction suivante passerait inaperçue.
        $statement = $fresh->query($sql);
        while ($statement->nextRowset()) {
            continue;
        }
        $statement->closeCursor();

        return $fresh;
    }

    private function backup(): DatabaseBackup
    {
        return $this->app->make(DatabaseBackup::class);
    }

    public function test_le_dump_gzip_contient_les_kanji(): void
    {
        $this->seedCharacters();

        $path = $this->backup()->create($this->dir, Carbon::parse('2026-11-29 03:00:00'));

        $this->assertSame($this->dir.DIRECTORY_SEPARATOR.'kanatraining-2026-11-29-030000.sql.gz', $path);
        $sql = gzdecode(file_get_contents($path));
        $this->assertStringContainsString('CREATE TABLE', $sql);
        $this->assertStringContainsString('INSERT INTO', $sql);
        $this->assertStringContainsString('漢', $sql);
    }

    public function test_la_rotation_ne_garde_que_les_derniers_jours(): void
    {
        mkdir($this->dir, 0775, true);
        foreach (['2026-11-01-030000', '2026-11-14-030000', '2026-11-15-030000', '2026-11-29-030000'] as $stamp) {
            file_put_contents("{$this->dir}/kanatraining-{$stamp}.sql.gz", 'x');
        }
        file_put_contents("{$this->dir}/autre.txt", 'x');

        $deleted = $this->backup()->rotate($this->dir, 14, Carbon::parse('2026-11-29 03:00:00'));

        $this->assertCount(2, $deleted);
        $this->assertFileDoesNotExist("{$this->dir}/kanatraining-2026-11-01-030000.sql.gz");
        $this->assertFileDoesNotExist("{$this->dir}/kanatraining-2026-11-14-030000.sql.gz");
        $this->assertFileExists("{$this->dir}/kanatraining-2026-11-15-030000.sql.gz");
        $this->assertFileExists("{$this->dir}/kanatraining-2026-11-29-030000.sql.gz");
        $this->assertFileExists("{$this->dir}/autre.txt");
    }

    public function test_le_dump_restaure_les_memes_lignes_dans_une_base_vierge(): void
    {
        $this->seedCharacters();
        Schema::create('backup_samples', function ($table) {
            $table->id();
            $table->text('label')->nullable();
            $table->binary('payload')->nullable();
            $table->integer('amount')->nullable();
            $table->float('ratio')->nullable();
        });
        $blob = "\x00\xff\x01'\"\\n;--";
        DB::table('backup_samples')->insert([
            ['label' => "l'été \"à\" 漢字 🎌;\n-- fin", 'payload' => $blob, 'amount' => 42, 'ratio' => 1.5],
            ['label' => null, 'payload' => null, 'amount' => null, 'ratio' => null],
        ]);

        $path = $this->backup()->create($this->dir, Carbon::parse('2026-11-29 03:00:00'));

        $fresh = $this->restoreInFreshDatabase(gzdecode(file_get_contents($path)));

        foreach (['backup_samples', 'characters', 'character_sets'] as $table) {
            $expected = array_map(fn ($r) => (array) $r, DB::table($table)->orderBy('id')->get()->all());
            $actual = $fresh->query("SELECT * FROM {$table} ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
            $this->assertNotEmpty($actual, $table);
            $this->assertEquals($expected, $actual, $table);
        }

        $row = $fresh->query('SELECT payload FROM backup_samples WHERE id = 1')->fetchColumn();
        $this->assertSame($blob, $row);
        $this->assertNull($fresh->query('SELECT label FROM backup_samples WHERE id = 2')->fetchColumn());
    }

    public function test_la_commande_cree_une_sauvegarde_et_applique_la_rotation(): void
    {
        // Dossier de stockage isolé : ne jamais toucher aux vraies sauvegardes.
        $storage = sys_get_temp_dir().'/kana-storage-'.uniqid();
        $this->app->useStoragePath($storage);
        $dir = storage_path('app/backups');
        $existed = false;
        $old = $dir.'/kanatraining-2000-01-01-030000.sql.gz';
        if (! $existed) {
            mkdir($dir, 0775, true);
        }
        file_put_contents($old, 'x');

        try {
            $this->artisan('backup:database', ['--keep' => 14])->assertExitCode(0);

            $this->assertFileDoesNotExist($old);
            $created = glob($dir.'/kanatraining-'.now()->format('Y-m-d').'-*.sql.gz');
            $this->assertNotEmpty($created);
        } finally {
            foreach (glob($dir.'/kanatraining-*.sql.gz') ?: [] as $f) {
                @unlink($f);
            }
            File::deleteDirectory($storage);
        }
    }

    public function test_la_commande_echoue_avec_un_code_non_nul(): void
    {
        $this->artisan('backup:database', ['--keep' => 0])->assertExitCode(1);
    }

    public function test_la_sauvegarde_echoue_si_le_dossier_est_impossible(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'kana');
        $this->expectException(\RuntimeException::class);

        try {
            $this->backup()->create($file.'/sous-dossier', now());
        } finally {
            @unlink($file);
        }
    }

    /** @return array<string, array{string, bool, bool}> heure, sauvegarde déjà faite, tâche attendue */
    public static function backupTimes(): array
    {
        return [
            'avant 03:00' => ['2026-12-24 02:59:00', false, false],
            'à 03:00' => ['2026-12-24 03:00:20', false, true],
            'cron en retard' => ['2026-12-24 03:17:00', false, true],
            'cron très en retard' => ['2026-12-24 04:42:00', false, true],
            'déjà faite aujourd\'hui' => ['2026-12-24 04:42:00', true, false],
        ];
    }

    /** Le cron d'OVH ne passe pas à une minute garantie : la sauvegarde part au premier passage après 03:00 (D40). */
    #[DataProvider('backupTimes')]
    public function test_sauvegarde_quotidienne_part_au_premier_passage_apres_trois_heures(string $time, bool $done, bool $expected): void
    {
        $this->app->useStoragePath($this->dir);
        File::ensureDirectoryExists($this->dir.'/app/backups');
        File::put($this->dir.'/app/backups/kanatraining-2026-12-23-030000.sql.gz', 'hier');
        if ($done) {
            File::put($this->dir.'/app/backups/kanatraining-2026-12-24-030000.sql.gz', 'x');
        }
        $this->travelTo(Carbon::parse($time));

        $due = $this->app->make(Schedule::class)->dueEvents($this->app)
            ->filter(fn ($e) => str_contains($e->command, 'backup:database') && $e->filtersPass($this->app));

        $this->assertCount($expected ? 1 : 0, $due);
    }
}

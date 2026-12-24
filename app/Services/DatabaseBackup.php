<?php

namespace App\Services;

use Carbon\CarbonInterface;
use Illuminate\Database\Connection;
use PDO;
use RuntimeException;

/**
 * Sauvegarde de la base en SQL compressé (CREATE TABLE + INSERT), via PDO,
 * sans `mysqldump`. Supporte MySQL/MariaDB (production) et SQLite (tests).
 */
class DatabaseBackup
{
    public const PREFIX = 'kanatraining-';

    public const SUFFIX = '.sql.gz';

    private const CHUNK = 500;

    public function __construct(private readonly Connection $connection) {}

    /** Écrit le dump gzip dans $directory et renvoie le chemin du fichier créé. */
    public function create(string $directory, CarbonInterface $now): string
    {
        if (! is_dir($directory) && ! @mkdir($directory, 0775, true) && ! is_dir($directory)) {
            throw new RuntimeException("Impossible de créer le dossier de sauvegarde : {$directory}");
        }

        $path = rtrim($directory, '/\\').DIRECTORY_SEPARATOR.self::PREFIX.$now->format('Y-m-d-His').self::SUFFIX;
        $handle = gzopen($path, 'wb9');
        if ($handle === false) {
            throw new RuntimeException("Impossible d'écrire le fichier de sauvegarde : {$path}");
        }

        try {
            $this->dump(function (string $sql) use ($handle, $path): void {
                if (gzwrite($handle, $sql) === false) {
                    throw new RuntimeException("Échec d'écriture dans {$path}");
                }
            }, $now);
            gzclose($handle);
        } catch (\Throwable $e) {
            @gzclose($handle);
            @unlink($path);
            throw $e;
        }

        return $path;
    }

    /** Vrai si une sauvegarde du jour de $day existe déjà dans $directory. */
    public static function existsFor(string $directory, CarbonInterface $day): bool
    {
        return (glob(rtrim($directory, '/\\').DIRECTORY_SEPARATOR.self::PREFIX.$day->format('Y-m-d').'-*'.self::SUFFIX) ?: []) !== [];
    }

    /** Génère le dump SQL complet (non compressé) sous forme de chaîne. */
    public function dumpToString(?CarbonInterface $now = null): string
    {
        $out = '';
        $this->dump(function (string $sql) use (&$out): void {
            $out .= $sql;
        }, $now ?? now());

        return $out;
    }

    /**
     * Supprime les sauvegardes dont la date (dans le nom du fichier) a plus de $keepDays jours.
     *
     * @return list<string> fichiers supprimés
     */
    public function rotate(string $directory, int $keepDays, CarbonInterface $now): array
    {
        $limit = $now->copy()->startOfDay()->subDays($keepDays)->format('Y-m-d');
        $pattern = '/^'.preg_quote(self::PREFIX, '/').'(\d{4}-\d{2}-\d{2})-\d{6}'.preg_quote(self::SUFFIX, '/').'$/';
        $deleted = [];

        foreach (glob(rtrim($directory, '/\\').DIRECTORY_SEPARATOR.self::PREFIX.'*'.self::SUFFIX) ?: [] as $file) {
            if (! preg_match($pattern, basename($file), $m)) {
                continue;
            }
            if ($m[1] < $limit && @unlink($file)) {
                $deleted[] = $file;
            }
        }

        return $deleted;
    }

    /** @param  callable(string): void  $write */
    private function dump(callable $write, CarbonInterface $now): void
    {
        $pdo = $this->connection->getPdo();
        $driver = $this->connection->getDriverName();

        if (! in_array($driver, ['mysql', 'mariadb', 'sqlite'], true)) {
            throw new RuntimeException("Pilote de base non pris en charge pour la sauvegarde : {$driver}");
        }
        $mysql = $driver !== 'sqlite';

        $write('-- KanaTraining : sauvegarde du '.$now->format('Y-m-d H:i:s')."\n");
        $write($mysql
            ? "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\nSET UNIQUE_CHECKS=0;\n"
            : "PRAGMA foreign_keys=OFF;\n");

        foreach ($this->tableNames($pdo, $mysql) as $name) {
            $quoted = $this->quoteIdentifier($name, $mysql);

            $write("\n-- Table {$name}\nDROP TABLE IF EXISTS {$quoted};\n");
            foreach ($this->createStatements($pdo, $name, $quoted, $mysql) as $statement) {
                $write($statement.";\n");
            }
            $this->dumpRows($pdo, $quoted, $mysql, $write);
        }

        $write($mysql ? "\nSET UNIQUE_CHECKS=1;\nSET FOREIGN_KEY_CHECKS=1;\n" : "\nPRAGMA foreign_keys=ON;\n");
    }

    /**
     * MySQL : SHOW FULL TABLES (l'état réel), car information_schema peut lister des tables
     * orphelines (ex. phpMyAdmin sous XAMPP) dont SHOW CREATE TABLE échoue. Vues exclues.
     *
     * @return list<string>
     */
    private function tableNames(PDO $pdo, bool $mysql): array
    {
        if ($mysql) {
            $rows = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM);

            return array_map(fn ($r) => (string) $r[0], $rows);
        }

        return $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite\_%' ESCAPE '\' ORDER BY name")
            ->fetchAll(PDO::FETCH_COLUMN);
    }

    /** @return list<string> */
    private function createStatements(PDO $pdo, string $name, string $quoted, bool $mysql): array
    {
        if ($mysql) {
            $row = $pdo->query("SHOW CREATE TABLE {$quoted}")->fetch(PDO::FETCH_NUM);

            return [$row[1]];
        }

        $stmt = $pdo->prepare("SELECT sql FROM sqlite_master WHERE tbl_name = ? AND sql IS NOT NULL AND type IN ('table', 'index') ORDER BY type = 'table' DESC, name");
        $stmt->execute([$name]);

        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    /** @param  callable(string): void  $write */
    private function dumpRows(PDO $pdo, string $quoted, bool $mysql, callable $write): void
    {
        $stmt = $pdo->query("SELECT * FROM {$quoted}");
        $batch = [];
        $columns = null;

        while (($row = $stmt->fetch(PDO::FETCH_ASSOC)) !== false) {
            $columns ??= implode(', ', array_map(fn ($c) => $this->quoteIdentifier((string) $c, $mysql), array_keys($row)));
            $batch[] = '('.implode(', ', array_map(fn ($v) => $this->literal($pdo, $v), $row)).')';

            if (count($batch) >= self::CHUNK) {
                $write("INSERT INTO {$quoted} ({$columns}) VALUES\n".implode(",\n", $batch).";\n");
                $batch = [];
            }
        }
        if ($batch !== []) {
            $write("INSERT INTO {$quoted} ({$columns}) VALUES\n".implode(",\n", $batch).";\n");
        }
    }

    private function literal(PDO $pdo, mixed $value): string
    {
        if ($value === null) {
            return 'NULL';
        }
        if (is_int($value)) {
            return (string) $value;
        }
        if (is_float($value)) {
            return is_finite($value) ? var_export($value, true) : 'NULL';
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        $value = (string) $value;

        // Binaire (UTF-8 invalide) : littéral hexadécimal, valable en MySQL et en SQLite.
        if (! mb_check_encoding($value, 'UTF-8')) {
            return "X'".bin2hex($value)."'";
        }

        return $pdo->quote($value);
    }

    private function quoteIdentifier(string $name, bool $mysql): string
    {
        return $mysql ? '`'.str_replace('`', '``', $name).'`' : '"'.str_replace('"', '""', $name).'"';
    }
}

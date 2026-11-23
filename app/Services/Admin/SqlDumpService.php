<?php

namespace App\Services\Admin;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Sauvegarde de la base au format .sql (structure + données), sans dépendre de l'outil mysqldump.
 * Le fichier est produit en flux, par lots de lignes, pour rester léger même sur de grosses tables.
 * Pris en charge : MySQL / MariaDB (sauvegarde complète) et SQLite.
 */
class SqlDumpService
{
    private const BATCH = 500;

    public function __construct(private readonly DatabaseSchemaService $schema)
    {
    }

    public function supported(): bool
    {
        return in_array($this->schema->driver(), ['mysql', 'mariadb', 'sqlite'], true);
    }

    /**
     * Écrit la sauvegarde en appelant $write() morceau par morceau.
     *
     * @param  array<int,string>  $tables  tables à sauvegarder (déjà validées)
     * @param  callable(string):void  $write
     */
    public function dump(array $tables, bool $structure, bool $data, callable $write): void
    {
        if (! $this->supported()) {
            throw new RuntimeException('Sauvegarde .sql disponible pour MySQL, MariaDB et SQLite uniquement.');
        }
        $mysql = $this->schema->driver() !== 'sqlite';
        $pdo = DB::connection()->getPdo();

        $write("-- ============================================================\n");
        $write('-- Sauvegarde de la base « '.DB::connection()->getDatabaseName()."»\n");
        $write('-- Générée le '.now()->format('d/m/Y H:i:s').' — '.count($tables)." table(s)\n");
        $write('-- Contenu : '.($structure ? 'structure' : '').($structure && $data ? ' + ' : '').($data ? 'données' : '')."\n");
        $write("-- ============================================================\n\n");
        if ($mysql) {
            $write("SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\nSET time_zone='+00:00';\n\n");
        } else {
            $write("PRAGMA foreign_keys=OFF;\nBEGIN TRANSACTION;\n\n");
        }

        foreach ($tables as $table) {
            $quoted = $this->quoteIdentifier($table);
            $write("-- --------------------------------------------------------\n-- Table {$quoted}\n-- --------------------------------------------------------\n\n");

            if ($structure) {
                $write("DROP TABLE IF EXISTS {$quoted};\n".$this->createStatement($table).";\n\n");
            }
            if ($data) {
                $this->dumpRows($table, $pdo, $write);
            }
        }

        $write($mysql ? "SET FOREIGN_KEY_CHECKS=1;\n" : "COMMIT;\nPRAGMA foreign_keys=ON;\n");
        $write("\n-- Fin de la sauvegarde\n");
    }

    private function createStatement(string $table): string
    {
        if ($this->schema->driver() === 'sqlite') {
            $row = DB::selectOne("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = ?", [$table]);

            return (string) ($row->sql ?? '');
        }

        $row = (array) DB::selectOne('SHOW CREATE TABLE '.$this->quoteIdentifier($table));
        foreach ($row as $key => $value) {
            if (strcasecmp((string) $key, 'Create Table') === 0) {
                return (string) $value;
            }
        }

        throw new RuntimeException("Structure introuvable pour la table {$table}.");
    }

    private function dumpRows(string $table, \PDO $pdo, callable $write): void
    {
        $columns = array_map(fn ($c) => (string) $c['name'], Schema::getColumns($table));
        if ($columns === []) {
            return;
        }
        $numeric = [];
        foreach (Schema::getColumns($table) as $column) {
            $numeric[(string) $column['name']] = $this->schema->kind((string) ($column['type'] ?? '')) === 'number';
        }

        $quotedTable = $this->quoteIdentifier($table);
        $columnList = implode(', ', array_map(fn ($c) => $this->quoteIdentifier($c), $columns));
        $primary = $this->primaryKey($table);

        $offset = 0;
        $count = 0;
        while (true) {
            $query = DB::table($table)->limit(self::BATCH)->offset($offset);
            if ($primary !== null) {
                $query->orderBy($primary);
            }
            $rows = $query->get();
            if ($rows->isEmpty()) {
                break;
            }

            $values = [];
            foreach ($rows as $row) {
                $row = (array) $row;
                $cells = [];
                foreach ($columns as $column) {
                    $cells[] = $this->literal($row[$column] ?? null, $numeric[$column] ?? false, $pdo);
                }
                $values[] = '('.implode(', ', $cells).')';
            }
            $write("INSERT INTO {$quotedTable} ({$columnList}) VALUES\n".implode(",\n", $values).";\n");

            $count += $rows->count();
            $offset += self::BATCH;
            if ($rows->count() < self::BATCH) {
                break;
            }
        }
        $write($count > 0 ? "\n" : "-- (table vide)\n\n");
    }

    private function literal(mixed $value, bool $numeric, \PDO $pdo): string
    {
        if ($value === null) {
            return 'NULL';
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if (($numeric || is_int($value) || is_float($value)) && is_numeric($value)) {
            return (string) $value;
        }

        return $pdo->quote((string) $value);
    }

    private function primaryKey(string $table): ?string
    {
        try {
            foreach (Schema::getIndexes($table) as $index) {
                if (! empty($index['primary']) && count((array) $index['columns']) === 1) {
                    return (string) ((array) $index['columns'])[0];
                }
            }
        } catch (\Throwable $e) {
            // sans clé primaire exploitable : pas de tri
        }

        return null;
    }

    private function quoteIdentifier(string $name): string
    {
        return $this->schema->driver() === 'sqlite'
            ? '"'.str_replace('"', '""', $name).'"'
            : '`'.str_replace('`', '``', $name).'`';
    }
}

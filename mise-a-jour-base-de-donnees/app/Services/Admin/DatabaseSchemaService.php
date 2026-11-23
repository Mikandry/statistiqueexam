<?php

namespace App\Services\Admin;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lecture du schéma de la base pour le gestionnaire « Base de données ».
 * Tout identifiant (table, colonne) utilisé ailleurs est vérifié contre cette liste : aucun nom saisi par l'utilisateur
 * n'est jamais injecté tel quel dans une requête.
 */
class DatabaseSchemaService
{
    /** Tables techniques : jamais proposées dans le constructeur (sessions, jetons, files d'attente…). */
    public const HIDDEN_TABLES = ['sessions', 'password_reset_tokens', 'password_resets', 'personal_access_tokens', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs'];

    /** Colonnes sensibles : jamais lisibles, filtrables ni exportables depuis le constructeur. */
    public const HIDDEN_COLUMNS = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes', 'api_token'];

    /** @var array<string,array{name:string,columns:array<int,array{name:string,type:string,kind:string,nullable:bool}>}>|null */
    private ?array $visible = null;

    public function driver(): string
    {
        return DB::connection()->getDriverName();
    }

    /** @return array<int,string> toutes les tables de la base, y compris techniques (pour la sauvegarde) */
    public function allTableNames(): array
    {
        $names = array_map(fn ($t) => (string) (is_array($t) ? $t['name'] : $t->name), Schema::getTables());
        $names = array_values(array_filter($names, fn ($n) => ! str_starts_with($n, 'sqlite_')));
        sort($names);

        return $names;
    }

    /**
     * Tables et colonnes que le constructeur de requêtes peut manipuler.
     *
     * @return array<string,array{name:string,columns:array<int,array{name:string,type:string,kind:string,nullable:bool}>}>
     */
    public function tables(): array
    {
        if ($this->visible !== null) {
            return $this->visible;
        }

        $out = [];
        foreach ($this->allTableNames() as $table) {
            if (in_array($table, self::HIDDEN_TABLES, true)) {
                continue;
            }
            $columns = [];
            foreach (Schema::getColumns($table) as $column) {
                $name = (string) $column['name'];
                if (in_array(strtolower($name), self::HIDDEN_COLUMNS, true)) {
                    continue;
                }
                $type = (string) ($column['type'] ?? $column['type_name'] ?? '');
                $columns[] = ['name' => $name, 'type' => $type, 'kind' => $this->kind($type), 'nullable' => (bool) ($column['nullable'] ?? true)];
            }
            if ($columns !== []) {
                $out[$table] = ['name' => $table, 'columns' => $columns];
            }
        }

        return $this->visible = $out;
    }

    /** Colonnes d'une table visible, indexées par nom. @return array<string,array<string,mixed>> */
    public function columns(string $table): array
    {
        $map = [];
        foreach ($this->tables()[$table]['columns'] ?? [] as $column) {
            $map[$column['name']] = $column;
        }

        return $map;
    }

    /** number | bool | date | datetime | time | json | text */
    public function kind(string $type): string
    {
        $t = strtolower($type);
        if (str_starts_with($t, 'tinyint(1)') || $t === 'boolean' || $t === 'bool') {
            return 'bool';
        }
        if (preg_match('/int|decimal|numeric|float|double|real|serial/', $t) === 1) {
            return 'number';
        }
        if (str_contains($t, 'datetime') || str_contains($t, 'timestamp')) {
            return 'datetime';
        }
        if ($t === 'date') {
            return 'date';
        }
        if (str_starts_with($t, 'time')) {
            return 'time';
        }
        if (str_contains($t, 'json')) {
            return 'json';
        }

        return 'text';
    }

    /**
     * Relations connues (clés étrangères) entre tables visibles : sert à proposer des jointures en un clic.
     *
     * @return array<int,array{table:string,column:string,ref_table:string,ref_column:string}>
     */
    public function foreignKeys(): array
    {
        $visible = $this->tables();
        $out = [];
        foreach (array_keys($visible) as $table) {
            try {
                $keys = Schema::getForeignKeys($table);
            } catch (\Throwable $e) {
                continue;
            }
            foreach ($keys as $key) {
                $refTable = (string) $key['foreign_table'];
                foreach ((array) $key['columns'] as $i => $column) {
                    $refColumn = (string) (((array) $key['foreign_columns'])[$i] ?? 'id');
                    if (isset($visible[$refTable]) && isset($this->columns($table)[$column]) && isset($this->columns($refTable)[$refColumn])) {
                        $out[] = ['table' => $table, 'column' => (string) $column, 'ref_table' => $refTable, 'ref_column' => $refColumn];
                    }
                }
            }
        }

        return $out;
    }

    /** @param array<int,string> $tables @return array<string,int> */
    public function rowCounts(array $tables): array
    {
        $counts = [];
        foreach ($tables as $table) {
            try {
                $counts[$table] = (int) DB::table($table)->count();
            } catch (\Throwable $e) {
                $counts[$table] = 0;
            }
        }

        return $counts;
    }
}

<?php

namespace App\Services\Admin;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Constructeur de requêtes « par choix » (sans écrire de SQL).
 *
 * Le navigateur envoie une configuration structurée (table, jointures, colonnes, conditions, tri…).
 * Elle est validée contre le schéma réel puis compilée avec le générateur de requêtes de Laravel :
 *  - tables et colonnes doivent exister (liste blanche), sinon la requête est refusée ;
 *  - toutes les valeurs saisies sont des paramètres liés, jamais du SQL ;
 *  - seules des lectures (SELECT) sont possibles ; les colonnes sensibles (mots de passe…) sont inaccessibles.
 */
class QueryBuilderService
{
    public const OPERATORS = [
        'eq' => 'est égal à',
        'ne' => 'est différent de',
        'gt' => 'est supérieur à',
        'ge' => 'est supérieur ou égal à',
        'lt' => 'est inférieur à',
        'le' => 'est inférieur ou égal à',
        'between' => 'est compris entre',
        'contains' => 'contient',
        'not_contains' => 'ne contient pas',
        'starts' => 'commence par',
        'ends' => 'se termine par',
        'in' => 'est dans la liste',
        'not_in' => 'n\'est pas dans la liste',
        'empty' => 'est vide',
        'not_empty' => 'n\'est pas vide',
        'null' => 'est NULL (non renseigné)',
        'not_null' => 'n\'est pas NULL',
        'true' => 'est vrai (1)',
        'false' => 'est faux (0)',
    ];

    public const AGGREGATES = [
        '' => 'Valeur telle quelle',
        'count' => 'Compter (COUNT)',
        'count_distinct' => 'Compter les valeurs distinctes',
        'sum' => 'Somme',
        'avg' => 'Moyenne',
        'min' => 'Minimum',
        'max' => 'Maximum',
    ];

    private const NO_VALUE = ['empty', 'not_empty', 'null', 'not_null', 'true', 'false'];
    public const MAX_PREVIEW = 1000;
    public const MAX_EXPORT = 1000000;

    public function __construct(private readonly DatabaseSchemaService $schema)
    {
    }

    /**
     * Valide et nettoie une configuration. Lève InvalidArgumentException (message en français) si elle est incorrecte.
     *
     * @return array<string,mixed>
     */
    public function normalize(array $in): array
    {
        $tables = $this->schema->tables();
        $source = (string) ($in['source'] ?? '');
        if (! isset($tables[$source])) {
            throw new InvalidArgumentException('Choisissez d\'abord la table à interroger.');
        }

        // --- Jointures
        $used = [$source => true];
        $joins = [];
        foreach ((array) ($in['joins'] ?? []) as $join) {
            if (! is_array($join) || trim((string) ($join['table'] ?? '')) === '') {
                continue;
            }
            $table = (string) $join['table'];
            if (! isset($tables[$table])) {
                throw new InvalidArgumentException("Table de jointure inconnue : {$table}.");
            }
            if (isset($used[$table])) {
                throw new InvalidArgumentException("La table {$table} est déjà dans la requête (une même table ne peut être jointe qu'une fois).");
            }
            $left = $this->column((string) ($join['left'] ?? ''), $used, 'jointure');
            $right = $this->column((string) ($join['right'] ?? ''), [$table => true], 'jointure');
            $type = in_array($join['type'] ?? 'left', ['inner', 'left', 'right'], true) ? (string) $join['type'] : 'left';
            $joins[] = ['type' => $type, 'table' => $table, 'left' => $left, 'right' => $right];
            $used[$table] = true;
        }

        // --- Colonnes
        $fields = [];
        foreach ((array) ($in['fields'] ?? []) as $field) {
            if (! is_array($field)) {
                continue;
            }
            $col = (string) ($field['col'] ?? '');
            $agg = (string) ($field['agg'] ?? '');
            if (! array_key_exists($agg, self::AGGREGATES)) {
                $agg = '';
            }
            if ($col === '*') {
                if ($agg === '') {
                    $agg = 'count';
                }
                if ($agg !== 'count') {
                    throw new InvalidArgumentException('« Toutes les lignes » ne peut qu\'être compté.');
                }
            } elseif ($col === '') {
                continue;
            } else {
                $col = $this->column($col, $used, 'colonne');
            }
            $fields[] = [
                'col' => $col, 'agg' => $agg,
                'label' => mb_substr(trim((string) ($field['label'] ?? '')), 0, 80),
                'export' => ! array_key_exists('export', $field) || (bool) $field['export'],
            ];
        }
        if ($fields === []) {
            foreach ($tables[$source]['columns'] as $column) {
                $fields[] = ['col' => $source.'.'.$column['name'], 'agg' => '', 'label' => '', 'export' => true];
            }
        }
        if (count($fields) > 80) {
            throw new InvalidArgumentException('80 colonnes au maximum.');
        }

        // --- Conditions
        $groups = [];
        foreach ((array) ($in['groups'] ?? []) as $group) {
            if (! is_array($group)) {
                continue;
            }
            $conds = [];
            foreach ((array) ($group['conds'] ?? []) as $cond) {
                if (! is_array($cond) || trim((string) ($cond['col'] ?? '')) === '') {
                    continue;
                }
                $op = (string) ($cond['op'] ?? 'eq');
                if (! isset(self::OPERATORS[$op])) {
                    throw new InvalidArgumentException('Opérateur inconnu.');
                }
                $col = $this->column((string) $cond['col'], $used, 'condition');
                $v = trim((string) ($cond['v'] ?? ''));
                $v2 = trim((string) ($cond['v2'] ?? ''));
                if (! in_array($op, self::NO_VALUE, true) && $v === '') {
                    throw new InvalidArgumentException("Il manque une valeur pour la condition sur {$col}.");
                }
                if ($op === 'between' && $v2 === '') {
                    throw new InvalidArgumentException("« est compris entre » demande deux valeurs ({$col}).");
                }
                $conds[] = ['col' => $col, 'op' => $op, 'v' => $v, 'v2' => $v2];
            }
            if ($conds !== []) {
                $groups[] = ['mode' => ($group['mode'] ?? 'all') === 'any' ? 'any' : 'all', 'conds' => $conds];
            }
        }

        // --- Tri
        $order = [];
        foreach ((array) ($in['order'] ?? []) as $o) {
            if (! is_array($o) || trim((string) ($o['col'] ?? '')) === '') {
                continue;
            }
            $col = (string) $o['col'];
            if (preg_match('/^#(\d+)$/', $col, $m) === 1) {
                if ((int) $m[1] >= count($fields)) {
                    continue;
                }
            } else {
                $col = $this->column($col, $used, 'tri');
            }
            $order[] = ['col' => $col, 'dir' => ($o['dir'] ?? 'asc') === 'desc' ? 'desc' : 'asc'];
        }

        $limit = (int) ($in['limit'] ?? 100);
        $exportLimit = trim((string) ($in['export_limit'] ?? ''));

        return [
            'source' => $source,
            'joins' => $joins,
            'fields' => $fields,
            'groups' => $groups,
            'group_mode' => ($in['group_mode'] ?? 'all') === 'any' ? 'any' : 'all',
            'order' => $order,
            'distinct' => ! empty($in['distinct']),
            'limit' => max(1, min(self::MAX_PREVIEW, $limit > 0 ? $limit : 100)),
            'export_limit' => $exportLimit === '' ? null : max(1, min(self::MAX_EXPORT, (int) $exportLimit)),
        ];
    }

    /**
     * Compile la configuration (déjà normalisée) en requête.
     *
     * @return array{query:Builder,labels:array<int,string>,keys:array<int,string>,exported:array<int,int>}
     */
    public function build(array $config): array
    {
        $grammar = DB::query()->getGrammar();
        $q = DB::table($config['source']);

        foreach ($config['joins'] as $join) {
            $method = $join['type'] === 'inner' ? 'join' : $join['type'].'Join';
            $q->{$method}($join['table'], $join['left'], '=', $join['right']);
        }

        // Colonnes : alias internes c0, c1… (étiquettes lisibles gardées à part, pas de conflit de noms).
        $labels = [];
        $keys = [];
        $exported = [];
        $hasAggregate = false;
        $plain = [];
        foreach ($config['fields'] as $i => $field) {
            $expr = $field['col'] === '*' ? '*' : $grammar->wrap($field['col']);
            $sql = match ($field['agg']) {
                'count' => 'COUNT('.$expr.')',
                'count_distinct' => 'COUNT(DISTINCT '.$expr.')',
                'sum' => 'SUM('.$expr.')',
                'avg' => 'AVG('.$expr.')',
                'min' => 'MIN('.$expr.')',
                'max' => 'MAX('.$expr.')',
                default => $expr,
            };
            $q->selectRaw($sql.' as '.$grammar->wrap('c'.$i));
            $keys[$i] = 'c'.$i;
            $labels[$i] = $field['label'] !== '' ? $field['label'] : $this->defaultLabel($field, $config['fields']);
            if ($field['export']) {
                $exported[] = $i;
            }
            if ($field['agg'] === '') {
                $plain[] = $field['col'];
            } else {
                $hasAggregate = true;
            }
        }
        if ($config['distinct']) {
            $q->distinct();
        }
        if ($hasAggregate && $plain !== []) {
            $q->groupBy(array_values(array_unique($plain)));
        }

        // Conditions : groupes assemblés par « toutes » (ET) ou « au moins une » (OU).
        if ($config['groups'] !== []) {
            $q->where(function (Builder $outer) use ($config) {
                foreach ($config['groups'] as $gi => $group) {
                    $boolean = $gi === 0 ? 'and' : ($config['group_mode'] === 'any' ? 'or' : 'and');
                    $outer->where(function (Builder $inner) use ($group) {
                        foreach ($group['conds'] as $ci => $cond) {
                            $this->applyCondition($inner, $cond, $ci === 0 ? 'and' : ($group['mode'] === 'any' ? 'or' : 'and'));
                        }
                    }, null, null, $boolean);
                }
            });
        }

        foreach ($config['order'] as $o) {
            $q->orderBy(preg_match('/^#(\d+)$/', $o['col'], $m) === 1 ? 'c'.$m[1] : $o['col'], $o['dir']);
        }

        return ['query' => $q, 'labels' => $labels, 'keys' => $keys, 'exported' => $exported];
    }

    /**
     * Exécute un aperçu : lignes, total et SQL lisible.
     *
     * @return array{rows:array<int,array<int,mixed>>,labels:array<int,string>,total:int,sql:string,ms:int,shown:int}
     */
    public function preview(array $config): array
    {
        $built = $this->build($config);
        /** @var Builder $q */
        $q = $built['query'];
        $started = microtime(true);
        $this->guardTime();

        $sql = $this->displaySql((clone $q)->limit($config['limit']));
        $rows = (clone $q)->limit($config['limit'])->get();

        $counter = clone $q;
        $counter->orders = null;
        $total = (int) DB::query()->fromSub($counter, 'q')->count();

        $out = [];
        foreach ($rows as $row) {
            $r = (array) $row;
            $out[] = array_map(fn ($i) => $r[$built['keys'][$i]] ?? null, array_keys($built['labels']));
        }

        return [
            'rows' => $out,
            'labels' => array_values($built['labels']),
            'total' => $total,
            'sql' => $sql,
            'ms' => (int) round((microtime(true) - $started) * 1000),
            'shown' => count($out),
        ];
    }

    /**
     * Parcourt toutes les lignes à exporter (seules les colonnes cochées « exporter », dans l'ordre choisi).
     *
     * @param  callable(array<int,mixed>):void  $each
     * @return array<int,string> en-têtes
     */
    public function stream(array $config, callable $each, ?int $hardLimit = null): array
    {
        $built = $this->build($config);
        $this->guardTime();
        $limit = $config['export_limit'] ?? self::MAX_EXPORT;
        if ($hardLimit !== null) {
            $limit = min($limit, $hardLimit);
        }
        $exported = $built['exported'] !== [] ? $built['exported'] : array_keys($built['labels']);

        foreach ((clone $built['query'])->limit($limit)->cursor() as $row) {
            $r = (array) $row;
            $each(array_map(fn ($i) => $r[$built['keys'][$i]] ?? null, $exported));
        }

        return array_map(fn ($i) => $built['labels'][$i], $exported);
    }

    /**
     * En-têtes des colonnes exportées, dans l'ordre choisi (sans exécuter la requête).
     *
     * @return array<int,string>
     */
    public function headers(array $config): array
    {
        $built = $this->build($config);
        $exported = $built['exported'] !== [] ? $built['exported'] : array_keys($built['labels']);

        return array_map(fn ($i) => $built['labels'][$i], $exported);
    }

    /** SQL avec les valeurs insérées, pour affichage et apprentissage (jamais ré-exécuté tel quel). */
    public function displaySql(Builder $query): string
    {
        $pdo = DB::connection()->getPdo();
        $bindings = array_map(function ($value) use ($pdo) {
            if ($value === null) {
                return 'NULL';
            }
            if (is_bool($value)) {
                return $value ? '1' : '0';
            }
            if (is_int($value) || is_float($value)) {
                return (string) $value;
            }

            return $pdo->quote((string) $value);
        }, $query->getBindings());

        return Str::replaceArray('?', $bindings, $query->toSql());
    }

    // ---------------------------------------------------------------- privé

    /** Vérifie « table.colonne » : la table fait partie de la requête et la colonne existe (et n'est pas sensible). */
    private function column(string $qualified, array $usedTables, string $where): string
    {
        $parts = explode('.', $qualified, 2);
        if (count($parts) !== 2 || ! isset($usedTables[$parts[0]]) || ! isset($this->schema->columns($parts[0])[$parts[1]])) {
            throw new InvalidArgumentException("Colonne inconnue ou non autorisée ({$where}) : « {$qualified} ».");
        }

        return $qualified;
    }

    private function applyCondition(Builder $q, array $c, string $boolean): void
    {
        $col = $c['col'];
        $v = $c['v'];
        $like = fn (string $text) => addcslashes($text, '%_\\');

        switch ($c['op']) {
            case 'eq': $q->where($col, '=', $v, $boolean); break;
            case 'ne': $q->where($col, '<>', $v, $boolean); break;
            case 'gt': $q->where($col, '>', $v, $boolean); break;
            case 'ge': $q->where($col, '>=', $v, $boolean); break;
            case 'lt': $q->where($col, '<', $v, $boolean); break;
            case 'le': $q->where($col, '<=', $v, $boolean); break;
            case 'between': $q->whereBetween($col, [$v, $c['v2']], $boolean); break;
            case 'contains': $q->where($col, 'like', '%'.$like($v).'%', $boolean); break;
            case 'not_contains': $q->where($col, 'not like', '%'.$like($v).'%', $boolean); break;
            case 'starts': $q->where($col, 'like', $like($v).'%', $boolean); break;
            case 'ends': $q->where($col, 'like', '%'.$like($v), $boolean); break;
            case 'in': $q->whereIn($col, $this->list($v), $boolean); break;
            case 'not_in': $q->whereIn($col, $this->list($v), $boolean, true); break;
            case 'null': $q->whereNull($col, $boolean); break;
            case 'not_null': $q->whereNotNull($col, $boolean); break;
            case 'empty':
                $q->where(fn (Builder $x) => $x->whereNull($col)->orWhere($col, '=', ''), null, null, $boolean);
                break;
            case 'not_empty':
                $q->where(fn (Builder $x) => $x->whereNotNull($col)->where($col, '<>', ''), null, null, $boolean);
                break;
            case 'true': $q->where($col, '=', 1, $boolean); break;
            case 'false':
                $q->where(fn (Builder $x) => $x->where($col, '=', 0)->orWhereNull($col), null, null, $boolean);
                break;
        }
    }

    /** @return array<int,string> */
    private function list(string $text): array
    {
        $items = array_map('trim', preg_split('/[,;\n]+/', $text) ?: []);

        return array_values(array_filter($items, fn ($i) => $i !== ''));
    }

    /** Étiquette par défaut d'une colonne ; si deux colonnes portent le même nom, on préfixe par la table. */
    private function defaultLabel(array $field, array $all): string
    {
        if ($field['col'] === '*') {
            return 'Nombre de lignes';
        }
        [$table, $name] = explode('.', $field['col'], 2);
        $sameName = count(array_filter($all, fn ($f) => $f['col'] !== '*' && str_ends_with($f['col'], '.'.$name)));
        $base = $sameName > 1 ? $table.'.'.$name : $name;

        return match ($field['agg']) {
            'count' => 'Nombre de '.$base,
            'count_distinct' => 'Valeurs distinctes de '.$base,
            'sum' => 'Somme de '.$base,
            'avg' => 'Moyenne de '.$base,
            'min' => 'Minimum de '.$base,
            'max' => 'Maximum de '.$base,
            default => $base,
        };
    }

    /** Évite qu'une requête trop lourde bloque le serveur (MySQL ≥ 5.7 ; ignoré ailleurs). */
    private function guardTime(): void
    {
        @set_time_limit(180);
        try {
            if (in_array($this->schema->driver(), ['mysql', 'mariadb'], true)) {
                DB::statement('SET SESSION MAX_EXECUTION_TIME=60000');
            }
        } catch (\Throwable $e) {
            // sans importance
        }
    }
}

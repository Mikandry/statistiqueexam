<?php

namespace App\Services\Saisie;

use App\Services\BepcInscriptionConfig;
use App\Services\Reports\ReportText;
use InvalidArgumentException;

/**
 * Lit un canevas de saisie (CEPE ou BEPC) et le transforme en « blocs » : un bloc = un centre.
 *
 * Deux dispositions sont reconnues automatiquement :
 *  - « colonnes par salle » (comme le tableau de la saisie) : colonnes « Salle 1 », « Salle 2 »… ; les lignes sont
 *    « Candidats » (CEPE) ou les catégories PS / PE (BEPC), « Candidats étrangers » et « Remarque ».
 *    Un seul centre (choisi dans la plateforme, ou nommé par des lignes « Centre d'écrit », « DREN »… en tête).
 *  - « une ligne par salle » : colonnes Salle, Candidats (ou une colonne par catégorie), Remarque… ; avec des colonnes
 *    DREN / CISCO / Centre de correction / Centre d'écrit, le fichier peut contenir plusieurs centres.
 *
 * Une salle est indisponible si sa remarque le dit (« indisponible », « fermée »…), si elle est vide avec une remarque,
 * ou si elle manque dans la numérotation.
 */
class SaisieImportParser
{
    public const MAX_SALLES = 50;

    public function __construct(private readonly BepcInscriptionConfig $config)
    {
    }

    /**
     * @param  array<int,array<int,string>>  $rows
     * @return array{blocks:array<int,array<string,mixed>>,named:bool,layout:string,categories:array<int,array<string,mixed>>}
     */
    public function parse(array $rows, string $type): array
    {
        $rows = array_values(array_filter(
            array_map(fn ($r) => array_map(fn ($c) => trim((string) $c), $r), $rows),
            fn ($r) => array_filter($r, fn ($c) => $c !== '') !== []
        ));
        if ($rows === []) {
            throw new InvalidArgumentException('Le fichier est vide.');
        }

        $detailed = $type === 'BEPC' && $this->config->isEnabled();
        $categories = $detailed ? $this->config->activeCategories() : [];
        $matchers = $this->matchers($categories);

        [$headerIndex, $layout] = $this->findHeader($rows, $matchers);
        if ($headerIndex === null) {
            throw new InvalidArgumentException($this->expectedMessage($type, $categories));
        }

        $raw = $layout === 'wide'
            ? $this->readWide($rows, $headerIndex, $matchers)
            : $this->readLong($rows, $headerIndex, $matchers, $type, $detailed, $categories);

        $blocks = [];
        foreach ($raw as $entry) {
            $blocks[] = $this->finalize($entry, $detailed, $categories);
        }

        $named = false;
        foreach ($blocks as $block) {
            if ($block['names']['ce'] !== '' || $block['names']['cisco'] !== '' || $block['names']['dren'] !== '') {
                $named = true;
            }
        }

        return ['blocks' => $blocks, 'named' => $named, 'layout' => $layout, 'categories' => $categories];
    }

    // ------------------------------------------------------------ en-têtes

    /** @return array{0:?int,1:string} */
    private function findHeader(array $rows, array $matchers): array
    {
        $best = [null, 'long', 0];
        foreach (array_slice($rows, 0, 25, true) as $index => $row) {
            $roles = [];
            $salleColumns = 0;
            foreach ($row as $cell) {
                $role = $this->role($cell, $matchers);
                if ($role === null) {
                    continue;
                }
                if ($role['role'] === 'salle_n') {
                    $salleColumns++;
                } else {
                    $roles[$role['role'].($role['code'] ?? '')] = true;
                }
            }
            if ($salleColumns >= 1) {
                $score = 100 + $salleColumns;
                if ($score > $best[2]) {
                    $best = [$index, 'wide', $score];
                }

                continue;
            }
            $score = count($roles);
            if (isset($roles['salle']) && $score >= 2 && $score > $best[2]) {
                $best = [$index, 'long', $score];
            }
        }

        return [$best[0], $best[1]];
    }

    /**
     * Rôle d'un libellé : dren, cisco, cc, ce, axe, point, salle, salle_n, cand, remark, foreign, cat (+ code).
     *
     * @return array{role:string,code?:string,n?:int}|null
     */
    private function role(string $label, array $matchers): ?array
    {
        $n = ReportText::norm($label);
        if ($n === '') {
            return null;
        }
        if (preg_match('/^salle\s*0*(\d+)$/', $n, $m) === 1) {
            return ['role' => 'salle_n', 'n' => (int) $m[1]];
        }

        $flat = str_replace(' ', '', $n);
        foreach ($matchers['exact'] as $code => $keys) {
            if (in_array($flat, $keys, true)) {
                return ['role' => 'cat', 'code' => $code];
            }
        }

        $patterns = [
            'foreign' => '/etranger|anglais obligatoire/',
            'remark' => '/^(remarques?|observations?|commentaires?|notes?)$/',
            'axe' => '/^(axe|axe de dispatching|axe dispatching|dispatching)$/',
            'point' => '/^(point de largage|point largage|lieu de largage|lieu largage|largage)$/',
            'salle' => '/^(salle|n salle|no salle|numero salle|numero de salle|salle n|salle no|salle numero)$/',
            'cc' => '/centre.*correction|^correction$/',
            'ce' => '/centre.*(ecrit|examen)|^ecrit$|^centre$|nom (du )?centre|^etablissement$/',
            'cisco' => '/^cisco$|circonscription/',
            'dren' => '/^dren$|^region$|direction regionale/',
            'cand' => '/^(candidats?|effectif|total|total candidats?|nombre de candidats|nb candidats|effectif total|nombre candidats)$/',
        ];
        foreach ($patterns as $role => $pattern) {
            if (preg_match($pattern, $n) === 1) {
                return ['role' => $role];
            }
        }

        foreach ($matchers['short'] as $code => $keys) {
            if (in_array($flat, $keys, true)) {
                return ['role' => 'cat', 'code' => $code];
            }
        }

        return null;
    }

    /** @return array{exact:array<string,array<int,string>>,short:array<string,array<int,string>>} */
    private function matchers(array $categories): array
    {
        $exact = [];
        $short = [];
        $shortCount = [];
        foreach ($categories as $c) {
            $label = (string) $c['label'];
            $programme = (string) $c['programme'];
            $option = (string) $c['option'];
            $exact[$c['code']] = array_values(array_unique(array_map(
                fn ($s) => str_replace(' ', '', ReportText::norm($s)),
                [$c['code'], $programme.' '.$label, $programme.' option '.$option.' '.$label, $programme.' '.$option.' '.$label, $this->config->fullLabel($c)]
            )));
            $key = str_replace(' ', '', ReportText::norm($label));
            $short[$c['code']] = [$key];
            $shortCount[$key] = ($shortCount[$key] ?? 0) + 1;
        }
        foreach ($short as $code => $keys) {
            if (($shortCount[$keys[0]] ?? 0) > 1) {
                $short[$code] = [];
            }
        }

        return ['exact' => $exact, 'short' => $short];
    }

    private function expectedMessage(string $type, array $categories): string
    {
        if ($type === 'BEPC' && $categories !== []) {
            $labels = implode(', ', array_map(fn ($c) => $this->config->fullLabel($c), $categories));

            return "Canevas non reconnu. Attendu : une colonne « Salle » et une colonne par catégorie ({$labels}), ou des colonnes « Salle 1 », « Salle 2 »… Téléchargez le modèle pour partir d'une base exacte.";
        }

        return 'Canevas non reconnu. Attendu : une colonne « Salle » et une colonne « Candidats », ou des colonnes « Salle 1 », « Salle 2 »… Téléchargez le modèle pour partir d\'une base exacte.';
    }

    // ------------------------------------------------------------- lecture

    /** @return array<int,array<string,mixed>> */
    private function readLong(array $rows, int $headerIndex, array $matchers, string $type, bool $detailed, array $categories): array
    {
        $map = [];
        $catCols = [];
        foreach ($rows[$headerIndex] as $col => $cell) {
            $role = $this->role($cell, $matchers);
            if ($role === null) {
                continue;
            }
            if ($role['role'] === 'cat') {
                $catCols[$role['code']] ??= $col;
            } else {
                $map[$role['role']] ??= $col;
            }
        }

        if (! isset($map['salle'])) {
            throw new InvalidArgumentException('Colonne « Salle » introuvable dans le canevas.');
        }
        if ($detailed && $catCols === []) {
            throw new InvalidArgumentException($this->expectedMessage($type, $categories));
        }
        if (! $detailed && ! isset($map['cand'])) {
            throw new InvalidArgumentException('Colonne « Candidats » introuvable dans le canevas.');
        }

        $levels = ['dren', 'cisco', 'cc', 'ce'];
        $fill = ['dren' => '', 'cisco' => '', 'cc' => '', 'ce' => '', 'axe' => '', 'point' => ''];
        $blocks = [];
        $order = [];
        $orphanErrors = [];
        for ($i = $headerIndex + 1, $n = count($rows); $i < $n; $i++) {
            $row = $rows[$i];
            $get = fn (string $role) => isset($map[$role]) ? trim((string) ($row[$map[$role]] ?? '')) : '';

            if (preg_match('/^(sous[\s-]*)?total/i', $get('salle')) === 1 || preg_match('/^total/i', (string) ($row[0] ?? '')) === 1) {
                continue;
            }

            // Cellules fusionnées / vides : valeur de la ligne précédente. Un niveau supérieur qui change réinitialise les inférieurs.
            foreach ($levels as $k => $level) {
                $value = $get($level);
                if ($value === '') {
                    continue;
                }
                if ($fill[$level] !== '' && ReportText::norm($value) !== ReportText::norm($fill[$level])) {
                    foreach (array_slice($levels, $k + 1) as $lower) {
                        if ($get($lower) === '') {
                            $fill[$lower] = '';
                        }
                    }
                }
                $fill[$level] = $value;
            }
            foreach (['axe', 'point'] as $extra) {
                if ($get($extra) !== '') {
                    $fill[$extra] = $get($extra);
                }
            }

            $roomRaw = $get('salle');
            $remark = $get('remark');
            $values = [];
            foreach ($catCols as $code => $col) {
                $values[$code] = trim((string) ($row[$col] ?? ''));
            }
            $cand = $get('cand');
            $foreign = $get('foreign');
            if ($roomRaw === '' && $remark === '' && $cand === '' && $foreign === '' && array_filter($values, fn ($v) => $v !== '') === []) {
                continue;
            }
            if (preg_match('/(\d+)/', $roomRaw, $m) !== 1) {
                $orphanErrors[] = 'Ligne '.($i + 1).' : numéro de salle manquant ou illisible.';

                continue;
            }

            $key = implode('|', array_map(fn ($l) => ReportText::norm($fill[$l]), $levels));
            if (! isset($blocks[$key])) {
                $blocks[$key] = ['names' => ['dren' => $fill['dren'], 'cisco' => $fill['cisco'], 'cc' => $fill['cc'], 'ce' => $fill['ce']], 'axe' => '', 'point' => '', 'rooms' => [], 'errors' => []];
                $order[] = $key;
            }
            foreach (['axe', 'point'] as $extra) {
                if ($blocks[$key][$extra] === '' && $fill[$extra] !== '') {
                    $blocks[$key][$extra] = $fill[$extra];
                }
            }
            $room = (int) $m[1];
            if (isset($blocks[$key]['rooms'][$room])) {
                $blocks[$key]['errors'][] = "Salle {$room} présente deux fois (ligne ".($i + 1).').';

                continue;
            }
            $blocks[$key]['rooms'][$room] = ['values' => $values, 'cand' => $cand, 'foreign' => $foreign, 'remark' => $remark];
        }

        $result = array_map(fn ($k) => $blocks[$k], $order);
        if ($result === [] && $orphanErrors !== []) {
            $result[] = ['names' => ['dren' => '', 'cisco' => '', 'cc' => '', 'ce' => ''], 'axe' => '', 'point' => '', 'rooms' => [], 'errors' => $orphanErrors];
        } elseif ($result !== []) {
            $result[0]['errors'] = array_merge($result[0]['errors'], $orphanErrors);
        }
        if ($result === []) {
            throw new InvalidArgumentException('Aucune ligne de salle trouvée dans le canevas.');
        }

        return $result;
    }

    /** @return array<int,array<string,mixed>> */
    private function readWide(array $rows, int $headerIndex, array $matchers): array
    {
        $salleCols = [];
        foreach ($rows[$headerIndex] as $col => $cell) {
            $role = $this->role($cell, $matchers);
            if ($role !== null && $role['role'] === 'salle_n') {
                $salleCols[$col] = $role['n'];
            }
        }
        $firstCol = min(array_keys($salleCols));
        if ($firstCol < 1) {
            throw new InvalidArgumentException('Dans le canevas « colonnes par salle », la première colonne doit contenir les libellés (Candidats, Remarque…).');
        }

        $block = ['names' => ['dren' => '', 'cisco' => '', 'cc' => '', 'ce' => ''], 'axe' => '', 'point' => '', 'rooms' => [], 'errors' => []];
        foreach ($salleCols as $number) {
            $block['rooms'][$number] = ['values' => [], 'cand' => '', 'foreign' => '', 'remark' => ''];
        }

        for ($i = $headerIndex + 1, $n = count($rows); $i < $n; $i++) {
            $row = $rows[$i];
            $label = trim((string) ($row[$firstCol - 1] ?? ''));
            if ($label === '') {
                $label = trim((string) ($row[0] ?? ''));
            }
            $role = $this->role($label, $matchers);
            if ($role === null) {
                continue;
            }

            if (in_array($role['role'], ['dren', 'cisco', 'cc', 'ce', 'axe', 'point'], true)) {
                // Ligne d'identification (« Centre d'écrit | CEG X ») : la valeur est dans la première cellule remplie à droite.
                for ($c = $firstCol; $c < count($row); $c++) {
                    $cellValue = trim((string) $row[$c]);
                    if ($cellValue === '') {
                        continue;
                    }
                    if (in_array($role['role'], ['axe', 'point'], true)) {
                        $block[$role['role']] = $cellValue;
                    } else {
                        $block['names'][$role['role']] = $cellValue;
                    }
                    break;
                }

                continue;
            }

            foreach ($salleCols as $col => $number) {
                $value = trim((string) ($row[$col] ?? ''));
                switch ($role['role']) {
                    case 'remark':
                        $block['rooms'][$number]['remark'] = $value;
                        break;
                    case 'foreign':
                        $block['rooms'][$number]['foreign'] = $value;
                        break;
                    case 'cand':
                        $block['rooms'][$number]['cand'] = $value;
                        break;
                    case 'cat':
                        $block['rooms'][$number]['values'][$role['code']] = $value;
                        break;
                }
            }
        }

        return [$block];
    }

    // ------------------------------------------------------- consolidation

    /** @return array<string,mixed> */
    private function finalize(array $entry, bool $detailed, array $categories): array
    {
        $errors = $entry['errors'] ?? [];
        $warnings = [];
        $rooms = $entry['rooms'];
        ksort($rooms);

        $max = $rooms === [] ? 0 : max(array_keys($rooms));
        if ($max > self::MAX_SALLES) {
            $errors[] = 'Plus de '.self::MAX_SALLES." salles (salle {$max}) : vérifiez la numérotation.";
            $max = self::MAX_SALLES;
        }

        $out = [];
        $unavailable = [];
        $empty = [];
        $candidats = 0;
        for ($room = 1; $room <= $max; $room++) {
            if (! isset($rooms[$room])) {
                $unavailable[] = $room;
                $warnings[] = "Salle {$room} absente du canevas : considérée comme indisponible.";
                $out[$room] = ['values' => [], 'total' => 0, 'foreign' => 0, 'remark' => 'absente du canevas', 'unavailable' => true];

                continue;
            }
            $r = $rooms[$room];
            $remark = (string) $r['remark'];

            $values = [];
            $total = 0;
            $anyValue = false;
            if ($detailed) {
                foreach ($categories as $c) {
                    $raw = (string) ($r['values'][$c['code']] ?? '');
                    $number = $this->number($raw, $errors, "salle {$room} · ".$c['label']);
                    if ($raw !== '') {
                        $anyValue = true;
                    }
                    $values[$c['code']] = $number ?? 0;
                    $total += $number ?? 0;
                }
            } else {
                $raw = (string) $r['cand'];
                $anyValue = $raw !== '';
                $total = $this->number($raw, $errors, "salle {$room}") ?? 0;
            }
            $foreign = $this->number((string) $r['foreign'], $errors, "salle {$room} · étrangers") ?? 0;

            $isUnavailable = $this->unavailableRemark($remark) || (! $anyValue && $remark !== '');
            if ($isUnavailable) {
                $unavailable[] = $room;
            } else {
                if ($total === 0) {
                    $empty[] = $room;
                    $warnings[] = "Salle {$room} disponible mais sans candidat : indiquez l'effectif, ou écrivez « indisponible » dans la remarque.";
                }
                if ($foreign > $total) {
                    $errors[] = "Salle {$room} : les étrangers ({$foreign}) dépassent le total ({$total}).";
                }
                $candidats += $total;
            }

            $out[$room] = ['values' => $values, 'total' => $total, 'foreign' => $foreign, 'remark' => $remark, 'unavailable' => $isUnavailable];
        }

        if ($max > 0 && count($unavailable) === $max) {
            $errors[] = 'Toutes les salles sont indisponibles : rien à enregistrer.';
        }
        if ($max === 0) {
            $errors[] = 'Aucune salle trouvée.';
        }

        return [
            'names' => $entry['names'],
            'axe' => (string) ($entry['axe'] ?? ''),
            'point' => (string) ($entry['point'] ?? ''),
            'rooms' => $out,
            'nombre_salles' => $max,
            'unavailable' => $unavailable,
            'empty_rooms' => $empty,
            'candidats' => $candidats,
            'errors' => $errors,
            'warnings' => $warnings,
        ];
    }

    private function number(string $raw, array &$errors, string $where): ?int
    {
        if ($raw === '') {
            return null;
        }
        $text = str_replace([' ', "\u{00A0}"], '', str_replace(',', '.', $raw));
        if (! is_numeric($text) || (float) $text < 0) {
            $errors[] = "Valeur invalide « {$raw} » ({$where}).";

            return null;
        }

        return (int) round((float) $text);
    }

    private function unavailableRemark(string $remark): bool
    {
        $n = ReportText::norm($remark);

        return $n !== '' && preg_match('/indisponible|non disponible|pas disponible|ferme|inutilis|hors service|inoccup|non utilis|^x$|^na$|^nd$|^n a$/', $n) === 1;
    }
}

<?php

namespace App\Services\Reports;

use App\Services\BepcInscriptionConfig;

/**
 * Transforme les données calculées (ExamReportService) en un « document » neutre : une liste de blocs
 * (title, heading, kpis, table, chart, note, pagebreak). Chaque format de sortie (HTML, PDF, Word, Excel, CSV)
 * lit ce même document, ce qui garantit des chiffres identiques partout.
 */
class ReportDocumentBuilder
{
    private const BREAK_BEFORE = ['by_dren', 'by_cisco', 'by_centre', 'ranking_dren', 'ranking_cisco', 'ranking_centre', 'comparison', 'sex', 'anomalies', 'matching'];

    /**
     * @return array{title:string,blocks:array<int,array<string,mixed>>}
     */
    public function build(array $data, array $config, string $outputTitle): array
    {
        $blocks = [$this->titleBlock($data, $config, $outputTitle)];

        if (! $data['has_data']) {
            $blocks[] = ['type' => 'note', 'tone' => 'warn', 'text' => 'Aucune donnée saisie pour cette année, cet examen et ce périmètre.'];

            return ['title' => $blocks[0]['title'], 'blocks' => $blocks];
        }

        $first = true;
        foreach ($config['sections'] as $section) {
            $method = 'section'.str_replace(' ', '', ucwords(str_replace('_', ' ', $section)));
            if (! method_exists($this, $method)) {
                continue;
            }
            $part = $this->{$method}($data, $config);
            if ($part === []) {
                continue;
            }
            if (! $first && in_array($section, self::BREAK_BEFORE, true)) {
                $blocks[] = ['type' => 'pagebreak'];
            }
            $first = false;
            $blocks = array_merge($blocks, $part);
        }

        return ['title' => $blocks[0]['title'], 'blocks' => $blocks];
    }

    // ------------------------------------------------------------------ title

    private function titleBlock(array $d, array $c, string $outputTitle): array
    {
        $title = trim((string) ($c['title'] ?? '')) !== '' ? $c['title'] : $outputTitle;
        $lines = [
            'Examen : '.$d['type'],
            'Année scolaire : '.$d['annee'],
            'Périmètre : '.$d['scope']['label'],
        ];
        if ($d['annee_prev'] !== '') {
            $source = match ($d['previous_level']) {
                'centre' => 'import par centre',
                'cisco' => 'import par CISCO',
                default => 'totaux saisis',
            };
            $lines[] = 'Comparé à : '.$d['annee_prev'].($d['has_previous'] ? ' ('.$source.')' : ' (aucune donnée disponible)');
        }
        $lines[] = 'Édité le '.$d['generated_at'];

        return [
            'type' => 'title',
            'title' => $title,
            'subtitle' => (string) ($c['subtitle'] ?? ''),
            'org1' => (string) ($c['organisation_1'] ?? ''),
            'org2' => (string) ($c['organisation_2'] ?? ''),
            'author' => (string) ($c['author'] ?? ''),
            'lines' => $lines,
            'cover' => ! empty($c['cover']),
        ];
    }

    // --------------------------------------------------------------- sections

    private function sectionSummary(array $d, array $c): array
    {
        $n = $d['national'];
        $evo = collect($d['evolution'])->keyBy('key');
        $sub = function (string $key) use ($evo, $d): array {
            $row = $evo->get($key);
            if (! $row || $row['diff'] === null) {
                return [null, null];
            }
            $text = ReportText::cell($row['diff'], 'delta');
            if ($row['pct'] !== null) {
                $text .= ' ('.ReportText::pct($row['pct'], 1, true).')';
            }

            return [$text.' vs '.$d['annee_prev'], $row['diff'] > 0 ? 'up' : ($row['diff'] < 0 ? 'down' : null)];
        };

        $items = [];
        $add = function (string $label, string $value, ?string $key = null, ?string $extra = null) use (&$items, $sub) {
            [$delta, $trend] = $key !== null ? $sub($key) : [null, null];
            $items[] = ['label' => $label, 'value' => $value, 'sub' => $delta ?? $extra, 'trend' => $trend];
        };

        $add('Candidats', ReportText::fmt($n['candidats']), 'candidats');
        $add('Salles', ReportText::fmt($n['salles']), 'salles');
        $registered = (int) ($d['registered']['registered'] ?? 0);
        $add('Centres d\'écrit', ReportText::fmt($n['centres_ecrit']), 'centres_ecrit', $registered > 0 ? 'sur '.ReportText::fmt($registered).' enregistrés' : null);
        $add('Centres de correction', ReportText::fmt($n['centres_correction']), 'centres_correction');
        $add('CISCO couvertes', ReportText::fmt($n['ciscos']));
        $add('DREN couvertes', ReportText::fmt($n['drens']));
        $add('Candidats en situation de handicap', ReportText::fmt($n['handicap']), 'handicap');
        if ($d['type'] === 'BEPC') {
            $add('Inaptes à l\'EPS', ReportText::fmt($n['eps_inaptes']), 'eps_inaptes');
        }
        $add('Candidats par salle (moyenne)', ReportText::fmt($n['moyenne_par_salle'], 1), 'moyenne_par_salle');

        return [
            ['type' => 'heading', 'level' => 1, 'text' => 'Chiffres clés'],
            ['type' => 'kpis', 'key' => 'resume', 'items' => $items],
        ];
    }

    private function sectionEvolution(array $d, array $c): array
    {
        $head = ['type' => 'heading', 'level' => 1, 'text' => 'Évolution'.($d['annee_prev'] !== '' ? ' par rapport à '.$d['annee_prev'] : '')];
        if (! $d['has_previous']) {
            return [$head, $this->noPreviousNote()];
        }

        $rows = $d['evolution'];
        $blocks = $this->tableBlocks('evolution', $c, 'Évolution des indicateurs', [
            $this->col('label', 'Indicateur', 'text', 'left', 5),
            $this->col('n', (string) $d['annee'], 'auto', 'right', 2),
            $this->col('n1', (string) $d['annee_prev'], 'auto', 'right', 2),
            $this->col('diff', 'Écart', 'delta', 'right', 2),
            $this->col('pct', 'Évolution', 'pctsign', 'right', 2),
        ], $this->evolutionRowsForDisplay($rows));

        $withPct = array_values(array_filter($d['evolution'], fn ($r) => $r['pct'] !== null));
        $blocks = array_merge($blocks, $this->chartBlocks('evolution', $c, 'Évolution en % par indicateur',
            array_column($withPct, 'label'), [['name' => 'Évolution (%)', 'values' => array_column($withPct, 'pct')]]));

        return array_merge([$head], $blocks);
    }

    private function sectionTrend(array $d, array $c): array
    {
        if ($d['trend'] === null) {
            return [];
        }
        $years = array_keys($d['trend']);
        $values = array_values($d['trend']);
        $rows = [];
        $before = null;
        foreach ($d['trend'] as $year => $v) {
            $rows[] = ['annee' => (string) $year, 'candidats' => $v, 'diff' => $before !== null ? $v - $before : null,
                'pct' => ($before !== null && $before > 0) ? round(($v - $before) / $before * 100, 1) : null];
            $before = $v;
        }

        return array_merge(
            [['type' => 'heading', 'level' => 1, 'text' => 'Tendance du nombre de candidats']],
            $this->tableBlocks('trend', $c, 'Candidats par année scolaire', [
                $this->col('annee', 'Année', 'text', 'left', 2),
                $this->col('candidats', 'Candidats', 'int', 'right', 2),
                $this->col('diff', 'Écart', 'delta', 'right', 2),
                $this->col('pct', 'Évolution', 'pctsign', 'right', 2),
            ], $rows),
            $this->chartBlocks('trend', $c, 'Candidats par année', array_map('strval', $years), [['name' => 'Candidats', 'values' => $values]])
        );
    }

    private function sectionProgrammes(array $d, array $c): array
    {
        $p = $d['programmes'];
        if ($d['type'] !== 'BEPC' || ! $p['has']) {
            return [];
        }

        return array_merge(
            [['type' => 'heading', 'level' => 1, 'text' => 'Répartition par programme, option et langue']],
            $this->tableBlocks('programmes', $c, 'Par programme', [
                $this->col('label', 'Programme', 'text', 'left', 5),
                $this->col('n', 'Candidats', 'int', 'right', 2),
                $this->col('part', 'Part', 'pct', 'right', 1),
            ], $p['by_programme']),
            $this->tableBlocks('programmes_detail', $c, 'Détail par option et langue', [
                $this->col('programme', 'Programme', 'text', 'left', 1),
                $this->col('option', 'Option', 'text', 'left', 1),
                $this->col('label', 'Langue / catégorie', 'text', 'left', 4),
                $this->col('n', 'Candidats', 'int', 'right', 2),
                $this->col('part', 'Part', 'pct', 'right', 1),
            ], $p['detail']),
            $this->chartBlocks('programmes', $c, 'Candidats par programme et option', array_column($p['detail'], 'full'), [['name' => 'Candidats', 'values' => array_column($p['detail'], 'n')]])
        );
    }

    private function sectionProgrammePs(array $d, array $c): array
    {
        return $this->programmeRecap($d, $c, 'PS', 'programme_ps');
    }

    private function sectionProgrammePe(array $d, array $c): array
    {
        return $this->programmeRecap($d, $c, 'PE', 'programme_pe');
    }

    /** Récapitulatif d'un programme : volumes, options, langues, répartition par DREN. */
    private function programmeRecap(array $d, array $c, string $code, string $key): array
    {
        $p = $d['programmes'];
        $row = collect($p['by_programme'] ?? [])->firstWhere('programme', $code);
        if ($d['type'] !== 'BEPC' || ! $p['has'] || ! $row) {
            return [];
        }

        $detail = array_values(array_filter($p['detail'], fn ($r) => $r['programme'] === $code));
        $options = [];
        foreach ($detail as $r) {
            $name = $r['option_code'] !== '' ? 'Option '.$r['option_code'] : 'Sans option';
            $options[$name] = ($options[$name] ?? 0) + $r['n'];
        }
        $total = (int) $row['n'];
        $national = (int) $d['national']['candidats'];

        $items = [
            ['label' => 'Candidats — '.$row['label'], 'value' => ReportText::fmt($total), 'sub' => ReportText::pct($national > 0 ? round($total / $national * 100, 1) : null).' des candidats', 'trend' => null],
            ['label' => 'Centres concernés', 'value' => ReportText::fmt($row['centres']), 'sub' => null, 'trend' => null],
            ['label' => 'Salles concernées', 'value' => ReportText::fmt($row['salles']), 'sub' => $row['salles'] > 0 ? ReportText::fmt($total / $row['salles'], 1).' candidats / salle' : null, 'trend' => null],
        ];
        if (count($options) > 1) {
            foreach ($options as $name => $n) {
                $items[] = ['label' => $row['label'].' · '.$name, 'value' => ReportText::fmt($n), 'sub' => ReportText::pct($total > 0 ? round($n / $total * 100, 1) : null).' du programme', 'trend' => null];
            }
        }

        $optionRows = [];
        foreach ($options as $name => $n) {
            $optionRows[] = ['label' => $name, 'n' => $n, 'part' => $total > 0 ? round($n / $total * 100, 1) : null];
        }
        $detailRows = [];
        foreach ($detail as $r) {
            $detailRows[] = [
                'label' => ($r['option_code'] !== '' ? 'Option '.$r['option_code'].' · ' : '').$r['label'],
                'n' => $r['n'],
                'part' => $total > 0 ? round($r['n'] / $total * 100, 1) : null,
            ];
        }

        $dren = [];
        foreach ($d['by_dren'] as $r) {
            $n = (int) ($r['programmes'][$code] ?? 0);
            $dren[] = ['dren' => $r['dren'], 'n' => $n, 'part' => $r['candidats'] > 0 ? round($n / $r['candidats'] * 100, 1) : null];
        }
        usort($dren, fn ($a, $b) => $b['n'] <=> $a['n']);

        return array_merge(
            [['type' => 'heading', 'level' => 1, 'text' => 'Programme '.$code.' — '.$row['label']], ['type' => 'kpis', 'key' => $key.'_kpis', 'items' => $items]],
            $this->tableBlocks($key.'_options', $c, 'Par option', [
                $this->col('label', 'Option', 'text', 'left', 5), $this->col('n', 'Candidats', 'int', 'right', 2), $this->col('part', 'Part du programme', 'pct', 'right', 2),
            ], $optionRows),
            $this->tableBlocks($key, $c, 'Par option et par langue', [
                $this->col('label', 'Option · langue', 'text', 'left', 5), $this->col('n', 'Candidats', 'int', 'right', 2), $this->col('part', 'Part du programme', 'pct', 'right', 2),
            ], $detailRows),
            $this->chartBlocks($key, $c, 'Programme '.$code.' : répartition par option et langue', array_column($detailRows, 'label'), [['name' => 'Candidats', 'values' => array_column($detailRows, 'n')]]),
            $this->tableBlocks($key.'_dren', $c, 'Candidats du programme '.$code.' par DREN', [
                $this->col('dren', 'DREN', 'text', 'left', 5), $this->col('n', 'Candidats '.$code, 'int', 'right', 2), $this->col('part', '% des candidats de la DREN', 'pct', 'right', 2),
            ], $dren),
            $this->chartBlocks($key.'_dren', $c, 'Candidats du programme '.$code.' par DREN', array_column($dren, 'dren'), [['name' => $code, 'values' => array_column($dren, 'n')]], 'hbar')
        );
    }

    /** Écarts entre les deux premiers programmes configurés (PS et PE par défaut). */
    private function sectionProgrammeDiff(array $d, array $c): array
    {
        $p = $d['programmes'];
        if ($d['type'] !== 'BEPC' || ! $p['has'] || count($p['by_programme']) < 2) {
            return [];
        }
        $a = $p['by_programme'][0];
        $b = $p['by_programme'][1];
        $ca = (string) $a['programme'];
        $cb = (string) $b['programme'];
        $gap = (int) $a['n'] - (int) $b['n'];

        $kpis = ['type' => 'kpis', 'key' => 'programme_diff_kpis', 'items' => [
            ['label' => 'Candidats '.$ca, 'value' => ReportText::fmt($a['n']), 'sub' => ReportText::pct($a['part']).' du total', 'trend' => null],
            ['label' => 'Candidats '.$cb, 'value' => ReportText::fmt($b['n']), 'sub' => ReportText::pct($b['part']).' du total', 'trend' => null],
            ['label' => 'Écart '.$ca.' − '.$cb, 'value' => ReportText::delta($gap), 'sub' => $b['n'] > 0 ? 'rapport '.ReportText::fmt($a['n'] / $b['n'], 2).' pour 1' : null, 'trend' => $gap > 0 ? 'up' : ($gap < 0 ? 'down' : null)],
        ]];

        $rows = [];
        foreach ([['Candidats', 'n', 'int'], ['Centres concernés', 'centres', 'int'], ['Salles concernées', 'salles', 'int']] as [$label, $field]) {
            $rows[] = ['label' => $label, 'a' => $a[$field], 'b' => $b[$field], 'diff' => (int) $a[$field] - (int) $b[$field]];
        }
        $rows[] = [
            'label' => 'Candidats par salle (moyenne)',
            'a' => $a['salles'] > 0 ? round($a['n'] / $a['salles'], 1) : null,
            'b' => $b['salles'] > 0 ? round($b['n'] / $b['salles'], 1) : null,
            'diff' => ($a['salles'] > 0 && $b['salles'] > 0) ? round($a['n'] / $a['salles'] - $b['n'] / $b['salles'], 1) : null,
        ];

        // Candidats par langue, selon le programme.
        $labels = ['allemand' => 'Allemand', 'espagnol' => 'Espagnol', 'anglais' => 'Anglais', 'option_b' => 'Sans langue (option B)', 'sans_langue' => 'Sans anglais'];
        $byLangue = [];
        foreach ($p['detail'] as $r) {
            $key = BepcInscriptionConfig::languageKey(['programme' => $r['programme'], 'option' => $r['option_code'], 'langue' => $r['langue']]);
            $name = $labels[$key] ?? $r['label'];
            $byLangue[$name][$r['programme']] = ($byLangue[$name][$r['programme']] ?? 0) + $r['n'];
        }
        $langueRows = [];
        foreach ($byLangue as $name => $values) {
            $va = (int) ($values[$ca] ?? 0);
            $vb = (int) ($values[$cb] ?? 0);
            $langueRows[] = ['label' => $name, 'a' => $va, 'b' => $vb, 'total' => $va + $vb, 'diff' => $va - $vb];
        }

        $dren = [];
        foreach ($d['by_dren'] as $r) {
            $va = (int) ($r['programmes'][$ca] ?? 0);
            $vb = (int) ($r['programmes'][$cb] ?? 0);
            $dren[] = ['dren' => $r['dren'], 'a' => $va, 'b' => $vb, 'diff' => $va - $vb, 'part_a' => ($va + $vb) > 0 ? round($va / ($va + $vb) * 100, 1) : null];
        }

        $compareCols = fn (string $lead, string $leadLabel, string $fmt = 'int') => [
            $this->col($lead, $leadLabel, 'text', 'left', 5),
            $this->col('a', $ca, $fmt, 'right', 2),
            $this->col('b', $cb, $fmt, 'right', 2),
            $this->col('diff', 'Écart '.$ca.' − '.$cb, 'delta', 'right', 2),
        ];

        return array_merge(
            [['type' => 'heading', 'level' => 1, 'text' => 'Écarts entre le programme '.$ca.' et le programme '.$cb], $kpis],
            $this->tableBlocks('programme_diff', $c, 'Comparaison des deux programmes', $compareCols('label', 'Indicateur', 'auto'), $rows),
            $this->tableBlocks('programme_diff_langue', $c, 'Candidats par langue, selon le programme', array_merge($compareCols('label', 'Langue'), [$this->col('total', 'Total', 'int', 'right', 2)]), $langueRows),
            $this->chartBlocks('programme_diff_langue', $c, 'Candidats par langue : '.$ca.' et '.$cb, array_column($langueRows, 'label'), [
                ['name' => $ca, 'values' => array_column($langueRows, 'a')], ['name' => $cb, 'values' => array_column($langueRows, 'b')],
            ], 'bar'),
            $this->tableBlocks('programme_diff_dren', $c, 'Par DREN', array_merge($compareCols('dren', 'DREN'), [$this->col('part_a', '% '.$ca, 'pct', 'right', 2)]), $dren),
            $this->chartBlocks('programme_diff_dren', $c, 'Candidats '.$ca.' et '.$cb.' par DREN', array_column($dren, 'dren'), [
                ['name' => $ca, 'values' => array_column($dren, 'a')], ['name' => $cb, 'values' => array_column($dren, 'b')],
            ], 'hbar')
        );
    }

    private function sectionLangues(array $d, array $c): array
    {
        if ($d['type'] !== 'BEPC' || $d['langues'] === []) {
            return [];
        }
        $cols = [
            $this->col('label', 'Langue / option', 'text', 'left', 4),
            $this->col('n', 'Candidats', 'int', 'right', 2),
            $this->col('part', 'Part', 'pct', 'right', 1),
        ];
        if ($d['has_previous']) {
            array_push($cols, $this->col('n1', (string) $d['annee_prev'], 'int', 'right', 2), $this->col('diff', 'Écart', 'delta', 'right', 2), $this->col('pct', 'Évolution', 'pctsign', 'right', 2));
        }

        return array_merge(
            [['type' => 'heading', 'level' => 1, 'text' => 'Candidats par langue / option']],
            $this->tableBlocks('langues', $c, 'Répartition par langue vivante / option', $cols, $d['langues']),
            $this->chartBlocks('langues', $c, 'Répartition des candidats par langue / option', array_column($d['langues'], 'label'), [['name' => 'Candidats', 'values' => array_column($d['langues'], 'n')]])
        );
    }

    private function sectionHandicap(array $d, array $c): array
    {
        $head = ['type' => 'heading', 'level' => 1, 'text' => 'Candidats en situation de handicap'];
        $total = (int) $d['national']['handicap'];
        if ($total === 0 && $d['handicap'] === []) {
            return [$head, ['type' => 'note', 'tone' => 'info', 'text' => 'Aucun candidat en situation de handicap n\'a été déclaré pour ce périmètre.']];
        }

        $cols = [
            $this->col('label', 'Type de handicap', 'text', 'left', 5),
            $this->col('n', 'Candidats', 'int', 'right', 2),
            $this->col('part', 'Part', 'pct', 'right', 1),
        ];
        if ($d['has_previous']) {
            array_push($cols, $this->col('n1', (string) $d['annee_prev'], 'int', 'right', 2), $this->col('diff', 'Écart', 'delta', 'right', 2));
        }

        $blocks = [$head, ['type' => 'kpis', 'key' => 'handicap_total', 'items' => [
            ['label' => 'Total candidats en situation de handicap', 'value' => ReportText::fmt($total), 'sub' => $d['has_previous'] && $d['previous_national']['handicap'] !== null ? 'N-1 : '.ReportText::fmt($d['previous_national']['handicap']) : null, 'trend' => null],
            ['label' => 'Types de handicap recensés', 'value' => ReportText::fmt(count($d['handicap'])), 'sub' => null, 'trend' => null],
        ]]];

        $totalRow = ['label' => 'TOTAL', 'n' => $total, 'part' => 100.0, 'n1' => $d['has_previous'] ? $d['previous_national']['handicap'] : null,
            'diff' => ($d['has_previous'] && $d['previous_national']['handicap'] !== null) ? $total - $d['previous_national']['handicap'] : null];

        return array_merge(
            $blocks,
            $this->tableBlocks('handicap', $c, 'Types de handicap', $cols, $d['handicap'], $totalRow),
            $this->chartBlocks('handicap', $c, 'Répartition par type de handicap', array_column($d['handicap'], 'label'), [['name' => 'Candidats', 'values' => array_column($d['handicap'], 'n')]])
        );
    }

    private function sectionByDren(array $d, array $c): array
    {
        $rows = $d['by_dren'];
        $cols = [
            $this->col('dren', 'DREN', 'text', 'left', 4),
            $this->col('ciscos', 'CISCO', 'int', 'right', 1),
            $this->col('centres_correction', 'Centres de correction', 'int', 'right', 2),
            $this->col('centres_ecrit', 'Centres d\'écrit', 'int', 'right', 2),
            $this->col('salles', 'Salles', 'int', 'right', 1),
            $this->col('candidats', 'Candidats', 'int', 'right', 2),
            $this->col('handicap', 'Handicap', 'int', 'right', 1),
        ];
        $sums = ['ciscos', 'centres_correction', 'centres_ecrit', 'salles', 'candidats', 'handicap'];
        $cols = array_merge($cols, $this->prevColumns($d));

        return array_merge(
            [['type' => 'heading', 'level' => 1, 'text' => 'Récapitulatif par DREN']],
            $this->tableBlocks('by_dren', $c, 'Récapitulatif par DREN', $cols, $rows, $this->totals($rows, $sums, 'dren', $d)),
            $this->chartBlocks('by_dren', $c, 'Candidats par DREN', array_column($rows, 'dren'), $this->candidatSeries($rows, $d))
        );
    }

    private function sectionByCisco(array $d, array $c): array
    {
        $rows = $d['by_cisco'];
        $cols = array_merge([
            $this->col('dren', 'DREN', 'text', 'left', 3),
            $this->col('cisco', 'CISCO', 'text', 'left', 3),
            $this->col('centres_correction', 'Centres de correction', 'int', 'right', 2),
            $this->col('centres_ecrit', 'Centres d\'écrit', 'int', 'right', 2),
            $this->col('salles', 'Salles', 'int', 'right', 1),
            $this->col('candidats', 'Candidats', 'int', 'right', 2),
            $this->col('handicap', 'Handicap', 'int', 'right', 1),
        ], $this->prevColumns($d));

        $top = collect($rows)->sortByDesc('candidats')->take((int) $c['top_n'])->values()->all();

        return array_merge(
            [['type' => 'heading', 'level' => 1, 'text' => 'Récapitulatif par CISCO']],
            $this->tableBlocks('by_cisco', $c, 'Récapitulatif par CISCO', $cols, $rows, $this->totals($rows, ['centres_correction', 'centres_ecrit', 'salles', 'candidats', 'handicap'], 'dren', $d), (int) $c['max_rows']),
            $this->chartBlocks('by_cisco', $c, 'Les '.count($top).' CISCO les plus importantes (candidats)', array_column($top, 'cisco'), $this->candidatSeries($top, $d))
        );
    }

    private function sectionByCentre(array $d, array $c): array
    {
        $rows = $d['by_centre'];
        $cols = [
            $this->col('dren', 'DREN', 'text', 'left', 2),
            $this->col('cisco', 'CISCO', 'text', 'left', 2),
            $this->col('centre_correction', 'Centre de correction', 'text', 'left', 3),
            $this->col('centre_ecrit', 'Centre d\'écrit', 'text', 'left', 3),
            $this->col('salles', 'Salles', 'int', 'right', 1),
            $this->col('candidats', 'Candidats', 'int', 'right', 1),
            $this->col('handicap', 'Handicap', 'int', 'right', 1),
        ];
        if ($d['has_previous'] && $d['previous_level'] === 'centre') {
            array_push($cols,
                $this->col('prev_candidats', (string) $d['annee_prev'], 'int', 'right', 1),
                $this->col('diff', 'Écart', 'delta', 'right', 1),
                $this->col('pct', 'Évol.', 'pctsign', 'right', 1),
                $this->col('statut', 'Statut', 'text', 'left', 1)
            );
        }
        $top = array_slice(collect($rows)->sortByDesc('candidats')->values()->all(), 0, (int) $c['top_n']);

        return array_merge(
            [['type' => 'heading', 'level' => 1, 'text' => 'Récapitulatif par centre d\'écrit']],
            $this->tableBlocks('by_centre', $c, 'Centres d\'écrit', $cols, $rows, $this->totals($rows, ['salles', 'candidats', 'handicap'], 'dren', $d), (int) $c['max_rows']),
            $this->chartBlocks('by_centre', $c, 'Les '.count($top).' plus grands centres', array_column($top, 'centre_ecrit'), [['name' => 'Candidats', 'values' => array_column($top, 'candidats')]])
        );
    }

    private function sectionRankingDren(array $d, array $c): array
    {
        return $this->ranking('ranking_dren', 'Classement des DREN', $d['ranking_dren'], $c, 'DREN', null);
    }

    private function sectionRankingCisco(array $d, array $c): array
    {
        return $this->ranking('ranking_cisco', 'Classement des CISCO', $d['ranking_cisco'], $c, 'CISCO', (int) $c['max_rows']);
    }

    private function sectionRankingCentre(array $d, array $c): array
    {
        return $this->ranking('ranking_centre', 'Classement des centres d\'écrit', $d['ranking_centre'], $c, 'Centre', (int) $c['max_rows']);
    }

    private function ranking(string $key, string $title, array $rows, array $c, string $nameLabel, ?int $limit): array
    {
        $cols = [
            $this->col('rang', 'Rang', 'int', 'right', 1),
            $this->col('label', $nameLabel, 'text', 'left', 6),
            $this->col('candidats', 'Candidats', 'int', 'right', 2),
            $this->col('part', 'Part', 'pct', 'right', 1),
            $this->col('cumul', 'Cumul', 'pct', 'right', 1),
        ];
        $top = array_slice($rows, 0, (int) $c['top_n']);

        return array_merge(
            [['type' => 'heading', 'level' => 1, 'text' => $title]],
            $this->tableBlocks($key, $c, $title, $cols, $rows, null, $limit),
            $this->chartBlocks($key, $c, 'Les '.count($top).' premiers (candidats)', array_column($top, 'label'), [['name' => 'Candidats', 'values' => array_column($top, 'candidats')]])
        );
    }

    private function sectionComparison(array $d, array $c): array
    {
        $head = ['type' => 'heading', 'level' => 1, 'text' => 'Comparaison détaillée avec '.($d['annee_prev'] !== '' ? $d['annee_prev'] : 'l\'année précédente')];
        if (! $d['has_previous'] || $d['previous_level'] === 'none') {
            return [$head, $this->noPreviousNote(true)];
        }

        $cmpCols = fn (array $lead) => array_merge($lead, [
            $this->col('candidats', (string) $d['annee'], 'int', 'right', 2),
            $this->col('prev_candidats', (string) $d['annee_prev'], 'int', 'right', 2),
            $this->col('diff', 'Écart', 'delta', 'right', 2),
            $this->col('pct', 'Évolution', 'pctsign', 'right', 2),
            $this->col('statut', 'Statut', 'text', 'left', 2),
        ]);

        $blocks = [$head];

        $statuts = collect($d['by_centre'])->countBy('statut')->all();
        if ($d['previous_level'] === 'centre') {
            $blocks[] = ['type' => 'kpis', 'key' => 'comparaison_centres', 'items' => [
                ['label' => 'Centres en hausse', 'value' => ReportText::fmt($statuts['Hausse'] ?? 0), 'sub' => null, 'trend' => 'up'],
                ['label' => 'Centres en baisse', 'value' => ReportText::fmt($statuts['Baisse'] ?? 0), 'sub' => null, 'trend' => 'down'],
                ['label' => 'Centres stables', 'value' => ReportText::fmt($statuts['Stable'] ?? 0), 'sub' => null, 'trend' => null],
                ['label' => 'Nouveaux centres', 'value' => ReportText::fmt($statuts['Nouveau'] ?? 0), 'sub' => 'absents de '.$d['annee_prev'], 'trend' => null],
                ['label' => 'Centres N-1 non retrouvés', 'value' => ReportText::fmt(count($d['unmatched_prev'])), 'sub' => 'noms à rapprocher', 'trend' => null],
            ]];
        }

        $withPct = array_values(array_filter($d['by_dren'], fn ($r) => $r['pct'] !== null));
        $blocks = array_merge(
            $blocks,
            $this->tableBlocks('comparison_dren', $c, 'Par DREN', $cmpCols([$this->col('dren', 'DREN', 'text', 'left', 4)]), $d['by_dren']),
            $this->chartBlocks('comparison', $c, 'Évolution des candidats par DREN (%)', array_column($withPct, 'dren'), [['name' => 'Évolution (%)', 'values' => array_column($withPct, 'pct')]]),
            $this->tableBlocks('comparison_cisco', $c, 'Par CISCO', $cmpCols([$this->col('dren', 'DREN', 'text', 'left', 3), $this->col('cisco', 'CISCO', 'text', 'left', 3)]), $d['by_cisco'], null, (int) $c['max_rows'])
        );

        if ($d['previous_level'] === 'centre') {
            $varied = collect($d['by_centre'])->filter(fn ($r) => $r['diff'] !== null)->sortByDesc(fn ($r) => abs($r['diff']))->values()->all();
            $blocks = array_merge($blocks, $this->tableBlocks('comparison_centre', $c, 'Plus fortes variations par centre', $cmpCols([
                $this->col('cisco', 'CISCO', 'text', 'left', 2),
                $this->col('centre_ecrit', 'Centre d\'écrit', 'text', 'left', 3),
            ]), $varied, null, (int) $c['max_rows']));
        }

        return $blocks;
    }

    private function sectionMatching(array $d, array $c): array
    {
        $head = ['type' => 'heading', 'level' => 1, 'text' => 'Centres de l\'année précédente non rapprochés'];
        if (! $d['has_previous'] || $d['previous_level'] !== 'centre') {
            return [$head, ['type' => 'note', 'tone' => 'info', 'text' => 'Le rapprochement par centre exige un import N-1 centre par centre (DREN, CISCO, centre de correction, centre d\'écrit, salles, candidats).']];
        }
        if ($d['unmatched_prev'] === [] && $d['unmatched_current'] === []) {
            return [$head, ['type' => 'note', 'tone' => 'ok', 'text' => 'Tous les centres de l\'année précédente ont été retrouvés cette année.']];
        }

        $lead = [
            $this->col('dren', 'DREN', 'text', 'left', 2),
            $this->col('cisco', 'CISCO', 'text', 'left', 2),
            $this->col('centre_correction', 'Centre de correction', 'text', 'left', 3),
            $this->col('centre_ecrit', 'Centre d\'écrit', 'text', 'left', 3),
        ];

        return array_merge(
            [$head, ['type' => 'note', 'tone' => 'warn', 'text' => 'Ces centres existent d\'un seul côté. Si c\'est le même centre écrit autrement, corrigez le nom dans « Données de comparaison › Rapprochement des noms » pour qu\'il soit comparé.']],
            $this->tableBlocks('unmatched_prev', $c, 'Présents en '.$d['annee_prev'].' mais introuvables cette année', array_merge($lead, [
                $this->col('salles', 'Salles', 'int', 'right', 1), $this->col('candidats', 'Candidats', 'int', 'right', 1),
            ]), $d['unmatched_prev'], null, (int) $c['max_rows']),
            $this->tableBlocks('unmatched_current', $c, 'Présents en '.$d['annee'].' mais absents de l\'année précédente', array_merge($lead, [
                $this->col('salles', 'Salles', 'int', 'right', 1), $this->col('candidats', 'Candidats', 'int', 'right', 1),
            ]), $d['unmatched_current'], null, (int) $c['max_rows'])
        );
    }

    private function sectionSex(array $d, array $c): array
    {
        $head = ['type' => 'heading', 'level' => 1, 'text' => 'Statistiques par sexe'];
        $sex = $d['sex'];
        if ($sex === null || ($sex['national'] === null && $sex['by_dren'] === [])) {
            return [$head, ['type' => 'note', 'tone' => 'warn', 'text' => 'Le sexe des candidats n\'est pas saisi dans la répartition. Renseignez les effectifs garçons/filles dans « Données de comparaison › Sexe » (saisie ou import par DREN).']];
        }

        $blocks = [$head];
        if ($sex['national'] !== null) {
            $nat = $sex['national'];
            $blocks[] = ['type' => 'kpis', 'key' => 'sexe_national', 'items' => [
                ['label' => 'Garçons', 'value' => ReportText::fmt($nat['garcons']), 'sub' => null, 'trend' => null],
                ['label' => 'Filles', 'value' => ReportText::fmt($nat['filles']), 'sub' => ReportText::pct($nat['part_filles']).' des candidats', 'trend' => null],
                ['label' => 'Total', 'value' => ReportText::fmt($nat['total']), 'sub' => null, 'trend' => null],
            ]];
        }

        $cols = [
            $this->col('dren', 'DREN', 'text', 'left', 4),
            $this->col('garcons', 'Garçons', 'int', 'right', 2),
            $this->col('filles', 'Filles', 'int', 'right', 2),
            $this->col('total', 'Total', 'int', 'right', 2),
            $this->col('part_filles', '% filles', 'pct', 'right', 1),
        ];
        $kind = $c['charts']['sex'] ?? 'bar';
        $blocks = array_merge($blocks, $this->tableBlocks('sex', $c, 'Par DREN', $cols, $sex['by_dren'], $sex['national'] !== null && $sex['by_dren'] !== [] ? ['dren' => 'TOTAL'] + $sex['national'] : null));

        if (in_array($kind, ['pie', 'donut'], true) && $sex['national'] !== null) {
            $blocks = array_merge($blocks, $this->chartBlocks('sex', $c, 'Répartition garçons / filles', ['Garçons', 'Filles'], [['name' => 'Candidats', 'values' => [$sex['national']['garcons'], $sex['national']['filles']]]]));
        } elseif ($sex['by_dren'] !== []) {
            $blocks = array_merge($blocks, $this->chartBlocks('sex', $c, 'Garçons et filles par DREN', array_column($sex['by_dren'], 'dren'), [
                ['name' => 'Garçons', 'values' => array_column($sex['by_dren'], 'garcons')],
                ['name' => 'Filles', 'values' => array_column($sex['by_dren'], 'filles')],
            ]));
        }

        return $blocks;
    }

    private function sectionAnomalies(array $d, array $c): array
    {
        $a = $d['anomalies'];
        $head = ['type' => 'heading', 'level' => 1, 'text' => 'Anomalies de saisie'];
        if ($a['total'] === 0) {
            return [$head, ['type' => 'note', 'tone' => 'ok', 'text' => 'Aucune anomalie détectée pour ce périmètre.']];
        }

        $byType = [];
        foreach ($a['by_type'] as $label => $count) {
            $byType[] = ['label' => $label, 'n' => $count];
        }

        return array_merge(
            [$head, ['type' => 'kpis', 'key' => 'anomalies_total', 'items' => [['label' => 'Anomalies détectées', 'value' => ReportText::fmt($a['total']), 'sub' => null, 'trend' => 'down']]]],
            $this->tableBlocks('anomalies_types', $c, 'Par type d\'anomalie', [$this->col('label', 'Type', 'text', 'left', 6), $this->col('n', 'Nombre', 'int', 'right', 1)], $byType),
            $this->chartBlocks('anomalies', $c, 'Anomalies par type', array_column($byType, 'label'), [['name' => 'Anomalies', 'values' => array_column($byType, 'n')]]),
            $this->tableBlocks('anomalies', $c, 'Détail des anomalies', [
                $this->col('label', 'Anomalie', 'text', 'left', 3),
                $this->col('dren', 'DREN', 'text', 'left', 2),
                $this->col('cisco', 'CISCO', 'text', 'left', 2),
                $this->col('centre', 'Centre', 'text', 'left', 3),
                $this->col('detail', 'Détail', 'text', 'left', 5),
            ], $a['rows'], null, (int) $c['max_rows'])
        );
    }

    // ---------------------------------------------------------------- helpers

    /** @return array{k:string,label:string,fmt:string,align:string,w:int} */
    private function col(string $key, string $label, string $fmt = 'text', string $align = 'left', int $weight = 2): array
    {
        return ['k' => $key, 'label' => $label, 'fmt' => $fmt, 'align' => $align, 'w' => $weight];
    }

    /** @return array<int,array<string,mixed>> */
    private function prevColumns(array $d): array
    {
        if (! $d['has_previous'] || $d['previous_level'] === 'none') {
            return [];
        }

        return [
            $this->col('prev_candidats', (string) $d['annee_prev'], 'int', 'right', 2),
            $this->col('diff', 'Écart', 'delta', 'right', 2),
            $this->col('pct', 'Évolution', 'pctsign', 'right', 2),
        ];
    }

    /** @return array<int,array{name:string,values:array<int,int|null>}> */
    private function candidatSeries(array $rows, array $d): array
    {
        $series = [['name' => (string) $d['annee'], 'values' => array_column($rows, 'candidats')]];
        if ($d['has_previous'] && $d['previous_level'] !== 'none') {
            $series[] = ['name' => (string) $d['annee_prev'], 'values' => array_column($rows, 'prev_candidats')];
        }

        return $series;
    }

    /** Ligne TOTAL : somme des colonnes numériques indiquées. @return array<string,mixed> */
    private function totals(array $rows, array $sumKeys, string $labelKey, array $d): array
    {
        $total = [$labelKey => 'TOTAL'];
        foreach ($sumKeys as $key) {
            $total[$key] = (int) array_sum(array_column($rows, $key));
        }
        if ($d['has_previous'] && $d['previous_level'] !== 'none') {
            $prev = array_filter(array_column($rows, 'prev_candidats'), fn ($v) => $v !== null);
            $total['prev_candidats'] = $prev === [] ? null : (int) array_sum($prev);
        }

        return $total;
    }

    /** Le tableau d'évolution mélange entiers et décimales : on formate ligne par ligne. */
    private function evolutionRowsForDisplay(array $rows): array
    {
        foreach ($rows as &$row) {
            foreach (['n', 'n1'] as $k) {
                if ($row[$k] !== null && $row['decimals'] === 0) {
                    $row[$k] = (int) $row[$k];
                }
            }
        }
        unset($row);

        return $rows;
    }

    private function noPreviousNote(bool $detailed = false): array
    {
        return ['type' => 'note', 'tone' => 'warn', 'text' => 'Aucune donnée de l\'année précédente n\'est disponible pour ce périmètre'
            .($detailed ? ' (comparaison par DREN/CISCO/centre)' : '')
            .'. Saisissez les totaux ou importez le fichier N-1 dans « Données de comparaison ».'];
    }

    /** @return array<int,array<string,mixed>> */
    private function tableBlocks(string $key, array $c, string $title, array $columns, array $rows, ?array $totals = null, ?int $limit = null): array
    {
        if (($c['display'][$key] ?? 'both') === 'chart') {
            return [];
        }
        if ($rows === []) {
            return [];
        }

        return [['type' => 'table', 'key' => $key, 'title' => $title, 'columns' => $columns, 'rows' => array_values($rows), 'totals' => $totals, 'limit' => $limit]];
    }

    /**
     * @param  array<int,string>  $labels
     * @param  array<int,array{name:string,values:array<int,mixed>}>  $series
     * @return array<int,array<string,mixed>>
     */
    private function chartBlocks(string $key, array $c, string $title, array $labels, array $series, ?string $force = null): array
    {
        $kind = $c['charts'][$key] ?? ($c['charts'][preg_replace('/_(dren|cisco|centre|types|langue|options)$/', '', $key)] ?? 'none');
        if ($kind === 'none' || ($c['display'][$key] ?? 'both') === 'table' || $labels === []) {
            return [];
        }
        if ($force !== null) {
            $kind = $force;
        }
        // Une série sans aucune valeur n'a rien à tracer.
        $hasValue = false;
        foreach ($series as $s) {
            foreach ($s['values'] as $v) {
                if ($v !== null) {
                    $hasValue = true;
                }
            }
        }
        if (! $hasValue) {
            return [];
        }

        return [['type' => 'chart', 'key' => $key, 'title' => $title, 'kind' => $kind, 'labels' => array_values($labels), 'series' => $series]];
    }
}

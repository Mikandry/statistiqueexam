<?php

namespace App\Services\Reports;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Détecte et corrige les écarts de noms entre le fichier N-1 importé et les référentiels actuels,
 * à DREN et CISCO identiques, afin que la comparaison centre par centre fonctionne.
 * Corriger = renommer les lignes importées (l'import N-1), jamais les référentiels.
 */
class NameMatchingService
{
    public const MIN_SUGGESTION = 45.0;
    public const AUTO_THRESHOLD = 85.0;

    public function __construct(
        private readonly ExamReportService $report,
        private readonly PreviousDataService $previous,
    ) {
    }

    /** Ressemblance de deux noms, de 0 à 100. */
    public function similarity(string $a, string $b): float
    {
        $na = ReportText::norm($a);
        $nb = ReportText::norm($b);
        if ($na === '' || $nb === '') {
            return 0.0;
        }
        if ($na === $nb) {
            return 100.0;
        }

        similar_text($na, $nb, $pct);
        $score = (float) $pct;

        if (str_contains($na, $nb) || str_contains($nb, $na)) {
            $score = max($score, 88.0);
        }
        $ta = array_unique(explode(' ', $na));
        $tb = array_unique(explode(' ', $nb));
        $union = count(array_unique(array_merge($ta, $tb)));
        if ($union > 0) {
            $score = max($score, count(array_intersect($ta, $tb)) / $union * 100);
        }

        return round($score, 1);
    }

    /**
     * DREN et CISCO du fichier importé qui n'existent pas (à l'orthographe près) dans les référentiels.
     *
     * @return array{drens:array<int,array<string,mixed>>,ciscos:array<int,array<string,mixed>>}
     */
    public function structureIssues(string $annee, string $type): array
    {
        $out = ['drens' => [], 'ciscos' => []];
        if (! Schema::hasTable('repartition_stats_imports')) {
            return $out;
        }

        $drens = DB::table('drens')->get(['id', 'nom']);
        $drenByNorm = [];
        foreach ($drens as $d) {
            $drenByNorm[ReportText::norm((string) $d->nom)] = (string) $d->nom;
        }

        $ciscosByDren = [];
        foreach (DB::table('ciscos as cs')->join('drens as d', 'd.id', '=', 'cs.dren_id')->get(['cs.nom as cisco', 'd.nom as dren']) as $r) {
            $ciscosByDren[ReportText::norm((string) $r->dren)][ReportText::norm((string) $r->cisco)] = (string) $r->cisco;
        }

        $groups = DB::table('repartition_stats_imports')
            ->where('annee', $annee)->where('type_examen', $type)
            ->selectRaw('dren, cisco, COUNT(*) as centres, SUM(total_candidats) as candidats')
            ->groupBy('dren', 'cisco')->get();

        $drenSeen = [];
        foreach ($groups as $g) {
            $dn = ReportText::norm((string) $g->dren);
            if (! isset($drenByNorm[$dn])) {
                $key = $dn;
                $drenSeen[$key] ??= ['from' => (string) $g->dren, 'centres' => 0, 'candidats' => 0];
                $drenSeen[$key]['centres'] += (int) $g->centres;
                $drenSeen[$key]['candidats'] += (int) $g->candidats;

                continue;
            }
            $known = $ciscosByDren[$dn] ?? [];
            if (! isset($known[ReportText::norm((string) $g->cisco)])) {
                $out['ciscos'][] = [
                    'dren' => $drenByNorm[$dn],
                    'from' => (string) $g->cisco,
                    'centres' => (int) $g->centres,
                    'candidats' => (int) $g->candidats,
                    'suggestions' => $this->best((string) $g->cisco, array_values($known)),
                ];
            }
        }
        foreach ($drenSeen as $item) {
            $item['suggestions'] = $this->best($item['from'], array_values($drenByNorm));
            $out['drens'][] = $item;
        }

        return $out;
    }

    /**
     * Centres N-1 introuvables cette année dans la même CISCO, avec les centres actuels qui leur ressemblent.
     *
     * @return array<int,array<string,mixed>>
     */
    public function centreIssues(string $annee, string $type, string $anneePrev): array
    {
        $data = $this->report->build([
            'annee' => $annee, 'type_examen' => $type, 'annee_prev' => $anneePrev,
            'dren_id' => 0, 'cisco_id' => 0, 'cc_id' => 0,
        ]);
        if (! $data['has_previous'] || $data['previous_level'] !== 'centre') {
            return [];
        }

        $currentByCisco = [];
        foreach ($data['unmatched_current'] as $c) {
            $currentByCisco[$this->previous->ciscoKey($c['dren'], $c['cisco'])][] = $c;
        }

        $issues = [];
        foreach ($data['unmatched_prev'] as $p) {
            $pool = $currentByCisco[$this->previous->ciscoKey($p['dren'], $p['cisco'])] ?? [];
            $suggestions = [];
            foreach ($pool as $c) {
                $score = round($this->similarity($p['centre_ecrit'], $c['centre_ecrit']) * 0.8
                    + ($p['centre_correction'] !== '' ? $this->similarity($p['centre_correction'], $c['centre_correction']) * 0.2 : $this->similarity($p['centre_ecrit'], $c['centre_ecrit']) * 0.2), 1);
                if ($score >= self::MIN_SUGGESTION) {
                    $suggestions[] = [
                        'id' => $c['id'], 'score' => $score,
                        'label' => $c['centre_ecrit'].' — '.$c['centre_correction'].' ('.ReportText::fmt($c['candidats']).' cand.)',
                    ];
                }
            }
            usort($suggestions, fn ($a, $b) => $b['score'] <=> $a['score']);

            $issues[] = [
                'row_id' => $p['id'], 'dren' => $p['dren'], 'cisco' => $p['cisco'],
                'cc' => $p['centre_correction'], 'ce' => $p['centre_ecrit'],
                'candidats' => $p['candidats'], 'salles' => $p['salles'],
                'suggestions' => array_slice($suggestions, 0, 4),
                'pool' => count($pool),
            ];
        }

        // Les mieux suggérés d'abord.
        usort($issues, fn ($a, $b) => (($b['suggestions'][0]['score'] ?? 0) <=> ($a['suggestions'][0]['score'] ?? 0)) ?: strcmp($a['cisco'].$a['ce'], $b['cisco'].$b['ce']));

        return $issues;
    }

    // ------------------------------------------------------------- corrections

    /** Renomme une DREN dans tout l'import d'une année. @return int lignes touchées */
    public function renameDren(string $annee, string $from, string $to): int
    {
        $count = 0;
        foreach (DB::table('repartition_stats_imports')->where('annee', $annee)->where('dren', $from)->get() as $row) {
            $this->moveRow($row, ['dren' => $to]);
            $count++;
        }

        return $count;
    }

    /** Renomme une CISCO (dans une DREN donnée) dans l'import centre par centre et dans l'import par CISCO. */
    public function renameCisco(string $annee, string $dren, string $from, string $to): int
    {
        $count = 0;
        foreach (DB::table('repartition_stats_imports')->where('annee', $annee)->where('cisco', $from)->get() as $row) {
            if (ReportText::norm((string) $row->dren) === ReportText::norm($dren)) {
                $this->moveRow($row, ['cisco' => $to]);
                $count++;
            }
        }
        if (Schema::hasTable('repartition_stats_dren_imports')) {
            $count += DB::table('repartition_stats_dren_imports')->where('annee', $annee)->where('cisco', $from)->update(['cisco' => $to]);
        }

        return $count;
    }

    /** Associe une ligne importée à un centre d'écrit actuel : elle prend ses noms (DREN, CISCO, centre). */
    public function matchCentre(int $rowId, int $centreEcritId): bool
    {
        $row = DB::table('repartition_stats_imports')->where('id', $rowId)->first();
        $target = DB::table('centre_ecrits as ce')
            ->join('centre_corrections as cc', 'cc.id', '=', 'ce.centre_correction_id')
            ->join('ciscos as cs', 'cs.id', '=', 'cc.cisco_id')
            ->leftJoin('drens as d', 'd.id', '=', 'cs.dren_id')
            ->where('ce.id', $centreEcritId)
            ->first(['ce.nom as ce', 'cc.nom as cc', 'cs.nom as cisco', 'd.nom as dren']);
        if (! $row || ! $target) {
            return false;
        }

        $this->moveRow($row, [
            'dren' => (string) ($target->dren ?? $row->dren),
            'cisco' => (string) $target->cisco,
            'centre_correction' => (string) $target->cc,
            'centre_ecrit' => (string) $target->ce,
        ]);

        return true;
    }

    /**
     * Applique toutes les suggestions dont le score atteint le seuil.
     *
     * @return array{drens:int,ciscos:int,centres:int}
     */
    public function autoApply(string $annee, string $type, string $anneePrev, float $threshold = self::AUTO_THRESHOLD): array
    {
        $done = ['drens' => 0, 'ciscos' => 0, 'centres' => 0];

        // 1. Noms de structure d'abord : ils conditionnent le rapprochement des centres.
        $structure = $this->structureIssues($annee, $type);
        foreach ($structure['drens'] as $issue) {
            $best = $issue['suggestions'][0] ?? null;
            if ($best && $best['score'] >= $threshold) {
                $done['drens'] += $this->renameDren($annee, $issue['from'], $best['label']) > 0 ? 1 : 0;
            }
        }
        $structure = $this->structureIssues($annee, $type);
        foreach ($structure['ciscos'] as $issue) {
            $best = $issue['suggestions'][0] ?? null;
            if ($best && $best['score'] >= $threshold) {
                $done['ciscos'] += $this->renameCisco($annee, $issue['dren'], $issue['from'], $best['label']) > 0 ? 1 : 0;
            }
        }

        // 2. Centres.
        $used = [];
        foreach ($this->centreIssues($annee, $type, $anneePrev) as $issue) {
            $best = $issue['suggestions'][0] ?? null;
            if ($best && $best['score'] >= $threshold && ! isset($used[$best['id']])) {
                if ($this->matchCentre((int) $issue['row_id'], (int) $best['id'])) {
                    $used[$best['id']] = true;
                    $done['centres']++;
                }
            }
        }

        return $done;
    }

    // ----------------------------------------------------------------- privé

    /** @return array<int,array{label:string,score:float}> */
    private function best(string $name, array $pool): array
    {
        $scored = [];
        foreach ($pool as $candidate) {
            $score = $this->similarity($name, (string) $candidate);
            if ($score >= self::MIN_SUGGESTION) {
                $scored[] = ['label' => (string) $candidate, 'score' => $score];
            }
        }
        usort($scored, fn ($a, $b) => $b['score'] <=> $a['score']);

        return array_slice($scored, 0, 3);
    }

    /**
     * Met à jour les noms d'une ligne importée et recalcule sa clé. Si la nouvelle clé existe déjà
     * (même centre importé deux fois sous deux noms), les deux lignes sont fusionnées.
     */
    private function moveRow(object $row, array $changes): void
    {
        $names = [
            'dren' => $changes['dren'] ?? (string) $row->dren,
            'cisco' => $changes['cisco'] ?? (string) $row->cisco,
            'centre_correction' => $changes['centre_correction'] ?? (string) $row->centre_correction,
            'centre_ecrit' => $changes['centre_ecrit'] ?? (string) $row->centre_ecrit,
        ];
        $newKey = ReportText::legacyCentreKey((string) $row->type_examen, $names['dren'], $names['cisco'], $names['centre_correction'], $names['centre_ecrit']);

        $existing = DB::table('repartition_stats_imports')
            ->where('annee', $row->annee)->where('type_examen', $row->type_examen)
            ->where('centre_key', $newKey)->where('id', '!=', $row->id)->first();

        if ($existing) {
            $merge = [
                'total_salles' => (int) $existing->total_salles + (int) $row->total_salles,
                'total_candidats' => (int) $existing->total_candidats + (int) $row->total_candidats,
                'updated_at' => now(),
            ];
            foreach (['anglais', 'espagnol', 'allemand', 'option_b'] as $lang) {
                if (Schema::hasColumn('repartition_stats_imports', $lang) && ($existing->{$lang} !== null || $row->{$lang} !== null)) {
                    $merge[$lang] = (int) $existing->{$lang} + (int) $row->{$lang};
                }
            }
            DB::table('repartition_stats_imports')->where('id', $existing->id)->update($merge);
            DB::table('repartition_stats_imports')->where('id', $row->id)->delete();

            return;
        }

        DB::table('repartition_stats_imports')->where('id', $row->id)->update($names + ['centre_key' => $newKey, 'updated_at' => now()]);
    }
}

<?php

namespace App\Services\Reports;

use App\Services\AnomalyDetectionService;
use App\Services\BepcInscriptionConfig;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Calcule toutes les données d'un rapport pour UN examen (BEPC ou CEPE) :
 * chiffres clés, DREN / CISCO / centres, handicap, langues, classements, évolution par rapport à N-1,
 * sexe, anomalies. Les règles de comptage reprennent celles du module de statistiques existant :
 *  - CEPE = lignes « TOTAL » ; BEPC = toutes les autres ;
 *  - BEPC : si le centre a des lignes TOTAL_BEPC on les somme, sinon on somme les langues
 *    (hors « Etranger (anglais obligatoire) ») ;
 *  - une salle sans aucun candidat n'est pas comptée.
 */
class ExamReportService
{
    public const TYPES = ['BEPC', 'CEPE'];
    private const CEPE_KEY = 'TOTAL';
    private const BEPC_TOTAL = 'TOTAL_BEPC';
    private const FOREIGN_EXCLUDED = 'Etranger (anglais obligatoire)';

    public function __construct(
        private readonly PreviousDataService $previous,
        private readonly AnomalyDetectionService $anomalies,
    ) {
    }

    /** @return array<int,string> */
    public function years(): array
    {
        return DB::table('repartition_salles')->select('annee')->distinct()->orderByDesc('annee')->pluck('annee')->map(fn ($y) => (string) $y)->all();
    }

    /**
     * Nettoie les filtres reçus (URL ou formulaire).
     *
     * @return array{annee:string,type_examen:string,annee_prev:string,dren_id:int,cisco_id:int,cc_id:int}
     */
    public function filtersFrom(array $input): array
    {
        $years = $this->years();
        $annee = trim((string) ($input['annee'] ?? ''));
        if ($annee === '' || ! in_array($annee, $years, true)) {
            $annee = $years[0] ?? '';
        }

        $type = strtoupper(trim((string) ($input['type_examen'] ?? 'BEPC')));
        if (! in_array($type, self::TYPES, true)) {
            $type = 'BEPC';
        }

        $prev = trim((string) ($input['annee_prev'] ?? ''));
        if ($prev === 'none') {
            $prev = '';
        } elseif ($prev === '') {
            $prev = $this->previous->suggestYear($annee, $type) ?? '';
        }

        return [
            'annee' => $annee,
            'type_examen' => $type,
            'annee_prev' => $prev,
            'dren_id' => (int) ($input['dren_id'] ?? 0),
            'cisco_id' => (int) ($input['cisco_id'] ?? 0),
            'cc_id' => (int) ($input['cc_id'] ?? 0),
        ];
    }

    /** @return array<string,mixed> */
    public function build(array $f): array
    {
        $scope = $this->resolveScope($f);
        $annee = $f['annee'];
        $type = $f['type_examen'];

        $centres = $this->loadCentres($annee, $type, $f);
        $handicap = $this->loadHandicap($annee, $type, $f);
        $programmes = $this->applyCategories($centres, $annee, $type, $f);

        $prev = $f['annee_prev'] !== ''
            ? $this->previous->load($f['annee_prev'], $type, ['dren' => $scope['dren'], 'cisco' => $scope['cisco'], 'cc' => $scope['cc']])
            : null;
        $hasPrev = $prev !== null && $prev['level'] !== 'none' || ($prev !== null && $prev['national']['candidats'] !== null);

        // --- Rattache le handicap aux centres.
        foreach ($handicap['by_centre'] as $centreId => $info) {
            if (isset($centres[$centreId])) {
                $centres[$centreId]['handicap'] = $info['total'];
                $centres[$centreId]['handicap_types'] = $info['types'];
            }
        }

        // --- Rapprochement N / N-1 au niveau centre.
        $matchedPrevKeys = [];
        foreach ($centres as $id => $c) {
            $key = $this->previous->centreKey($c['dren'], $c['cisco'], $c['centre_correction'], $c['centre_ecrit']);
            $p = null;
            if ($hasPrev && $prev['level'] === 'centre') {
                $p = $prev['centres'][$key] ?? null;
                if ($p !== null) {
                    $matchedPrevKeys[$key] = true;
                } else {
                    // Fichier N-1 sans centre de correction : on rapproche sur DREN + CISCO + centre d'écrit
                    // si, et seulement si, la correspondance est unique.
                    $loose = ReportText::norm($c['dren']).'|'.ReportText::norm($c['cisco']).'|'.ReportText::norm($c['centre_ecrit']);
                    $options = array_values(array_filter(
                        $prev['loose'][$loose] ?? [],
                        fn ($k) => ! isset($matchedPrevKeys[$k]) && ($prev['centres'][$k]['centre_correction'] ?? 'x') === ''
                    ));
                    if (count($options) === 1) {
                        $matchedPrevKeys[$options[0]] = true;
                        $p = $prev['centres'][$options[0]];
                    }
                }
            }
            $centres[$id] = $this->applyPrev($c, $p, $hasPrev && $prev['level'] === 'centre');
        }

        $unmatchedPrev = [];
        if ($hasPrev && $prev['level'] === 'centre') {
            foreach ($prev['centres'] as $key => $p) {
                if (! isset($matchedPrevKeys[$key])) {
                    $unmatchedPrev[] = $p;
                }
            }
        }

        // --- Agrégats CISCO / DREN.
        $byCisco = [];
        $byDren = [];
        $ccSeen = [];
        foreach ($centres as $c) {
            $ck = $c['cisco_id'];
            $dk = $c['dren_id'];
            $byCisco[$ck] ??= ['dren_id' => $dk, 'dren' => $c['dren'], 'cisco_id' => $ck, 'cisco' => $c['cisco'],
                'candidats' => 0, 'salles' => 0, 'centres_ecrit' => 0, 'centres_correction' => 0, 'handicap' => 0, 'eps' => 0];
            $byDren[$dk] ??= ['dren_id' => $dk, 'dren' => $c['dren'], 'candidats' => 0, 'salles' => 0, 'centres_ecrit' => 0,
                'centres_correction' => 0, 'ciscos' => 0, 'handicap' => 0, 'eps' => 0, '_cisco' => []];
            $byCisco[$ck]['candidats'] += $c['candidats'];
            $byCisco[$ck]['salles'] += $c['salles'];
            $byCisco[$ck]['centres_ecrit']++;
            $byCisco[$ck]['handicap'] += (int) $c['handicap'];
            $byCisco[$ck]['eps'] += (int) $c['eps'];
            $byDren[$dk]['candidats'] += $c['candidats'];
            $byDren[$dk]['salles'] += $c['salles'];
            $byDren[$dk]['centres_ecrit']++;
            $byDren[$dk]['handicap'] += (int) $c['handicap'];
            $byDren[$dk]['eps'] += (int) $c['eps'];
            foreach ($c['programmes'] as $programmeCode => $programmeCount) {
                $byDren[$dk]['programmes'][$programmeCode] = ($byDren[$dk]['programmes'][$programmeCode] ?? 0) + $programmeCount;
                $byCisco[$ck]['programmes'][$programmeCode] = ($byCisco[$ck]['programmes'][$programmeCode] ?? 0) + $programmeCount;
            }
            $ccKeyCisco = $ck.'|'.$c['cc_id'];
            if (! isset($ccSeen['c'.$ccKeyCisco])) {
                $ccSeen['c'.$ccKeyCisco] = true;
                $byCisco[$ck]['centres_correction']++;
                $byDren[$dk]['centres_correction']++;
            }
            $byDren[$dk]['_cisco'][$ck] = true;
        }
        foreach ($byDren as $k => $row) {
            $byDren[$k]['ciscos'] = count($row['_cisco']);
            unset($byDren[$k]['_cisco']);
        }

        $levelPrev = $hasPrev && $prev['level'] !== 'none';
        foreach ($byCisco as $k => $row) {
            $p = $levelPrev ? ($prev['ciscos'][$this->previous->ciscoKey($row['dren'], $row['cisco'])] ?? null) : null;
            $byCisco[$k] = $this->applyPrev($row, $p, $levelPrev);
        }
        foreach ($byDren as $k => $row) {
            $p = $levelPrev ? ($prev['drens'][ReportText::norm($row['dren'])] ?? null) : null;
            $byDren[$k] = $this->applyPrev($row, $p, $levelPrev);
        }

        $centresList = collect($centres)->sortBy([['dren', 'asc'], ['cisco', 'asc'], ['centre_correction', 'asc'], ['centre_ecrit', 'asc']])->values()->all();
        $drenList = collect($byDren)->sortBy('dren')->values()->all();
        $ciscoList = collect($byCisco)->sortBy([['dren', 'asc'], ['cisco', 'asc']])->values()->all();

        // --- National.
        $langues = [];
        foreach ($centres as $c) {
            foreach ($c['langues'] as $label => $n) {
                $langues[$label] = ($langues[$label] ?? 0) + $n;
            }
        }
        $totalCandidats = (int) array_sum(array_column($centres, 'candidats'));
        $totalSalles = (int) array_sum(array_column($centres, 'salles'));
        $national = [
            'candidats' => $totalCandidats,
            'salles' => $totalSalles,
            'centres_ecrit' => count($centres),
            'centres_correction' => count(array_unique(array_map(fn ($c) => $c['cc_id'], $centres))),
            'ciscos' => count($byCisco),
            'drens' => count($byDren),
            'handicap' => $handicap['total'],
            'eps_inaptes' => (int) array_sum(array_column($centres, 'eps')),
            'moyenne_par_salle' => $totalSalles > 0 ? round($totalCandidats / $totalSalles, 1) : null,
            'langues' => $langues,
            'handicap_types' => $handicap['types'],
        ];
        $registered = $this->countRegistered($type, $f);

        $previousNational = $hasPrev ? $prev['national'] : $this->previous->emptyNational();
        if ($hasPrev && $previousNational['candidats'] !== null && $previousNational['salles'] !== null && $previousNational['salles'] > 0) {
            $previousNational['moyenne_par_salle'] = round($previousNational['candidats'] / $previousNational['salles'], 1);
        } else {
            $previousNational['moyenne_par_salle'] = null;
        }

        return [
            'filters' => $f,
            'scope' => $scope,
            'annee' => $annee,
            'annee_prev' => $f['annee_prev'],
            'type' => $type,
            'generated_at' => now()->format('d/m/Y H:i'),
            'has_data' => $centres !== [],
            'has_previous' => $hasPrev,
            'previous_level' => $prev['level'] ?? 'none',
            'national' => $national,
            'previous_national' => $previousNational,
            'registered' => $registered,
            'evolution' => $this->buildEvolution($national, $previousNational, $hasPrev, $type),
            'programmes' => $programmes,
            'langues' => $this->buildLangues($langues, $previousNational['langues'] ?? []),
            'handicap' => $this->buildHandicapRows($handicap['types'], $previousNational['handicap_types'] ?? [], $handicap['total'], $previousNational['handicap'] ?? null, $hasPrev),
            'by_dren' => $drenList,
            'by_cisco' => $ciscoList,
            'by_centre' => $centresList,
            'ranking_dren' => $this->rank($drenList, fn ($r) => $r['dren']),
            'ranking_cisco' => $this->rank($ciscoList, fn ($r) => $r['cisco'].' ('.$r['dren'].')'),
            'ranking_centre' => $this->rank($centresList, fn ($r) => $r['centre_ecrit'].' — '.$r['cisco']),
            'sex' => $this->loadSex($annee, $type, $scope),
            'anomalies' => $this->loadAnomalies($annee, $scope),
            'trend' => $this->buildTrend($type, $annee, $totalCandidats),
            'unmatched_prev' => $unmatchedPrev,
            'unmatched_current' => array_values(array_filter($centresList, fn ($c) => $hasPrev && $prev['level'] === 'centre' && $c['prev_candidats'] === null)),
        ];
    }

    /**
     * Liste des centres saisis d'une session (sans filtre géographique), avec le détail par programme.
     * Utilisée par le plan de comptage des enveloppes.
     *
     * @return array<int,array<string,mixed>>
     */
    public function centreList(string $annee, string $type): array
    {
        $f = ['dren_id' => 0, 'cisco_id' => 0, 'cc_id' => 0];
        $centres = $this->loadCentres($annee, $type, $f);
        $this->applyCategories($centres, $annee, $type, $f);

        return array_values($centres);
    }

    /** @return array{dren:string,cisco:string,cc:string,label:string} */
    private function resolveScope(array $f): array
    {
        $dren = $f['dren_id'] > 0 ? (string) DB::table('drens')->where('id', $f['dren_id'])->value('nom') : '';
        $cisco = $f['cisco_id'] > 0 ? (string) DB::table('ciscos')->where('id', $f['cisco_id'])->value('nom') : '';
        $cc = $f['cc_id'] > 0 ? (string) DB::table('centre_corrections')->where('id', $f['cc_id'])->value('nom') : '';

        if ($dren === '' && $f['cisco_id'] > 0) {
            // CISCO choisie sans DREN : on retrouve la DREN pour que la comparaison N-1 reste exacte.
            $dren = (string) DB::table('ciscos as cs')->leftJoin('drens as d', 'd.id', '=', 'cs.dren_id')->where('cs.id', $f['cisco_id'])->value('d.nom');
        }

        $parts = array_values(array_filter([$dren, $cisco, $cc], fn ($v) => $v !== ''));

        return ['dren' => $dren, 'cisco' => $cisco, 'cc' => $cc, 'label' => $parts === [] ? 'National' : implode(' › ', $parts)];
    }

    /** @return array<int,array<string,mixed>> */
    private function loadCentres(string $annee, string $type, array $f): array
    {
        if ($annee === '') {
            return [];
        }

        $query = DB::table('repartition_salles as rs')
            ->join('centre_ecrits as ce', 'ce.id', '=', 'rs.centre_ecrit_id')
            ->join('centre_corrections as cc', 'cc.id', '=', 'ce.centre_correction_id')
            ->join('ciscos as cs', 'cs.id', '=', 'cc.cisco_id')
            ->leftJoin('drens as d', 'd.id', '=', 'cs.dren_id')
            ->where('rs.annee', $annee)
            ->select([
                'rs.centre_ecrit_id', 'rs.langue', 'rs.numero_salle', 'rs.effectif', 'rs.eps_inapt_effectif',
                'ce.nom as ce_nom', 'cc.id as cc_id', 'cc.nom as cc_nom', 'cs.id as cs_id', 'cs.nom as cs_nom',
                'd.id as d_id', 'd.nom as d_nom',
            ]);

        if ($type === 'CEPE') {
            $query->where('rs.langue', self::CEPE_KEY);
        } else {
            $query->where('rs.langue', '!=', self::CEPE_KEY);
        }
        if ($f['dren_id'] > 0) {
            $query->where('cs.dren_id', $f['dren_id']);
        }
        if ($f['cisco_id'] > 0) {
            $query->where('cs.id', $f['cisco_id']);
        }
        if ($f['cc_id'] > 0) {
            $query->where('cc.id', $f['cc_id']);
        }

        $acc = [];
        foreach ($query->cursor() as $r) {
            $id = (int) $r->centre_ecrit_id;
            $acc[$id] ??= [
                'id' => $id,
                'dren_id' => (int) ($r->d_id ?? 0),
                'dren' => (string) ($r->d_nom ?? 'Sans DREN'),
                'cisco_id' => (int) $r->cs_id,
                'cisco' => (string) $r->cs_nom,
                'cc_id' => (int) $r->cc_id,
                'centre_correction' => (string) $r->cc_nom,
                'centre_ecrit' => (string) $r->ce_nom,
                'rooms' => [],
                'room_tot' => [],
                'room_other' => [],
                'tot_bepc' => 0,
                'has_tot' => false,
                'sum_other' => 0,
                'langues' => [],
                'eps' => 0,
            ];

            $langue = (string) $r->langue;
            $eff = (int) $r->effectif;
            $room = (int) $r->numero_salle;
            $acc[$id]['eps'] += (int) ($r->eps_inapt_effectif ?? 0);

            if ($langue === self::FOREIGN_EXCLUDED) {
                $acc[$id]['rooms'][$room] ??= 0;

                continue;
            }
            $acc[$id]['rooms'][$room] = ($acc[$id]['rooms'][$room] ?? 0) + $eff;

            if ($langue === self::BEPC_TOTAL) {
                $acc[$id]['tot_bepc'] += $eff;
                $acc[$id]['has_tot'] = true;
                $acc[$id]['room_tot'][$room] = ($acc[$id]['room_tot'][$room] ?? 0) + $eff;

                continue;
            }
            $acc[$id]['sum_other'] += $eff;
            $acc[$id]['room_other'][$room] = ($acc[$id]['room_other'][$room] ?? 0) + $eff;
            if ($type === 'BEPC' && $langue !== self::CEPE_KEY) {
                $label = $this->languageLabel($langue);
                $acc[$id]['langues'][$label] = ($acc[$id]['langues'][$label] ?? 0) + $eff;
            }
        }

        $centres = [];
        foreach ($acc as $id => $c) {
            $salles = count(array_filter($c['rooms'], fn ($sum) => $sum > 0));
            $candidats = $c['has_tot'] ? $c['tot_bepc'] : $c['sum_other'];
            if ($salles === 0 && $candidats === 0) {
                continue;
            }
            // Une ligne par salle occupée, dans l'ordre des numéros : c'est le numérotage des PE (PE1 = première salle…).
            $roomSizes = [];
            $rooms = array_filter($c['rooms'], fn ($sum) => $sum > 0);
            ksort($rooms);
            foreach (array_keys($rooms) as $roomNumber) {
                $roomSizes[] = [(int) $roomNumber, $c['has_tot'] ? (int) ($c['room_tot'][$roomNumber] ?? 0) : (int) ($c['room_other'][$roomNumber] ?? 0)];
            }
            $centres[$id] = [
                'room_sizes' => $roomSizes,
                'id' => $id,
                'dren_id' => $c['dren_id'], 'dren' => $c['dren'],
                'cisco_id' => $c['cisco_id'], 'cisco' => $c['cisco'],
                'cc_id' => $c['cc_id'], 'centre_correction' => $c['centre_correction'],
                'centre_ecrit' => $c['centre_ecrit'],
                'candidats' => $candidats,
                'salles' => $salles,
                'langues' => $c['langues'],
                'eps' => $c['eps'],
                'handicap' => 0,
                'handicap_types' => [],
            ];
        }

        return $centres;
    }

    /** @return array{total:int,types:array<string,int>,by_centre:array<int,array{total:int,types:array<string,int>}>} */
    private function loadHandicap(string $annee, string $type, array $f): array
    {
        $out = ['total' => 0, 'types' => [], 'by_centre' => []];
        if ($annee === '' || ! Schema::hasTable('repartition_salles_specifiques')) {
            return $out;
        }

        $query = DB::table('repartition_salles_specifiques as rss')
            ->join('centre_ecrits as ce', 'ce.id', '=', 'rss.centre_ecrit_id')
            ->join('centre_corrections as cc', 'cc.id', '=', 'ce.centre_correction_id')
            ->join('ciscos as cs', 'cs.id', '=', 'cc.cisco_id')
            ->where('rss.annee', $annee)
            ->where('rss.type_examen', $type)
            ->select(['rss.centre_ecrit_id', 'rss.type_handicap']);
        if ($f['dren_id'] > 0) {
            $query->where('cs.dren_id', $f['dren_id']);
        }
        if ($f['cisco_id'] > 0) {
            $query->where('cs.id', $f['cisco_id']);
        }
        if ($f['cc_id'] > 0) {
            $query->where('cc.id', $f['cc_id']);
        }

        $labels = [];
        foreach ($query->cursor() as $r) {
            $label = ReportText::handicapLabel((string) $r->type_handicap);
            $key = ReportText::norm($label);
            $labels[$key] ??= $label;
            $label = $labels[$key];
            $id = (int) $r->centre_ecrit_id;

            $out['total']++;
            $out['types'][$label] = ($out['types'][$label] ?? 0) + 1;
            $out['by_centre'][$id] ??= ['total' => 0, 'types' => []];
            $out['by_centre'][$id]['total']++;
            $out['by_centre'][$id]['types'][$label] = ($out['by_centre'][$id]['types'][$label] ?? 0) + 1;
        }
        arsort($out['types']);

        return $out;
    }

    private function languageLabel(string $raw): string
    {
        return match (ReportText::norm($raw)) {
            'anglais' => 'Anglais',
            'esp', 'espagnol' => 'Espagnol',
            'allemand' => 'Allemand',
            'option b' => 'Option B',
            default => trim($raw),
        };
    }

    /**
     * Saisie BEPC par programme : remplace le détail par langue de chaque centre par celui des catégories
     * (PS option A + langue, PS option B, PE avec / sans anglais) et prépare les tableaux « Programmes ».
     *
     * @param  array<int,array<string,mixed>>  $centres
     * @return array{has:bool,by_programme:array<int,array<string,mixed>>,detail:array<int,array<string,mixed>>}
     */
    private function applyCategories(array &$centres, string $annee, string $type, array $f): array
    {
        $empty = ['has' => false, 'by_programme' => [], 'detail' => []];
        foreach ($centres as $id => $c) {
            $centres[$id]['programmes'] = [];
        }
        if ($type !== 'BEPC' || $annee === '' || ! Schema::hasTable('repartition_salle_categories')) {
            return $empty;
        }

        $query = DB::table('repartition_salle_categories as rc')
            ->join('centre_ecrits as ce', 'ce.id', '=', 'rc.centre_ecrit_id')
            ->join('centre_corrections as cc', 'cc.id', '=', 'ce.centre_correction_id')
            ->join('ciscos as cs', 'cs.id', '=', 'cc.cisco_id')
            ->where('rc.annee', $annee)
            ->select(['rc.centre_ecrit_id', 'rc.numero_salle', 'rc.categorie', 'rc.effectif']);
        if ($f['dren_id'] > 0) {
            $query->where('cs.dren_id', $f['dren_id']);
        }
        if ($f['cisco_id'] > 0) {
            $query->where('cs.id', $f['cisco_id']);
        }
        if ($f['cc_id'] > 0) {
            $query->where('cc.id', $f['cc_id']);
        }

        $config = new BepcInscriptionConfig();
        $meta = $config->byCode();
        $perCentre = [];
        $totals = [];
        $roomSets = [];
        $centreSets = [];
        foreach ($query->cursor() as $r) {
            $id = (int) $r->centre_ecrit_id;
            $code = (string) $r->categorie;
            $n = (int) $r->effectif;
            $perCentre[$id][$code] = ($perCentre[$id][$code] ?? 0) + $n;
            $totals[$code] = ($totals[$code] ?? 0) + $n;
            if ($n > 0) {
                $programmeOfRow = (string) ($meta[$code]['programme'] ?? '?');
                $roomSets[$programmeOfRow][$id.'|'.$r->numero_salle] = true;
                $centreSets[$programmeOfRow][$id] = true;
            }
        }
        if ($totals === []) {
            return $empty;
        }

        $languageLabels = ['allemand' => 'Allemand', 'espagnol' => 'Espagnol', 'anglais' => 'Anglais', 'option_b' => 'Option B', 'sans_langue' => 'Sans anglais (PE)'];
        foreach ($perCentre as $id => $codes) {
            if (! isset($centres[$id])) {
                continue;
            }
            $langues = [];
            foreach ($codes as $code => $n) {
                $category = $meta[$code] ?? ['programme' => '?', 'option' => '', 'langue' => '', 'label' => $code];
                $key = BepcInscriptionConfig::languageKey($category);
                $label = $languageLabels[$key] ?? (string) $category['label'];
                $langues[$label] = ($langues[$label] ?? 0) + $n;
                $programme = (string) $category['programme'];
                $centres[$id]['programmes'][$programme] = ($centres[$id]['programmes'][$programme] ?? 0) + $n;
            }
            $centres[$id]['langues'] = $langues;
            $centres[$id]['categories'] = $codes;
        }

        // Tableaux nationaux, dans l'ordre configuré.
        $grand = array_sum($totals);
        $byProgramme = [];
        $detail = [];
        foreach ($config->get()['categories'] as $category) {
            $n = $totals[$category['code']] ?? 0;
            if ($n === 0 && ! $category['active']) {
                continue;
            }
            $programme = (string) $category['programme'];
            $byProgramme[$programme] = ($byProgramme[$programme] ?? 0) + $n;
            $detail[] = [
                'code' => $category['code'],
                'option_code' => (string) $category['option'],
                'langue' => (string) $category['langue'],
                'programme' => $programme,
                'option' => (string) $category['option'] !== '' ? 'Option '.$category['option'] : '—',
                'label' => (string) $category['label'],
                'full' => $config->fullLabel($category),
                'n' => $n,
                'part' => $grand > 0 ? round($n / $grand * 100, 1) : null,
            ];
        }
        $programmeLabels = $config->get()['programmes'];
        $programmeRows = [];
        foreach ($byProgramme as $programme => $n) {
            $programmeRows[] = [
                'programme' => $programme,
                'label' => $programmeLabels[$programme] ?? ('Programme '.$programme),
                'n' => $n,
                'part' => $grand > 0 ? round($n / $grand * 100, 1) : null,
                'salles' => count($roomSets[$programme] ?? []),
                'centres' => count($centreSets[$programme] ?? []),
            ];
        }

        return ['has' => true, 'by_programme' => $programmeRows, 'detail' => $detail];
    }

    /** @return array{registered:int} */
    private function countRegistered(string $type, array $f): array
    {
        $query = DB::table('centre_ecrits as ce')
            ->join('centre_corrections as cc', 'cc.id', '=', 'ce.centre_correction_id')
            ->join('ciscos as cs', 'cs.id', '=', 'cc.cisco_id')
            ->where('ce.type_examen', $type);
        if ($f['dren_id'] > 0) {
            $query->where('cs.dren_id', $f['dren_id']);
        }
        if ($f['cisco_id'] > 0) {
            $query->where('cs.id', $f['cisco_id']);
        }
        if ($f['cc_id'] > 0) {
            $query->where('cc.id', $f['cc_id']);
        }

        return ['registered' => (int) $query->count('ce.id')];
    }

    /** Ajoute les colonnes N-1 / écart / % à une ligne. */
    private function applyPrev(array $row, ?array $prev, bool $comparisonOn): array
    {
        $row['prev_candidats'] = $prev['candidats'] ?? null;
        $row['prev_salles'] = $prev['salles'] ?? null;
        $row['diff'] = null;
        $row['pct'] = null;
        $row['statut'] = '';

        if ($row['prev_candidats'] !== null) {
            $row['diff'] = (int) $row['candidats'] - (int) $row['prev_candidats'];
            $row['pct'] = $row['prev_candidats'] > 0 ? round($row['diff'] / $row['prev_candidats'] * 100, 1) : null;
            $row['statut'] = $row['diff'] > 0 ? 'Hausse' : ($row['diff'] < 0 ? 'Baisse' : 'Stable');
        } elseif ($comparisonOn) {
            $row['statut'] = 'Nouveau';
        }

        return $row;
    }

    /** @return array<int,array<string,mixed>> */
    private function buildEvolution(array $n, array $p, bool $hasPrev, string $type): array
    {
        $metrics = [
            ['candidats', 'Candidats', 0],
            ['salles', 'Salles', 0],
            ['centres_ecrit', 'Centres d\'écrit', 0],
            ['centres_correction', 'Centres de correction', 0],
            ['handicap', 'Candidats en situation de handicap', 0],
        ];
        if ($type === 'BEPC') {
            $metrics[] = ['eps_inaptes', 'Candidats inaptes à l\'EPS', 0];
        }
        $metrics[] = ['moyenne_par_salle', 'Moyenne de candidats par salle', 1];

        $rows = [];
        foreach ($metrics as [$key, $label, $decimals]) {
            $current = $n[$key] ?? null;
            $before = $hasPrev ? ($p[$key] ?? null) : null;
            $diff = ($current !== null && $before !== null) ? round($current - $before, $decimals) : null;
            if ($diff !== null && $decimals === 0) {
                $diff = (int) $diff;
            }
            $pct = ($diff !== null && $before > 0) ? round($diff / $before * 100, 1) : null;
            $rows[] = ['key' => $key, 'label' => $label, 'n' => $current, 'n1' => $before, 'diff' => $diff, 'pct' => $pct, 'decimals' => $decimals];
        }

        return $rows;
    }

    /** @return array<int,array<string,mixed>> */
    private function buildLangues(array $current, array $previous): array
    {
        if ($current === []) {
            return [];
        }
        $total = array_sum($current);
        $rows = [];
        foreach ($current as $label => $n) {
            $before = $previous[$label] ?? null;
            $diff = $before !== null ? $n - $before : null;
            $rows[] = [
                'label' => $label, 'n' => $n,
                'part' => $total > 0 ? round($n / $total * 100, 1) : null,
                'n1' => $before, 'diff' => $diff,
                'pct' => ($before !== null && $before > 0) ? round(($n - $before) / $before * 100, 1) : null,
            ];
        }
        usort($rows, fn ($a, $b) => $b['n'] <=> $a['n']);

        return $rows;
    }

    /** @return array<int,array<string,mixed>> */
    private function buildHandicapRows(array $types, array $previousTypes, int $total, ?int $previousTotal, bool $hasPrev): array
    {
        $rows = [];
        $labels = array_unique(array_merge(array_keys($types), $hasPrev ? array_keys($previousTypes) : []));
        foreach ($labels as $label) {
            $n = (int) ($types[$label] ?? 0);
            $before = $hasPrev ? ($previousTypes[$label] ?? null) : null;
            $rows[] = [
                'label' => $label, 'n' => $n,
                'part' => $total > 0 ? round($n / $total * 100, 1) : null,
                'n1' => $before, 'diff' => $before !== null ? $n - $before : null,
            ];
        }
        usort($rows, fn ($a, $b) => $b['n'] <=> $a['n']);

        return $rows;
    }

    /** @return array<int,array<string,mixed>> */
    private function rank(array $rows, callable $label): array
    {
        $sorted = collect($rows)->sortByDesc('candidats')->values()->all();
        $total = array_sum(array_column($sorted, 'candidats'));
        $cumul = 0;
        $out = [];
        foreach ($sorted as $i => $row) {
            $cumul += $row['candidats'];
            $out[] = $row + [
                'rang' => $i + 1,
                'label' => $label($row),
                'part' => $total > 0 ? round($row['candidats'] / $total * 100, 2) : null,
                'cumul' => $total > 0 ? round($cumul / $total * 100, 1) : null,
            ];
        }

        return $out;
    }

    /** @return array<string,mixed>|null */
    private function loadSex(string $annee, string $type, array $scope): ?array
    {
        if (! Schema::hasTable('report_sex_stats')) {
            return null;
        }
        $rows = DB::table('report_sex_stats')->where('annee', $annee)->where('type_examen', $type)->get();
        if ($rows->isEmpty()) {
            return null;
        }

        $byDren = [];
        $national = null;
        foreach ($rows as $row) {
            if ((string) $row->dren === '') {
                $national = ['garcons' => (int) $row->garcons, 'filles' => (int) $row->filles];

                continue;
            }
            if ($scope['dren'] !== '' && ReportText::norm((string) $row->dren) !== ReportText::norm($scope['dren'])) {
                continue;
            }
            $total = (int) $row->garcons + (int) $row->filles;
            $byDren[] = [
                'dren' => (string) $row->dren, 'garcons' => (int) $row->garcons, 'filles' => (int) $row->filles,
                'total' => $total, 'part_filles' => $total > 0 ? round($row->filles / $total * 100, 1) : null,
            ];
        }
        usort($byDren, fn ($a, $b) => strcmp($a['dren'], $b['dren']));

        if ($scope['dren'] !== '') {
            $national = null; // un total national n'a pas de sens sur une DREN filtrée
        }
        if ($national === null && $byDren !== []) {
            $national = ['garcons' => array_sum(array_column($byDren, 'garcons')), 'filles' => array_sum(array_column($byDren, 'filles'))];
        }
        if ($national !== null) {
            $total = $national['garcons'] + $national['filles'];
            $national['total'] = $total;
            $national['part_filles'] = $total > 0 ? round($national['filles'] / $total * 100, 1) : null;
        }

        return ['national' => $national, 'by_dren' => $byDren];
    }

    /** @return array<string,mixed> */
    private function loadAnomalies(string $annee, array $scope): array
    {
        $items = $this->anomalies->detect()->where('annee', $annee);
        if ($scope['dren'] !== '') {
            $items = $items->filter(fn ($a) => ReportText::norm($a['dren']) === ReportText::norm($scope['dren']));
        }
        if ($scope['cisco'] !== '') {
            $items = $items->filter(fn ($a) => ReportText::norm($a['cisco']) === ReportText::norm($scope['cisco']));
        }
        $items = $items->values();

        return [
            'total' => $items->count(),
            'by_type' => $items->countBy('label')->sortDesc()->all(),
            'rows' => $items->all(),
        ];
    }

    /** @return array<string,int>|null année => candidats, année courante incluse */
    private function buildTrend(string $type, string $annee, int $currentCandidats): ?array
    {
        $trend = $this->previous->nationalByYear($type);
        unset($trend[$annee]);
        $trend[$annee] = $currentCandidats;
        ksort($trend);

        return count($trend) >= 2 ? $trend : null;
    }
}

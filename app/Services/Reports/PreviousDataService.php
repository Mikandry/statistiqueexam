<?php

namespace App\Services\Reports;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Données de l'année précédente (N-1) servant aux comparaisons :
 *  1. import par centre (repartition_stats_imports)  → comparaison fine, centre par centre ;
 *  2. à défaut, import par CISCO (repartition_stats_dren_imports) ;
 *  3. totaux nationaux saisis à la main (report_previous_totals), prioritaires pour le niveau national.
 */
class PreviousDataService
{
    public const LANG_COLUMNS = ['anglais' => 'Anglais', 'espagnol' => 'Espagnol', 'allemand' => 'Allemand', 'option_b' => 'Option B'];

    /** @return array<int,string> années disposant de données N-1, de la plus récente à la plus ancienne */
    public function availableYears(?string $type = null): array
    {
        $years = collect();
        foreach (['repartition_stats_imports', 'repartition_stats_dren_imports', 'report_previous_totals'] as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            $query = DB::table($table)->select('annee')->distinct();
            if ($type !== null && $type !== '' && Schema::hasColumn($table, 'type_examen')) {
                $query->where(fn ($w) => $w->where('type_examen', $type)->orWhereNull('type_examen'));
            }
            $years = $years->merge($query->pluck('annee'));
        }

        return $years->filter()->unique()->sortDesc()->values()->all();
    }

    /** Année N-1 proposée par défaut pour une année N. */
    public function suggestYear(string $annee, ?string $type = null): ?string
    {
        $wanted = ReportText::previousYear($annee);
        $available = $this->availableYears($type);
        if ($wanted !== null && in_array($wanted, $available, true)) {
            return $wanted;
        }
        foreach ($available as $year) {
            if ($year !== $annee && strcmp($year, $annee) < 0) {
                return $year;
            }
        }

        return $wanted;
    }

    /**
     * @param  array{dren?:string,cisco?:string,cc?:string}  $scope  noms (vides = pas de filtre)
     * @return array<string,mixed>
     */
    public function load(string $annee, string $type, array $scope = []): array
    {
        $out = [
            'year' => $annee,
            'level' => 'none', // centre | cisco | none
            'centres' => [],
            'loose' => [],
            'ciscos' => [],
            'drens' => [],
            'national' => $this->emptyNational(),
            'manual' => null,
        ];

        if ($annee === '') {
            return $out;
        }

        $isNational = ($scope['dren'] ?? '') === '' && ($scope['cisco'] ?? '') === '' && ($scope['cc'] ?? '') === '';

        $rows = collect();
        if (Schema::hasTable('repartition_stats_imports')) {
            $rows = DB::table('repartition_stats_imports')->where('annee', $annee)->where('type_examen', $type)->get();
        }

        $langCols = $this->langColumnsPresent();

        if ($rows->isNotEmpty()) {
            $out['level'] = 'centre';
            foreach ($rows as $row) {
                if (! $this->inScope((string) $row->dren, (string) $row->cisco, (string) $row->centre_correction, $scope)) {
                    continue;
                }
                $key = $this->centreKey((string) $row->dren, (string) $row->cisco, (string) $row->centre_correction, (string) $row->centre_ecrit);
                $item = [
                    'id' => (int) $row->id,
                    'dren' => (string) $row->dren,
                    'cisco' => (string) $row->cisco,
                    'centre_correction' => (string) $row->centre_correction,
                    'centre_ecrit' => (string) $row->centre_ecrit,
                    'candidats' => (int) $row->total_candidats,
                    'salles' => (int) $row->total_salles,
                ];
                foreach ($langCols as $column) {
                    $item[$column] = $row->{$column} !== null ? (int) $row->{$column} : null;
                }
                $out['centres'][$key] = $item;
                $out['loose'][ReportText::norm((string) $row->dren).'|'.ReportText::norm((string) $row->cisco).'|'.ReportText::norm((string) $row->centre_ecrit)][] = $key;
            }
            $this->aggregateFromCentres($out);
        } elseif (Schema::hasTable('repartition_stats_dren_imports') && ($scope['cc'] ?? '') === '') {
            $this->loadCiscoLevel($out, $annee, $type, $scope);
        }

        // Totaux saisis à la main : prioritaires au niveau national uniquement.
        if (Schema::hasTable('report_previous_totals')) {
            $manual = DB::table('report_previous_totals')->where('annee', $annee)->where('type_examen', $type)->first();
            if ($manual) {
                $out['manual'] = $manual;
                if ($isNational) {
                    $this->applyManual($out, $manual);
                }
            }
        }

        return $out;
    }

    /**
     * Ce qui est disponible pour une année N-1 (affiché dans le centre de rapports).
     *
     * @return array{centres:int,ciscos:int,manual:bool}
     */
    public function summary(string $annee, string $type): array
    {
        $centres = Schema::hasTable('repartition_stats_imports')
            ? DB::table('repartition_stats_imports')->where('annee', $annee)->where('type_examen', $type)->count() : 0;
        $ciscos = Schema::hasTable('repartition_stats_dren_imports')
            ? DB::table('repartition_stats_dren_imports')->where('annee', $annee)->where(fn ($w) => $w->where('type_examen', $type)->orWhereNull('type_examen'))->count() : 0;
        $manual = Schema::hasTable('report_previous_totals')
            && DB::table('report_previous_totals')->where('annee', $annee)->where('type_examen', $type)->exists();

        return ['centres' => $centres, 'ciscos' => $ciscos, 'manual' => $manual];
    }

    /** @return array<string,int> année => candidats (tendance pluriannuelle, hors année courante) */
    public function nationalByYear(string $type): array
    {
        $byYear = [];

        if (Schema::hasTable('repartition_stats_dren_imports')) {
            $rows = DB::table('repartition_stats_dren_imports')
                ->where(fn ($w) => $w->where('type_examen', $type)->orWhereNull('type_examen'))
                ->selectRaw('annee, SUM(total_candidats) as total')
                ->groupBy('annee')->get();
            foreach ($rows as $row) {
                $byYear[(string) $row->annee] = (int) $row->total;
            }
        }
        if (Schema::hasTable('repartition_stats_imports')) {
            $rows = DB::table('repartition_stats_imports')->where('type_examen', $type)
                ->selectRaw('annee, SUM(total_candidats) as total')->groupBy('annee')->get();
            foreach ($rows as $row) {
                $byYear[(string) $row->annee] = (int) $row->total;
            }
        }
        if (Schema::hasTable('report_previous_totals')) {
            $rows = DB::table('report_previous_totals')->where('type_examen', $type)->whereNotNull('total_candidats')->get(['annee', 'total_candidats']);
            foreach ($rows as $row) {
                $byYear[(string) $row->annee] = (int) $row->total_candidats;
            }
        }

        ksort($byYear);

        return $byYear;
    }

    public function centreKey(string $dren, string $cisco, string $cc, string $ce): string
    {
        return ReportText::norm($dren).'|'.ReportText::norm($cisco).'|'.ReportText::norm($cc).'|'.ReportText::norm($ce);
    }

    public function ciscoKey(string $dren, string $cisco): string
    {
        return ReportText::norm($dren).'|'.ReportText::norm($cisco);
    }

    /** @return array<string,mixed> */
    public function emptyNational(): array
    {
        return [
            'candidats' => null,
            'salles' => null,
            'centres_ecrit' => null,
            'centres_correction' => null,
            'handicap' => null,
            'eps_inaptes' => null,
            'langues' => ['Anglais' => null, 'Espagnol' => null, 'Allemand' => null, 'Option B' => null],
            'handicap_types' => [],
        ];
    }

    /** @return array<int,string> */
    private function langColumnsPresent(): array
    {
        if (! Schema::hasTable('repartition_stats_imports')) {
            return [];
        }

        return array_values(array_filter(
            array_keys(self::LANG_COLUMNS),
            fn (string $column) => Schema::hasColumn('repartition_stats_imports', $column)
        ));
    }

    private function inScope(string $dren, string $cisco, string $cc, array $scope): bool
    {
        if (($scope['dren'] ?? '') !== '' && ReportText::norm($dren) !== ReportText::norm($scope['dren'])) {
            return false;
        }
        if (($scope['cisco'] ?? '') !== '' && ReportText::norm($cisco) !== ReportText::norm($scope['cisco'])) {
            return false;
        }
        if (($scope['cc'] ?? '') !== '' && ReportText::norm($cc) !== ReportText::norm($scope['cc'])) {
            return false;
        }

        return true;
    }

    private function aggregateFromCentres(array &$out): void
    {
        $nationalLang = ['anglais' => null, 'espagnol' => null, 'allemand' => null, 'option_b' => null];
        $ccSet = [];
        $totalCand = 0;
        $totalSalles = 0;

        foreach ($out['centres'] as $c) {
            $ck = $this->ciscoKey($c['dren'], $c['cisco']);
            $dk = ReportText::norm($c['dren']);

            $out['ciscos'][$ck] ??= ['dren' => $c['dren'], 'cisco' => $c['cisco'], 'candidats' => 0, 'salles' => 0, 'centres_ecrit' => 0, 'cc' => []];
            $out['ciscos'][$ck]['candidats'] += $c['candidats'];
            $out['ciscos'][$ck]['salles'] += $c['salles'];
            $out['ciscos'][$ck]['centres_ecrit']++;
            $out['ciscos'][$ck]['cc'][ReportText::norm($c['centre_correction'])] = true;

            $out['drens'][$dk] ??= ['dren' => $c['dren'], 'candidats' => 0, 'salles' => 0, 'centres_ecrit' => 0, 'cc' => []];
            $out['drens'][$dk]['candidats'] += $c['candidats'];
            $out['drens'][$dk]['salles'] += $c['salles'];
            $out['drens'][$dk]['centres_ecrit']++;
            $out['drens'][$dk]['cc'][$ck.'|'.ReportText::norm($c['centre_correction'])] = true;

            $ccSet[$ck.'|'.ReportText::norm($c['centre_correction'])] = true;
            $totalCand += $c['candidats'];
            $totalSalles += $c['salles'];
            foreach (array_keys($nationalLang) as $column) {
                if (array_key_exists($column, $c) && $c[$column] !== null) {
                    $nationalLang[$column] = ($nationalLang[$column] ?? 0) + $c[$column];
                }
            }
        }

        foreach ($out['ciscos'] as $k => $v) {
            $out['ciscos'][$k]['centres_correction'] = count($v['cc']);
            unset($out['ciscos'][$k]['cc']);
        }
        foreach ($out['drens'] as $k => $v) {
            $out['drens'][$k]['centres_correction'] = count($v['cc']);
            unset($out['drens'][$k]['cc']);
        }

        $out['national']['candidats'] = $totalCand;
        $out['national']['salles'] = $totalSalles;
        $out['national']['centres_ecrit'] = count($out['centres']);
        $out['national']['centres_correction'] = count($ccSet);
        foreach (self::LANG_COLUMNS as $column => $label) {
            $out['national']['langues'][$label] = $nationalLang[$column];
        }
    }

    private function loadCiscoLevel(array &$out, string $annee, string $type, array $scope): void
    {
        $rows = DB::table('repartition_stats_dren_imports')
            ->where('annee', $annee)
            ->where(fn ($w) => $w->where('type_examen', $type)->orWhereNull('type_examen'))
            ->get();
        if ($rows->isEmpty()) {
            return;
        }

        $drenByCisco = [];
        foreach (DB::table('ciscos as cs')->leftJoin('drens as d', 'd.id', '=', 'cs.dren_id')->get(['cs.nom as cisco', 'd.nom as dren']) as $r) {
            $drenByCisco[ReportText::norm((string) $r->cisco)] ??= (string) ($r->dren ?? '');
        }

        $out['level'] = 'cisco';
        $lang = ['anglais' => 0, 'espagnol' => 0, 'allemand' => 0, 'option_b' => 0];
        $cand = 0;
        $salles = 0;
        foreach ($rows as $row) {
            $ciscoName = (string) $row->cisco;
            $drenName = $drenByCisco[ReportText::norm($ciscoName)] ?? '';
            if (! $this->inScope($drenName, $ciscoName, '', $scope)) {
                continue;
            }
            $ck = $this->ciscoKey($drenName, $ciscoName);
            $out['ciscos'][$ck] = [
                'dren' => $drenName, 'cisco' => $ciscoName,
                'candidats' => (int) $row->total_candidats, 'salles' => (int) $row->total_salles,
                'centres_ecrit' => null, 'centres_correction' => null,
            ];
            $dk = ReportText::norm($drenName);
            $out['drens'][$dk] ??= ['dren' => $drenName, 'candidats' => 0, 'salles' => 0, 'centres_ecrit' => null, 'centres_correction' => null];
            $out['drens'][$dk]['candidats'] += (int) $row->total_candidats;
            $out['drens'][$dk]['salles'] += (int) $row->total_salles;
            $cand += (int) $row->total_candidats;
            $salles += (int) $row->total_salles;
            foreach (array_keys($lang) as $column) {
                $lang[$column] += (int) ($row->{$column} ?? 0);
            }
        }

        $out['national']['candidats'] = $cand;
        $out['national']['salles'] = $salles;
        if ($type === 'BEPC') {
            foreach (self::LANG_COLUMNS as $column => $label) {
                $out['national']['langues'][$label] = $lang[$column] > 0 ? $lang[$column] : null;
            }
        }
    }

    private function applyManual(array &$out, object $manual): void
    {
        $map = [
            'total_candidats' => 'candidats',
            'total_salles' => 'salles',
            'centres_ecrit' => 'centres_ecrit',
            'centres_correction' => 'centres_correction',
            'total_handicap' => 'handicap',
            'eps_inaptes' => 'eps_inaptes',
        ];
        foreach ($map as $column => $key) {
            if ($manual->{$column} !== null) {
                $out['national'][$key] = (int) $manual->{$column};
            }
        }
        foreach (self::LANG_COLUMNS as $column => $label) {
            if ($manual->{$column} !== null) {
                $out['national']['langues'][$label] = (int) $manual->{$column};
            }
        }

        $types = is_string($manual->handicap_types ?? null) ? json_decode($manual->handicap_types, true) : null;
        if (is_array($types)) {
            foreach ($types as $label => $count) {
                if (is_numeric($count)) {
                    $out['national']['handicap_types'][ReportText::handicapLabel((string) $label)] = (int) $count;
                }
            }
            if ($manual->total_handicap === null && $out['national']['handicap_types'] !== []) {
                $out['national']['handicap'] = array_sum($out['national']['handicap_types']);
            }
        }
    }
}

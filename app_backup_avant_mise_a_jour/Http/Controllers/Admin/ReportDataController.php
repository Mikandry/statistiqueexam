<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Services\Reports\ExamReportService;
use App\Services\Reports\NameMatchingService;
use App\Services\Reports\PreviousDataService;
use App\Services\Reports\PreviousImportService;
use App\Services\Reports\ReportText;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** Données de comparaison : totaux N-1 saisis, import Excel/CSV, rapprochement des noms, statistiques par sexe. */
class ReportDataController extends Controller
{
    private const TABS = ['totaux', 'import', 'rapprochement', 'sexe'];

    public function __construct(
        private readonly PreviousDataService $previous,
        private readonly PreviousImportService $importer,
        private readonly NameMatchingService $matcher,
        private readonly ExamReportService $report,
    ) {
    }

    public function index(Request $request): View
    {
        $tab = in_array($request->query('tab'), self::TABS, true) ? (string) $request->query('tab') : 'totaux';
        $years = $this->report->years();
        $type = strtoupper((string) $request->query('type_examen', 'BEPC'));
        $type = in_array($type, ['BEPC', 'CEPE'], true) ? $type : 'BEPC';
        $annee = (string) $request->query('annee', $years[0] ?? '');
        $anneePrev = (string) $request->query('annee_prev', $this->previous->suggestYear($annee, $type) ?? '');

        $data = [
            'tab' => $tab,
            'years' => $years,
            'type' => $type,
            'annee' => $annee,
            'anneePrev' => $anneePrev,
            'defaultPrev' => ReportText::previousYear($annee) ?? '',
            'totals' => DB::table('report_previous_totals')->orderByDesc('annee')->orderBy('type_examen')->get(),
            'imports' => DB::table('repartition_stats_imports')
                ->selectRaw('annee, type_examen, COUNT(*) as centres, SUM(total_salles) as salles, SUM(total_candidats) as candidats')
                ->groupBy('annee', 'type_examen')->orderByDesc('annee')->get(),
            'ciscoImports' => DB::table('repartition_stats_dren_imports')
                ->selectRaw('annee, type_examen, COUNT(*) as ciscos, SUM(total_candidats) as candidats')
                ->groupBy('annee', 'type_examen')->orderByDesc('annee')->get(),
            'sexRows' => DB::table('report_sex_stats')->orderByDesc('annee')->orderBy('type_examen')->orderBy('dren')->get(),
            'drens' => DB::table('drens')->orderBy('nom')->pluck('nom')->all(),
        ];

        if ($tab === 'rapprochement' && $annee !== '' && $anneePrev !== '') {
            @set_time_limit(180);
            $centres = $this->matcher->centreIssues($annee, $type, $anneePrev);
            $data['structure'] = $this->matcher->structureIssues($anneePrev, $type);
            $data['centreIssues'] = array_slice($centres, 0, 150);
            $data['centreIssuesTotal'] = count($centres);
            $data['autoThreshold'] = NameMatchingService::AUTO_THRESHOLD;
        }

        return view('reports.previous', $data);
    }

    // ------------------------------------------------------- totaux manuels

    public function storeTotals(Request $request): RedirectResponse
    {
        $int = ['nullable', 'integer', 'min:0', 'max:10000000'];
        $v = $request->validate([
            'annee' => ['required', 'string', 'max:9'],
            'type_examen' => ['required', 'in:BEPC,CEPE'],
            'total_candidats' => $int, 'total_salles' => $int, 'centres_correction' => $int, 'centres_ecrit' => $int,
            'total_handicap' => $int, 'eps_inaptes' => $int,
            'anglais' => $int, 'espagnol' => $int, 'allemand' => $int, 'option_b' => $int,
            'handicap_label' => ['nullable', 'array'], 'handicap_label.*' => ['nullable', 'string', 'max:120'],
            'handicap_count' => ['nullable', 'array'], 'handicap_count.*' => ['nullable', 'integer', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $types = [];
        foreach ((array) ($v['handicap_label'] ?? []) as $i => $label) {
            $count = $v['handicap_count'][$i] ?? null;
            if (trim((string) $label) !== '' && $count !== null && $count !== '') {
                $name = ReportText::handicapLabel((string) $label);
                $types[$name] = ($types[$name] ?? 0) + (int) $count;
            }
        }

        $payload = [
            'total_candidats' => $this->nullableInt($v['total_candidats'] ?? null),
            'total_salles' => $this->nullableInt($v['total_salles'] ?? null),
            'centres_correction' => $this->nullableInt($v['centres_correction'] ?? null),
            'centres_ecrit' => $this->nullableInt($v['centres_ecrit'] ?? null),
            'total_handicap' => $this->nullableInt($v['total_handicap'] ?? null),
            'eps_inaptes' => $this->nullableInt($v['eps_inaptes'] ?? null),
            'anglais' => $this->nullableInt($v['anglais'] ?? null),
            'espagnol' => $this->nullableInt($v['espagnol'] ?? null),
            'allemand' => $this->nullableInt($v['allemand'] ?? null),
            'option_b' => $this->nullableInt($v['option_b'] ?? null),
            'handicap_types' => $types === [] ? null : json_encode($types, JSON_UNESCAPED_UNICODE),
            'notes' => $v['notes'] ?? null,
            'updated_at' => now(),
        ];

        $where = ['annee' => trim($v['annee']), 'type_examen' => $v['type_examen']];
        if (DB::table('report_previous_totals')->where($where)->exists()) {
            DB::table('report_previous_totals')->where($where)->update($payload);
        } else {
            DB::table('report_previous_totals')->insert($where + $payload + ['created_at' => now()]);
        }
        AuditLog::record($request, 'report_totaux_n1', $where);

        return redirect()->route('reports.previous.index', ['tab' => 'totaux', 'annee_prev' => $where['annee'], 'type_examen' => $where['type_examen']])
            ->with('status', 'Totaux '.$where['annee'].' ('.$where['type_examen'].') enregistrés.');
    }

    public function destroyTotals(Request $request, int $id): RedirectResponse
    {
        DB::table('report_previous_totals')->where('id', $id)->delete();
        AuditLog::record($request, 'report_totaux_n1_suppression', ['id' => $id]);

        return back()->with('status', 'Totaux supprimés.');
    }

    // ----------------------------------------------------------- import fichier

    public function uploadImport(Request $request): RedirectResponse
    {
        $v = $request->validate([
            'file' => ['required', 'file', 'max:20480', 'mimes:xlsx,xls,ods,csv,txt'],
            'annee' => ['required', 'string', 'max:9'],
            'type_examen' => ['required', 'in:BEPC,CEPE'],
        ], ['file.mimes' => 'Format accepté : Excel (.xlsx, .xls, .ods) ou CSV.']);

        $token = Str::random(32);
        $ext = strtolower($request->file('file')->getClientOriginalExtension() ?: 'xlsx');
        Storage::disk('local')->putFileAs('report-imports', $request->file('file'), $token.'.'.$ext);

        return redirect()->route('reports.previous.import.preview', ['token' => $token, 'annee' => trim($v['annee']), 'type_examen' => $v['type_examen']]);
    }

    public function previewImport(Request $request, string $token): View|RedirectResponse
    {
        $file = $this->tempFile($token);
        if ($file === null) {
            return redirect()->route('reports.previous.index', ['tab' => 'import'])->withErrors(['file' => 'Fichier introuvable ou expiré : recommencez l\'envoi.']);
        }

        try {
            $parsed = $this->importer->read($file['path'], 'import.'.$file['ext']);
        } catch (\Throwable $e) {
            return redirect()->route('reports.previous.index', ['tab' => 'import'])->withErrors(['file' => 'Lecture impossible : '.$e->getMessage()]);
        }

        // Correspondance modifiée à la main dans l'aperçu.
        $mapping = $parsed['mapping'];
        if ($request->has('mapping')) {
            $mapping = [];
            foreach (array_keys(PreviousImportService::ROLES) as $role) {
                $value = $request->query('mapping')[$role] ?? '';
                $mapping[$role] = ($value === '' || $value === null) ? null : (int) $value;
            }
        }
        $headerRow = $request->has('header_row') ? max(0, (int) $request->query('header_row')) : $parsed['header_row'];

        $extract = $this->importer->extract($parsed['rows'], $headerRow, $mapping);

        return view('reports.import-preview', [
            'token' => $token,
            'annee' => (string) $request->query('annee', ''),
            'type' => (string) $request->query('type_examen', 'BEPC'),
            'headers' => $parsed['rows'][$headerRow] ?? [],
            'sheet' => $parsed['sheet'],
            'headerRow' => $headerRow,
            'mapping' => $mapping,
            'roles' => PreviousImportService::ROLES,
            'sample' => array_slice($extract['valid'], 0, 12),
            'validCount' => count($extract['valid']),
            'rowErrors' => array_slice($extract['errors'], 0, 40),
            'errorCount' => count($extract['errors']),
            'merged' => $extract['merged'],
            'candidats' => array_sum(array_column($extract['valid'], 'total_candidats')),
            'salles' => array_sum(array_column($extract['valid'], 'total_salles')),
            'hasLangs' => collect(['anglais', 'espagnol', 'allemand', 'option_b'])->contains(fn ($l) => ($mapping[$l] ?? null) !== null),
        ]);
    }

    public function confirmImport(Request $request, string $token): RedirectResponse
    {
        $v = $request->validate([
            'annee' => ['required', 'string', 'max:9'],
            'type_examen' => ['required', 'in:BEPC,CEPE'],
            'header_row' => ['required', 'integer', 'min:0'],
            'mapping' => ['required', 'array'],
        ]);

        $file = $this->tempFile($token);
        if ($file === null) {
            return redirect()->route('reports.previous.index', ['tab' => 'import'])->withErrors(['file' => 'Fichier introuvable ou expiré : recommencez l\'envoi.']);
        }

        @set_time_limit(300);
        $parsed = $this->importer->read($file['path'], 'import.'.$file['ext']);
        $mapping = [];
        foreach (array_keys(PreviousImportService::ROLES) as $role) {
            $value = $v['mapping'][$role] ?? '';
            $mapping[$role] = ($value === '' || $value === null) ? null : (int) $value;
        }
        foreach (['dren', 'cisco', 'centre_ecrit', 'total_candidats'] as $required) {
            if ($mapping[$required] === null) {
                return back()->withErrors(['mapping' => 'Colonne obligatoire non associée : '.PreviousImportService::ROLES[$required].'.']);
            }
        }

        $extract = $this->importer->extract($parsed['rows'], (int) $v['header_row'], $mapping);
        if ($extract['valid'] === []) {
            return back()->withErrors(['mapping' => 'Aucune ligne valide à importer : vérifiez les colonnes.']);
        }

        $annee = trim($v['annee']);
        $result = $this->importer->apply($annee, $v['type_examen'], $extract['valid'], $request->boolean('with_langs'));
        Storage::disk('local')->delete('report-imports/'.$token.'.'.$file['ext']);

        AuditLog::record($request, 'report_import_n1', ['annee' => $annee, 'type' => $v['type_examen']] + $result + ['rejetees' => count($extract['errors'])]);

        return redirect()->route('reports.previous.index', ['tab' => 'rapprochement', 'annee_prev' => $annee, 'type_examen' => $v['type_examen']])
            ->with('status', "Import terminé : {$result['created']} centre(s) créé(s), {$result['updated']} mis à jour, ".count($extract['errors']).' ligne(s) ignorée(s). Vérifiez maintenant les noms ci-dessous.');
    }

    public function destroyImport(Request $request): RedirectResponse
    {
        $v = $request->validate(['annee' => ['required', 'string', 'max:9'], 'type_examen' => ['required', 'in:BEPC,CEPE']]);
        $deleted = DB::table('repartition_stats_imports')->where('annee', $v['annee'])->where('type_examen', $v['type_examen'])->delete();
        AuditLog::record($request, 'report_import_n1_suppression', $v + ['lignes' => $deleted]);

        return back()->with('status', "Import {$v['annee']} ({$v['type_examen']}) supprimé : {$deleted} ligne(s).");
    }

    public function template()
    {
        $path = $this->importer->templateXlsx();

        return response()->download($path, 'modele-import-session-precedente.xlsx')->deleteFileAfterSend(true);
    }

    // ------------------------------------------------------------ rapprochement

    public function applyMatch(Request $request): RedirectResponse
    {
        $v = $request->validate([
            'action' => ['required', 'in:dren,cisco,centre,auto'],
            'annee' => ['required', 'string', 'max:9'],
            'annee_prev' => ['required', 'string', 'max:9'],
            'type_examen' => ['required', 'in:BEPC,CEPE'],
            'from' => ['nullable', 'string', 'max:255'],
            'to' => ['nullable', 'string', 'max:255'],
            'dren' => ['nullable', 'string', 'max:255'],
            'row_id' => ['nullable', 'integer'],
            'centre_id' => ['nullable', 'integer'],
        ]);

        $message = 'Aucune correction appliquée.';
        switch ($v['action']) {
            case 'dren':
                $n = $this->matcher->renameDren($v['annee_prev'], (string) $v['from'], (string) $v['to']);
                $message = "DREN corrigée sur {$n} ligne(s).";
                break;
            case 'cisco':
                $n = $this->matcher->renameCisco($v['annee_prev'], (string) $v['dren'], (string) $v['from'], (string) $v['to']);
                $message = "CISCO corrigée sur {$n} ligne(s).";
                break;
            case 'centre':
                $ok = $this->matcher->matchCentre((int) $v['row_id'], (int) $v['centre_id']);
                $message = $ok ? 'Centre rapproché : il sera comparé cette année.' : 'Correction impossible (ligne ou centre introuvable).';
                break;
            default:
                $threshold = max(50, min(100, (float) $request->input('threshold', NameMatchingService::AUTO_THRESHOLD)));
                $done = $this->matcher->autoApply($v['annee'], $v['type_examen'], $v['annee_prev'], $threshold);
                $message = "Corrections automatiques : {$done['drens']} DREN, {$done['ciscos']} CISCO, {$done['centres']} centre(s).";
        }
        AuditLog::record($request, 'report_rapprochement_noms', ['action' => $v['action'], 'annee_prev' => $v['annee_prev'], 'resultat' => $message]);

        return redirect()->route('reports.previous.index', ['tab' => 'rapprochement', 'annee' => $v['annee'], 'annee_prev' => $v['annee_prev'], 'type_examen' => $v['type_examen']])
            ->with('status', $message);
    }

    // --------------------------------------------------------------------- sexe

    public function storeSex(Request $request): RedirectResponse
    {
        $v = $request->validate([
            'annee' => ['required', 'string', 'max:9'],
            'type_examen' => ['required', 'in:BEPC,CEPE'],
            'dren' => ['nullable', 'string', 'max:160'],
            'garcons' => ['nullable', 'integer', 'min:0'],
            'filles' => ['nullable', 'integer', 'min:0'],
            'bulk' => ['nullable', 'string', 'max:20000'],
        ]);

        $lines = [];
        if (trim((string) ($v['bulk'] ?? '')) !== '') {
            // Collage depuis Excel : « DREN ; garçons ; filles » (séparateur ; , ou tabulation).
            $known = [];
            foreach (DB::table('drens')->pluck('nom') as $nom) {
                $known[ReportText::norm((string) $nom)] = (string) $nom;
            }
            foreach (preg_split('/\r\n|\r|\n/', (string) $v['bulk']) ?: [] as $raw) {
                $parts = preg_split('/[;\t]|,(?=\s*\d)/', $raw) ?: [];
                if (count($parts) < 3) {
                    continue;
                }
                $garcons = ReportText::int($parts[count($parts) - 2]);
                $filles = ReportText::int($parts[count($parts) - 1]);
                $name = trim(implode(' ', array_slice($parts, 0, count($parts) - 2)));
                if ($garcons === null || $filles === null || ($name === '' && ! preg_match('/^(national|total)?$/i', $name))) {
                    continue;
                }
                $isNational = $name === '' || preg_match('/^(national|total|madagascar)$/i', $name) === 1;
                $lines[] = [$isNational ? '' : ($known[ReportText::norm($name)] ?? $name), $garcons, $filles];
            }
        } else {
            $lines[] = [trim((string) ($v['dren'] ?? '')), (int) ($v['garcons'] ?? 0), (int) ($v['filles'] ?? 0)];
        }

        foreach ($lines as [$dren, $garcons, $filles]) {
            $where = ['annee' => trim($v['annee']), 'type_examen' => $v['type_examen'], 'dren' => $dren];
            $payload = ['garcons' => $garcons, 'filles' => $filles, 'updated_at' => now()];
            if (DB::table('report_sex_stats')->where($where)->exists()) {
                DB::table('report_sex_stats')->where($where)->update($payload);
            } else {
                DB::table('report_sex_stats')->insert($where + $payload + ['created_at' => now()]);
            }
        }
        AuditLog::record($request, 'report_sexe', ['annee' => $v['annee'], 'type' => $v['type_examen'], 'lignes' => count($lines)]);

        return redirect()->route('reports.previous.index', ['tab' => 'sexe', 'annee' => $v['annee'], 'type_examen' => $v['type_examen']])
            ->with('status', count($lines).' ligne(s) enregistrée(s).');
    }

    public function destroySex(int $id): RedirectResponse
    {
        DB::table('report_sex_stats')->where('id', $id)->delete();

        return back()->with('status', 'Ligne supprimée.');
    }

    // ----------------------------------------------------------------- privé

    /** @return array{path:string,ext:string}|null */
    private function tempFile(string $token): ?array
    {
        if (preg_match('/^[A-Za-z0-9]{32}$/', $token) !== 1) {
            return null;
        }
        foreach (['xlsx', 'xls', 'ods', 'csv', 'txt'] as $ext) {
            $relative = 'report-imports/'.$token.'.'.$ext;
            if (Storage::disk('local')->exists($relative)) {
                return ['path' => Storage::disk('local')->path($relative), 'ext' => $ext];
            }
        }

        return null;
    }

    private function nullableInt(mixed $value): ?int
    {
        return ($value === null || $value === '') ? null : (int) $value;
    }
}

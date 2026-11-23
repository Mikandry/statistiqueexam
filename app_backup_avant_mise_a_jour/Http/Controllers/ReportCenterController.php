<?php

namespace App\Http\Controllers;

use App\Models\ReportTemplate;
use App\Services\Reports\ExamReportService;
use App\Services\Reports\PreviousDataService;
use App\Services\Reports\ReportCatalog;
use App\Services\Reports\ReportDocumentBuilder;
use App\Services\Reports\Renderers\CsvRenderer;
use App\Services\Reports\Renderers\DocxRenderer;
use App\Services\Reports\Renderers\XlsxRenderer;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** Centre des rapports : toutes les sorties (PDF, Word, Excel, CSV, aperçu) et le tableau de bord interactif au même endroit. */
class ReportCenterController extends Controller
{
    public function __construct(
        private readonly ExamReportService $service,
        private readonly PreviousDataService $previous,
        private readonly ReportDocumentBuilder $builder,
    ) {
    }

    public function index(Request $request): View
    {
        $filters = $this->service->filtersFrom($request->query());
        $type = $filters['type_examen'];

        return view('reports.index', [
            'filters' => $filters,
            'query' => $this->queryFrom($request, $filters),
            'years' => $this->service->years(),
            'prevYears' => $this->previous->availableYears($type),
            'prevInfo' => $filters['annee_prev'] !== '' ? $this->previous->summary($filters['annee_prev'], $type) : null,
            'outputs' => ReportCatalog::OUTPUTS,
            'formats' => ReportCatalog::FORMATS,
            'templates' => ReportTemplate::query()->orderBy('name')->get(),
            'geo' => $this->geoOptions(),
            'noPrev' => $request->query('annee_prev') === 'none',
        ]);
    }

    public function generate(Request $request, string $output, string $format)
    {
        $isCustom = $output === 'custom';
        if (! $isCustom && ! isset(ReportCatalog::OUTPUTS[$output])) {
            abort(404);
        }
        if (! isset(ReportCatalog::FORMATS[$format])) {
            abort(404);
        }
        if (! $isCustom && ! in_array($format, ReportCatalog::OUTPUTS[$output]['formats'], true)) {
            abort(404);
        }

        @set_time_limit(300);
        @ini_set('memory_limit', '768M');

        $filters = $this->service->filtersFrom($request->query());
        if ($filters['annee'] === '') {
            return redirect()->route('reports.index')->withErrors(['annee' => 'Aucune donnée saisie : générez le rapport après la saisie.']);
        }

        if ($isCustom) {
            $template = $request->filled('template') ? ReportTemplate::query()->find((int) $request->query('template')) : null;
            $config = ReportCatalog::sanitizeConfig($template ? (array) $template->config : $request->query());
            $title = trim((string) $config['title']) !== '' ? $config['title'] : ($template->name ?? 'Rapport personnalisé');
        } else {
            $config = ReportCatalog::configForOutput($output);
            $title = ReportCatalog::OUTPUTS[$output]['title'];
        }

        $data = $this->service->build($filters);
        $doc = $this->builder->build($data, $config, $title);
        $base = Str::slug($title).'-'.strtolower($filters['type_examen']).'-'.Str::slug($filters['annee']);

        switch ($format) {
            case 'pdf':
                return Pdf::loadView('reports.document', ['doc' => $doc, 'pdf' => true])
                    ->setPaper('a4', 'landscape')
                    ->setOption(['isHtml5ParserEnabled' => true])
                    ->download($base.'.pdf');

            case 'docx':
                $path = (new DocxRenderer())->render($doc);

                return response()->download($path, $base.'.docx')->deleteFileAfterSend(true);

            case 'xlsx':
                $path = (new XlsxRenderer())->render($doc);

                return response()->download($path, $base.'.xlsx')->deleteFileAfterSend(true);

            case 'csv':
                $wanted = $request->query('table') ?: (ReportCatalog::OUTPUTS[$output]['csv_table'] ?? null);
                $result = (new CsvRenderer())->render($doc, $wanted ? (string) $wanted : null);
                if ($result === null) {
                    return redirect()->route('reports.index', $request->query())->withErrors(['csv' => 'Aucun tableau à exporter pour ces filtres.']);
                }

                return response($result[0], 200, [
                    'Content-Type' => 'text/csv; charset=UTF-8',
                    'Content-Disposition' => 'attachment; filename="'.$base.'-'.$result[1].'.csv"',
                ]);

            default:
                $downloads = [];
                $allowed = $isCustom ? ['pdf', 'docx', 'xlsx'] : array_values(array_diff(ReportCatalog::OUTPUTS[$output]['formats'], ['html']));
                foreach ($allowed as $f) {
                    $downloads[ReportCatalog::FORMATS[$f]] = route('reports.generate', ['output' => $output, 'format' => $f] + $request->query());
                }

                return view('reports.document', [
                    'doc' => $doc,
                    'pdf' => false,
                    'toolbar' => ['back' => route('reports.index', $request->only(['annee', 'type_examen', 'annee_prev', 'dren_id', 'cisco_id', 'cc_id'])), 'downloads' => $downloads],
                ]);
        }
    }

    public function configure(Request $request): View
    {
        $filters = $this->service->filtersFrom($request->query());
        $template = $request->filled('template') ? ReportTemplate::query()->find((int) $request->query('template')) : null;
        $config = ReportCatalog::sanitizeConfig($template ? (array) $template->config : ($request->query('sections') ? $request->query() : ReportCatalog::configForOutput('general')));

        return view('reports.configure', [
            'filters' => $filters,
            'query' => $this->queryFrom($request, $filters),
            'years' => $this->service->years(),
            'prevYears' => $this->previous->availableYears($filters['type_examen']),
            'config' => $config,
            'sections' => ReportCatalog::SECTIONS,
            'chartChoices' => ReportCatalog::CHART_CHOICES,
            'templates' => ReportTemplate::query()->orderBy('name')->get(),
            'template' => $template,
            'geo' => $this->geoOptions(),
        ]);
    }

    public function storeTemplate(Request $request): RedirectResponse
    {
        $validated = $request->validate(['name' => ['required', 'string', 'max:160']]);
        $config = ReportCatalog::sanitizeConfig($request->all());

        $template = ReportTemplate::query()->create([
            'name' => trim($validated['name']),
            'user_id' => $request->user()?->id,
            'config' => $config,
        ]);

        return redirect()->route('reports.configure', ['template' => $template->id] + $request->only(['annee', 'type_examen', 'annee_prev', 'dren_id', 'cisco_id', 'cc_id']))
            ->with('status', 'Modèle « '.$template->name.' » enregistré.');
    }

    public function destroyTemplate(ReportTemplate $template): RedirectResponse
    {
        $name = $template->name;
        $template->delete();

        return redirect()->route('reports.configure')->with('status', 'Modèle « '.$name.' » supprimé.');
    }

    public function dashboard(Request $request): View
    {
        $filters = $this->service->filtersFrom($request->query());

        return view('reports.dashboard', [
            'payload' => $this->dashboardPayload($filters),
            'offline' => false,
            'query' => $this->queryFrom($request, $filters),
            'years' => $this->service->years(),
            'prevYears' => $this->previous->availableYears($filters['type_examen']),
            'filters' => $filters,
        ]);
    }

    public function dashboardOffline(Request $request)
    {
        $filters = $this->service->filtersFrom($request->query());
        if ($filters['annee'] === '') {
            return redirect()->route('reports.index')->withErrors(['annee' => 'Aucune donnée saisie.']);
        }
        @ini_set('memory_limit', '768M');

        $html = view('reports.dashboard', [
            'payload' => $this->dashboardPayload($filters),
            'offline' => true,
            'query' => [],
            'years' => [],
            'prevYears' => [],
            'filters' => $filters,
        ])->render();

        $name = 'tableau-de-bord-'.strtolower($filters['type_examen']).'-'.Str::slug($filters['annee']).'.html';

        return response($html, 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
        ]);
    }

    // ---------------------------------------------------------------- helpers

    /** Données compactes embarquées dans le tableau de bord (ligne = un centre d'écrit). */
    private function dashboardPayload(array $f): array
    {
        $data = $this->service->build($f);

        $centres = array_map(fn ($c) => [
            'd' => $c['dren'], 'c' => $c['cisco'], 'cc' => $c['centre_correction'], 'e' => $c['centre_ecrit'],
            'n' => $c['candidats'], 's' => $c['salles'], 'h' => (int) $c['handicap'], 'x' => (int) $c['eps'],
            'pn' => $c['prev_candidats'], 'ps' => $c['prev_salles'],
            'l' => (object) $c['langues'], 'ht' => (object) $c['handicap_types'], 'pg' => (object) ($c['programmes'] ?? []), 'cg' => (object) ($c['categories'] ?? []),
        ], $data['by_centre']);

        $prevDren = [];
        foreach ($data['by_dren'] as $r) {
            $prevDren[$r['dren']] = ['n' => $r['prev_candidats'], 's' => $r['prev_salles']];
        }
        $prevCisco = [];
        foreach ($data['by_cisco'] as $r) {
            $prevCisco[$r['dren'].'|'.$r['cisco']] = ['n' => $r['prev_candidats'], 's' => $r['prev_salles']];
        }

        return [
            'meta' => [
                'annee' => $data['annee'], 'annee_prev' => $data['annee_prev'], 'type' => $data['type'],
                'generated' => $data['generated_at'], 'scope' => $data['scope']['label'],
                'has_prev' => $data['has_previous'], 'prev_level' => $data['previous_level'],
                'registered' => $data['registered']['registered'],
            ],
            'programmes' => (object) (new \App\Services\BepcInscriptionConfig())->get()['programmes'],
            'cats' => array_values(array_map(
                fn ($cat) => ['code' => $cat['code'], 'programme' => $cat['programme'], 'option' => $cat['option'], 'langue' => $cat['langue'], 'label' => $cat['label']],
                (new \App\Services\BepcInscriptionConfig())->byCode()
            )),
            'national' => $data['national'],
            'previous' => $data['previous_national'],
            'centres' => $centres,
            'prev_dren' => (object) $prevDren,
            'prev_cisco' => (object) $prevCisco,
            'sex' => $data['sex'],
            'trend' => $data['trend'] === null ? null : (object) $data['trend'],
            'anomalies' => ['total' => $data['anomalies']['total'], 'by_type' => (object) $data['anomalies']['by_type']],
        ];
    }

    /** Paramètres à propager dans tous les liens (filtres non vides). */
    private function queryFrom(Request $request, array $filters): array
    {
        $query = [
            'annee' => $filters['annee'],
            'type_examen' => $filters['type_examen'],
            'annee_prev' => $request->query('annee_prev') === 'none' ? 'none' : $filters['annee_prev'],
            'dren_id' => $filters['dren_id'] ?: null,
            'cisco_id' => $filters['cisco_id'] ?: null,
            'cc_id' => $filters['cc_id'] ?: null,
        ];

        return array_filter($query, fn ($v) => $v !== null && $v !== '');
    }

    /** @return array{drens:array,ciscos:array,ccs:array} */
    private function geoOptions(): array
    {
        return [
            'drens' => DB::table('drens')->orderBy('nom')->get(['id', 'nom'])->map(fn ($r) => ['id' => (int) $r->id, 'nom' => (string) $r->nom])->all(),
            'ciscos' => DB::table('ciscos')->orderBy('nom')->get(['id', 'dren_id', 'nom'])->map(fn ($r) => ['id' => (int) $r->id, 'dren_id' => (int) $r->dren_id, 'nom' => (string) $r->nom])->all(),
            'ccs' => DB::table('centre_corrections')->orderBy('nom')->get(['id', 'cisco_id', 'nom'])->map(fn ($r) => ['id' => (int) $r->id, 'cisco_id' => (int) $r->cisco_id, 'nom' => (string) $r->nom])->all(),
        ];
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CentreCorrection;
use App\Models\CentreEcrit;
use App\Models\Cisco;
use App\Models\Dren;
use App\Models\GlobalSetting;
use App\Models\AuditLog;
use App\Models\CorrectionRequest;
use App\Models\RepartitionSalle;
use App\Services\StatCorrectionService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use InvalidArgumentException;

class StatisticController extends Controller
{
    private const PER_PAGE = 25;

    public function __construct(private readonly StatCorrectionService $corrections)
    {
    }

    public function index(Request $request): View
    {
        $filters = [
            'annee' => (string) $request->query('annee', ''),
            'type_examen' => strtoupper((string) $request->query('type_examen', 'ALL')),
            'dren_id' => (int) $request->integer('dren_id', 0),
            'cisco_id' => (int) $request->integer('cisco_id', 0),
            'centre_correction_id' => (int) $request->integer('centre_correction_id', 0),
            'centre_ecrit_id' => (int) $request->integer('centre_ecrit_id', 0),
            'centre_search' => trim((string) $request->query('centre_search', '')),
            'axe' => trim((string) $request->query('axe', '')),
            'point' => trim((string) $request->query('point', '')),
        ];

        if (! in_array($filters['type_examen'], ['ALL', 'BEPC', 'CEPE'], true)) {
            $filters['type_examen'] = 'ALL';
        }

        // Une ligne par centre et par année (et non plus une ligne par salle) : la liste reste courte
        // même avec des milliers de centres. Les salles se déplient à la demande.
        $groups = $this->filteredStats($filters)
            ->select(
                'centre_ecrit_id',
                'annee',
                DB::raw('COUNT(*) as lignes'),
                DB::raw('COUNT(DISTINCT numero_salle) as salles'),
                DB::raw('COALESCE(SUM(effectif), 0) as total_candidats'),
                DB::raw('MAX(saisi_par) as saisi_par'),
                DB::raw('MAX(axe_dispatching) as axe'),
                DB::raw('MAX(point_largage) as point'),
                DB::raw('COUNT(DISTINCT point_largage) as nb_points'),
                DB::raw('COUNT(DISTINCT axe_dispatching) as nb_axes'),
                DB::raw("MAX(CASE WHEN langue = 'TOTAL' THEN 1 ELSE 0 END) as is_cepe")
            )
            ->groupBy('centre_ecrit_id', 'annee')
            ->orderByDesc('annee')
            ->orderBy('centre_ecrit_id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $centreIds = $groups->getCollection()->pluck('centre_ecrit_id')->unique()->values();
        $centres = CentreEcrit::query()
            ->with('centreCorrection.cisco.dren')
            ->whereIn('id', $centreIds)
            ->get()
            ->keyBy('id');

        // Salles des centres de la page uniquement (une seule requête).
        $sallesByGroup = $centreIds->isEmpty()
            ? collect()
            : $this->applyTypeFilter(
                RepartitionSalle::query()
                    ->whereIn('centre_ecrit_id', $centreIds)
                    ->whereIn('annee', $groups->getCollection()->pluck('annee')->unique()->values()),
                $filters['type_examen']
            )
                ->orderBy('langue')
                ->orderBy('numero_salle')
                ->get()
                ->groupBy(fn (RepartitionSalle $row) => $row->centre_ecrit_id.'|'.$row->annee);

        // Centres/années ayant un détail par programme (PS / PE) : le total d'une salle ne doit plus être modifié seul.
        $withCategories = $centreIds->isEmpty() ? [] : DB::table('repartition_salle_categories')
            ->whereIn('centre_ecrit_id', $centreIds)
            ->select('centre_ecrit_id', 'annee')->distinct()->get()
            ->mapWithKeys(fn ($r) => [$r->centre_ecrit_id.'|'.$r->annee => true])->all();

        $annees = RepartitionSalle::query()
            ->select('annee')
            ->distinct()
            ->orderByDesc('annee')
            ->pluck('annee');
        $drens = Dren::query()->orderBy('nom')->get(['id', 'nom']);
        $ciscos = Cisco::query()
            ->with('dren')
            ->orderBy('nom')
            ->get(['id', 'dren_id', 'nom']);
        $centresCorrection = CentreCorrection::query()
            ->with('cisco.dren')
            ->when($filters['type_examen'] !== 'ALL', fn ($query) => $query->where('type_examen', $filters['type_examen']))
            ->orderBy('nom')
            ->get(['id', 'cisco_id', 'nom', 'type_examen']);

        $setting = GlobalSetting::query()->first();

        return view('admin.statistics.index', [
            'groups' => $groups,
            'centres' => $centres,
            'sallesByGroup' => $sallesByGroup,
            'withCategories' => $withCategories,
            'filters' => $filters,
            'annees' => $annees,
            'drens' => $drens,
            'ciscos' => $ciscos,
            'centresCorrection' => $centresCorrection,
            'globalSetting' => $setting,
            'axeOptions' => $this->parseList((string) ($setting->dispatching_axes ?? '')),
            'pointOptions' => $this->parseList((string) ($setting->dispatching_drop_points ?? '')),
            'pendingCorrections' => CorrectionRequest::query()->where('status', CorrectionRequest::STATUS_PENDING)->count(),
            'autoOpen' => $filters['centre_ecrit_id'] > 0 || $groups->count() === 1,
        ]);
    }

    public function updateGeneralSettings(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'bepc_copy_margin_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'subject_soubique_ge_capacity' => ['required', 'integer', 'min:1', 'max:100'],
            'subject_soubique_subject_capacity' => ['required', 'integer', 'min:1', 'max:100'],
            'sord_sheet_page_capacity' => ['required', 'integer', 'min:1', 'max:200'],
            'cepe_pages_francais' => ['required', 'integer', 'min:0', 'max:50'],
            'cepe_pages_connaissances_usuelles' => ['required', 'integer', 'min:0', 'max:50'],
            'cepe_pages_geographie' => ['required', 'integer', 'min:0', 'max:50'],
            'cepe_pages_malagasy' => ['required', 'integer', 'min:0', 'max:50'],
            'cepe_pages_operation' => ['required', 'integer', 'min:0', 'max:50'],
            'cepe_pages_probleme' => ['required', 'integer', 'min:0', 'max:50'],
            'cepe_pages_tffmom' => ['required', 'integer', 'min:0', 'max:50'],
            'bepc_pages_malagasy' => ['required', 'integer', 'min:0', 'max:50'],
            'bepc_pages_svt' => ['required', 'integer', 'min:0', 'max:50'],
            'bepc_pages_francais' => ['required', 'integer', 'min:0', 'max:50'],
            'bepc_pages_anglais' => ['required', 'integer', 'min:0', 'max:50'],
            'bepc_pages_esp' => ['required', 'integer', 'min:0', 'max:50'],
            'bepc_pages_pc' => ['required', 'integer', 'min:0', 'max:50'],
            'bepc_pages_math' => ['required', 'integer', 'min:0', 'max:50'],
            'bepc_pages_hg' => ['required', 'integer', 'min:0', 'max:50'],
            'bepc_pages_all' => ['required', 'integer', 'min:0', 'max:50'],
            'bepc_print_order' => ['nullable', 'string', 'max:1000'],
            'cepe_print_order' => ['nullable', 'string', 'max:1000'],
            'dispatching_axes' => ['nullable', 'string', 'max:5000'],
            'dispatching_drop_points' => ['nullable', 'string', 'max:5000'],
        ]);

        $setting = GlobalSetting::query()->first();

        if (! $setting) {
            GlobalSetting::query()->create($validated);
        } else {
            $setting->update($validated);
        }

        return back()->with('status', 'Paramètres généraux mis à jour.');
    }

    public function update(Request $request, RepartitionSalle $stat): RedirectResponse
    {
        $validated = $request->validate([
            'effectif' => ['required', 'integer', 'min:0', 'max:1000'],
        ]);

        $this->corrections->updateEffectif($request, $stat, (int) $validated['effectif']);

        return back()->with('status', 'Effectif modifié. Salle/année/langue verrouillées.');
    }

    public function updateBulk(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'centre_ecrit_id' => ['required', 'integer', 'exists:centre_ecrits,id'],
            'rows' => ['required', 'array', 'min:1'],
            'rows.*.effectif' => ['required', 'integer', 'min:0', 'max:1000'],
        ]);

        $centreEcritId = (int) $validated['centre_ecrit_id'];
        $rowIds = collect($validated['rows'])->keys()->map(fn ($id) => (int) $id)->values();

        $stats = RepartitionSalle::query()
            ->where('centre_ecrit_id', $centreEcritId)
            ->whereIn('id', $rowIds)
            ->get()
            ->keyBy('id');

        if ($stats->count() !== $rowIds->count()) {
            return back()->withErrors(['stat' => 'Certaines lignes ne correspondent pas au centre sélectionné.']);
        }

        $changes = [];
        DB::transaction(function () use ($validated, $stats, &$changes) {
            foreach ($validated['rows'] as $id => $row) {
                $stat = $stats->get((int) $id);
                $new = (int) $row['effectif'];
                if ($stat && (int) $stat->effectif !== $new) {
                    $changes[] = [
                        'salle' => (int) $stat->numero_salle,
                        'langue' => (string) $stat->langue,
                        'annee' => (string) $stat->annee,
                        'ancien' => (int) $stat->effectif,
                        'nouveau' => $new,
                    ];
                    $stat->update(['effectif' => $new]);
                }
            }
        });

        if ($changes === []) {
            return back()->with('status', 'Aucun effectif n\'a changé.');
        }

        AuditLog::record($request, 'admin_modification_globale_effectifs', [
            'centre_ecrit_id' => $centreEcritId,
            'centre' => $this->corrections->centreLabel($centreEcritId),
            'lignes_modifiees' => count($changes),
            'changements' => array_slice($changes, 0, 40),
        ]);

        return back()->with('status', count($changes).' salle(s) modifiée(s) pour le centre sélectionné.');
    }

    public function destroyCentre(Request $request, int $centreEcritId): RedirectResponse
    {
        $annee = trim((string) $request->input('annee', ''));
        $deleted = $this->corrections->deleteCentreStats($request, $centreEcritId, $annee !== '' ? $annee : null);

        if ($deleted === 0) {
            return back()->withErrors(['stat' => 'Aucune statistique trouvée pour ce centre.']);
        }

        return back()->with('status', "Données du centre supprimées ({$deleted} lignes). L'opération est visible dans Anomalies > Historique.");
    }

    /** Change l'axe et/ou le point de largage d'un centre déjà saisi (erreur de choix à la saisie). */
    public function updateCentreDispatch(Request $request, CentreEcrit $centreEcrit): RedirectResponse
    {
        $validated = $request->validate([
            'annee' => ['nullable', 'string', 'max:20'],
            'axe' => ['nullable', 'string', 'max:255'],
            'point' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $count = $this->corrections->updateDispatch(
                $request,
                (int) $centreEcrit->id,
                $validated['annee'] ?? null,
                $validated['axe'] ?? null,
                $validated['point'] ?? null
            );
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['dispatch' => $e->getMessage()]);
        }

        if ($count === 0) {
            return back()->withErrors(['dispatch' => 'Aucune donnée saisie à modifier pour ce centre.']);
        }

        return back()->with('status', "Axe/point de largage modifié pour « {$centreEcrit->nom} » ({$count} lignes).");
    }

    /** Requête de base filtrée (sans select ni tri) sur repartition_salles. */
    private function filteredStats(array $filters): Builder
    {
        $query = RepartitionSalle::query();

        if ($filters['annee'] !== '') {
            $query->where('annee', $filters['annee']);
        }
        $this->applyTypeFilter($query, $filters['type_examen']);
        if ($filters['dren_id'] > 0) {
            $query->whereHas('centreEcrit.centreCorrection.cisco', fn ($q) => $q->where('dren_id', $filters['dren_id']));
        }
        if ($filters['cisco_id'] > 0) {
            $query->whereHas('centreEcrit.centreCorrection', fn ($q) => $q->where('cisco_id', $filters['cisco_id']));
        }
        if ($filters['centre_correction_id'] > 0) {
            $query->whereHas('centreEcrit', fn ($q) => $q->where('centre_correction_id', $filters['centre_correction_id']));
        }
        if ($filters['centre_ecrit_id'] > 0) {
            $query->where('centre_ecrit_id', $filters['centre_ecrit_id']);
        }
        if ($filters['centre_search'] !== '') {
            $needle = $filters['centre_search'];
            $query->whereHas('centreEcrit', fn ($q) => $q->where('nom', 'like', "%{$needle}%"));
        }
        if ($filters['axe'] !== '') {
            $query->where('axe_dispatching', $filters['axe']);
        }
        if ($filters['point'] !== '') {
            $query->where('point_largage', $filters['point']);
        }

        return $query;
    }

    private function applyTypeFilter(Builder $query, string $typeExamen): Builder
    {
        if ($typeExamen === 'BEPC') {
            $query->where('langue', '!=', 'TOTAL');
        } elseif ($typeExamen === 'CEPE') {
            $query->where('langue', 'TOTAL');
        }

        return $query;
    }

    /** @return array<int,string> */
    private function parseList(string $value): array
    {
        return collect(preg_split('/\r\n|\r|\n/', $value) ?: [])
            ->map(fn ($item) => trim((string) $item))
            ->filter(fn ($item) => $item !== '')
            ->unique()
            ->values()
            ->all();
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\CorrectionRequest;
use App\Models\GlobalSetting;
use App\Services\AnomalyDetectionService;
use App\Services\DuplicateCentreService;
use App\Services\StatCorrectionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * Centre de contrôle admin : demandes de correction des utilisateurs, anomalies de saisie,
 * doublons de noms et historique des corrections/suppressions.
 */
class AnomalyController extends Controller
{
    private const TABS = ['demandes', 'anomalies', 'doublons', 'historique'];

    private const HISTORY_ACTIONS = [
        'admin_modification_effectif',
        'admin_changement_dispatching_centre',
        'admin_suppression_stats_centre',
        'admin_modification_globale_effectifs',
        'admin_renommage_doublon_centre_correction',
        'admin_renommage_doublon_centre_ecrit',
        'correction_demandee',
        'correction_acceptee',
        'correction_refusee',
    ];

    public function __construct(
        private readonly AnomalyDetectionService $detector,
        private readonly DuplicateCentreService $duplicates,
        private readonly StatCorrectionService $corrections,
    ) {
    }

    public function index(Request $request): View
    {
        $pendingCount = CorrectionRequest::query()->where('status', CorrectionRequest::STATUS_PENDING)->count();

        $tab = (string) $request->query('tab', '');
        if (! in_array($tab, self::TABS, true)) {
            $tab = $pendingCount > 0 ? 'demandes' : 'anomalies';
        }

        $allAnomalies = $this->detector->detect();
        $duplicateCorrection = $this->duplicates->correctionGroups();
        $duplicateEcrit = $this->duplicates->ecritGroups();

        $data = [
            'tab' => $tab,
            'counts' => [
                'demandes' => $pendingCount,
                'anomalies' => $allAnomalies->count(),
                'doublons' => $duplicateCorrection->count() + $duplicateEcrit->count(),
            ],
            'anomalyTypes' => AnomalyDetectionService::TYPES,
            'anomalyTypeCounts' => $allAnomalies->countBy('type')->all(),
        ];

        $settings = GlobalSetting::query()->first();
        $data['axeOptions'] = $this->parseList((string) ($settings->dispatching_axes ?? ''));
        $data['pointOptions'] = $this->parseList((string) ($settings->dispatching_drop_points ?? ''));

        if ($tab === 'demandes') {
            $status = (string) $request->query('status', CorrectionRequest::STATUS_PENDING);
            if (! in_array($status, ['all', CorrectionRequest::STATUS_PENDING, CorrectionRequest::STATUS_APPROVED, CorrectionRequest::STATUS_REJECTED], true)) {
                $status = CorrectionRequest::STATUS_PENDING;
            }
            $query = CorrectionRequest::query()->with(['user', 'resolver', 'centreEcrit'])->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")->orderByDesc('created_at');
            if ($status !== 'all') {
                $query->where('status', $status);
            }
            $data['status'] = $status;
            $data['requests'] = $query->paginate(15)->withQueryString();
        }

        if ($tab === 'anomalies') {
            $type = (string) $request->query('type', '');
            $q = mb_strtolower(trim((string) $request->query('q', '')));
            $filtered = $allAnomalies
                ->when($type !== '' && isset(AnomalyDetectionService::TYPES[$type]), fn ($c) => $c->where('type', $type))
                ->when($q !== '', fn ($c) => $c->filter(fn (array $a) => str_contains(mb_strtolower($a['centre'].' '.$a['cisco'].' '.$a['dren']), $q)))
                ->values();

            $perPage = 25;
            $page = max(1, (int) $request->query('page', 1));
            $data['type'] = $type;
            $data['q'] = trim((string) $request->query('q', ''));
            $data['anomalies'] = new LengthAwarePaginator(
                $filtered->forPage($page, $perPage)->values(),
                $filtered->count(),
                $perPage,
                $page,
                ['path' => $request->url(), 'query' => $request->query()]
            );
        }

        if ($tab === 'doublons') {
            $data['duplicateCorrection'] = $duplicateCorrection;
            $data['duplicateEcrit'] = $duplicateEcrit;
        }

        if ($tab === 'historique') {
            $data['history'] = AuditLog::query()
                ->with('user')
                ->whereIn('action', self::HISTORY_ACTIONS)
                ->orderByDesc('created_at')
                ->paginate(25)
                ->withQueryString();
        }

        return view('admin.anomalies.index', $data);
    }

    public function approve(Request $request, CorrectionRequest $correction): RedirectResponse
    {
        $validated = $request->validate(['admin_note' => ['nullable', 'string', 'max:1000']]);

        try {
            $this->corrections->approve($request, $correction, $validated['admin_note'] ?? null);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['correction' => $e->getMessage()]);
        }

        return back()->with('status', 'Demande acceptée et correction appliquée.');
    }

    public function reject(Request $request, CorrectionRequest $correction): RedirectResponse
    {
        $validated = $request->validate(['admin_note' => ['nullable', 'string', 'max:1000']]);

        try {
            $this->corrections->reject($request, $correction, $validated['admin_note'] ?? null);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['correction' => $e->getMessage()]);
        }

        return back()->with('status', 'Demande refusée.');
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

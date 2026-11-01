<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\CentreEcrit;
use App\Models\CorrectionRequest;
use App\Models\GlobalSetting;
use App\Models\RepartitionSalle;
use App\Services\StatCorrectionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Côté utilisateur de saisie : signaler une erreur (effectif, point de largage, axe, centre à effacer)
 * et suivre le sort de ses demandes. C'est l'administrateur qui accepte ou refuse (Admin\AnomalyController).
 */
class CorrectionRequestController extends Controller
{
    public function __construct(private readonly StatCorrectionService $corrections)
    {
    }

    public function index(Request $request): View
    {
        $user = $request->user();
        $search = trim((string) $request->query('q', ''));
        $centreId = (int) $request->integer('centre_ecrit_id', 0);
        $annee = trim((string) $request->query('annee', ''));

        // Recherche d'un centre déjà saisi.
        $results = collect();
        if ($search !== '' && $centreId === 0) {
            $results = CentreEcrit::query()
                ->with('centreCorrection.cisco.dren')
                ->whereHas('repartitions')
                ->where('nom', 'like', '%'.$search.'%')
                ->orderBy('nom')
                ->limit(30)
                ->get();
        }

        // Centre choisi : on liste ses salles pour pouvoir désigner la ligne à corriger.
        $centre = null;
        $stats = collect();
        $annees = collect();
        if ($centreId > 0) {
            $centre = CentreEcrit::query()->with('centreCorrection.cisco.dren')->find($centreId);
            if ($centre) {
                $all = RepartitionSalle::query()
                    ->where('centre_ecrit_id', $centre->id)
                    ->orderByDesc('annee')->orderBy('langue')->orderBy('numero_salle')
                    ->get();
                $annees = $all->pluck('annee')->unique()->values();
                if ($annee === '' || ! $annees->contains($annee)) {
                    $annee = (string) ($annees->first() ?? '');
                }
                $stats = $all->where('annee', $annee)->values();
            }
        }

        $settings = GlobalSetting::query()->first();

        return view('corrections.index', [
            'search' => $search,
            'results' => $results,
            'centre' => $centre,
            'annee' => $annee,
            'annees' => $annees,
            'stats' => $stats,
            'axeOptions' => $this->parseList((string) ($settings->dispatching_axes ?? '')),
            'pointOptions' => $this->parseList((string) ($settings->dispatching_drop_points ?? '')),
            'myRequests' => CorrectionRequest::query()
                ->where('user_id', $user?->id)
                ->orderByDesc('created_at')
                ->limit(30)
                ->get(),
            'types' => CorrectionRequest::TYPES,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'type' => ['required', Rule::in(array_keys(CorrectionRequest::TYPES))],
            'centre_ecrit_id' => ['required', 'integer', 'exists:centre_ecrits,id'],
            'annee' => ['nullable', 'string', 'max:20'],
            'repartition_salle_id' => ['nullable', 'integer', 'exists:repartition_salles,id'],
            'new_value' => ['nullable', 'string', 'max:255'],
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ], [
            'reason.required' => 'Expliquez brièvement l\'erreur pour que l\'administrateur puisse la vérifier.',
            'reason.min' => 'Expliquez brièvement l\'erreur (au moins 5 caractères).',
        ]);

        $type = $validated['type'];
        $centreId = (int) $validated['centre_ecrit_id'];
        $annee = trim((string) ($validated['annee'] ?? ''));
        $newValue = trim((string) ($validated['new_value'] ?? ''));
        $oldValue = null;
        $salleId = null;

        $rows = RepartitionSalle::query()->where('centre_ecrit_id', $centreId);
        if ($annee !== '') {
            $rows->where('annee', $annee);
        }
        if (! (clone $rows)->exists()) {
            return back()->withInput()->withErrors(['centre_ecrit_id' => 'Aucune donnée saisie pour ce centre : rien à corriger.']);
        }

        if ($type === CorrectionRequest::TYPE_EFFECTIF) {
            $stat = (clone $rows)->whereKey((int) ($validated['repartition_salle_id'] ?? 0))->first();
            if (! $stat) {
                return back()->withInput()->withErrors(['repartition_salle_id' => 'Choisissez la salle dont l\'effectif est faux.']);
            }
            if ($newValue === '' || ! ctype_digit($newValue) || (int) $newValue > StatCorrectionService::MAX_EFFECTIF) {
                return back()->withInput()->withErrors(['new_value' => 'Indiquez le bon effectif (nombre entier entre 0 et '.StatCorrectionService::MAX_EFFECTIF.').']);
            }
            if ((int) $newValue === (int) $stat->effectif) {
                return back()->withInput()->withErrors(['new_value' => 'Le nouvel effectif est identique à celui déjà saisi.']);
            }
            $salleId = (int) $stat->id;
            $oldValue = (string) $stat->effectif;
        } elseif (in_array($type, [CorrectionRequest::TYPE_POINT, CorrectionRequest::TYPE_AXE], true)) {
            if ($newValue === '') {
                return back()->withInput()->withErrors(['new_value' => 'Indiquez la bonne valeur.']);
            }
            $column = $type === CorrectionRequest::TYPE_POINT ? 'point_largage' : 'axe_dispatching';
            $oldValue = (clone $rows)->pluck($column)->filter()->unique()->implode(' | ');
        }

        $alreadyPending = CorrectionRequest::query()
            ->where('status', CorrectionRequest::STATUS_PENDING)
            ->where('user_id', $request->user()?->id)
            ->where('centre_ecrit_id', $centreId)
            ->where('type', $type)
            ->where('repartition_salle_id', $salleId)
            ->exists();
        if ($alreadyPending) {
            return back()->withInput()->withErrors(['type' => 'Vous avez déjà une demande identique en attente pour ce centre.']);
        }

        $correction = CorrectionRequest::query()->create([
            'user_id' => $request->user()?->id,
            'type' => $type,
            'centre_ecrit_id' => $centreId,
            'centre_label' => $this->corrections->centreLabel($centreId),
            'annee' => $annee !== '' ? $annee : null,
            'repartition_salle_id' => $salleId,
            'old_value' => $oldValue,
            'new_value' => $newValue !== '' ? $newValue : null,
            'reason' => trim((string) $validated['reason']),
            'status' => CorrectionRequest::STATUS_PENDING,
        ]);

        AuditLog::record($request, 'correction_demandee', [
            'demande_id' => (int) $correction->id,
            'type' => $type,
            'centre' => $correction->centre_label,
            'ancien' => $oldValue,
            'nouveau' => $newValue,
        ]);

        return redirect()
            ->route('corrections.index')
            ->with('status', 'Demande envoyée à l\'administrateur. Vous verrez ici sa décision.');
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

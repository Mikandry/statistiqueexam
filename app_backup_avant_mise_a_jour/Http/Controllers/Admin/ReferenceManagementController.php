<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CentreCorrection;
use App\Models\CentreEcrit;
use App\Models\Cisco;
use App\Models\Dren;
use App\Models\Province;
use App\Models\GlobalSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\AuditLog;
use App\Services\BepcInscriptionConfig;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ReferenceManagementController extends Controller
{
    private const TYPE_BEPC = 'BEPC';

    private const TYPE_CEPE = 'CEPE';

    public function index(Request $request): View
    {
        $perPage = 15;
        $selectedProvinceId = (int) $request->integer('filter_province_id', 0);
        $selectedDrenId = (int) $request->integer('filter_dren_id', 0);
        $selectedCiscoId = (int) $request->integer('filter_cisco_id', 0);
        $selectedCentreCorrectionId = (int) $request->integer('filter_centre_correction_id', 0);
        $selectedTypeExamen = strtoupper((string) $request->query('filter_type_examen', self::TYPE_BEPC));
        if (! in_array($selectedTypeExamen, ['ALL', self::TYPE_BEPC, self::TYPE_CEPE], true)) {
            $selectedTypeExamen = self::TYPE_BEPC;
        }
        $search = [
            'dren' => trim((string) $request->query('q_dren', '')),
            'cisco' => trim((string) $request->query('q_cisco', '')),
            'cc' => trim((string) $request->query('q_cc', '')),
            'ce' => trim((string) $request->query('q_ce', '')),
        ];

        $drens = Dren::query()->orderBy('nom')->get();
        $provinces = Province::query()->orderBy('nom')->get();
        $allCiscos = Cisco::query()->with('dren')->orderBy('nom')->get();

        // --- Sélection hiérarchique : on remonte toujours vers le haut pour que le fil d'Ariane soit cohérent.
        $selectedCentreCorrection = $selectedCentreCorrectionId > 0
            ? CentreCorrection::query()->with('cisco.dren')->find($selectedCentreCorrectionId)
            : null;
        if ($selectedCentreCorrection) {
            if ($selectedCiscoId > 0 && (int) $selectedCentreCorrection->cisco_id !== $selectedCiscoId) {
                $selectedCentreCorrection = null;
            } else {
                $selectedCiscoId = (int) $selectedCentreCorrection->cisco_id;
            }
        }
        $selectedCentreCorrectionId = (int) ($selectedCentreCorrection->id ?? 0);

        $selectedCisco = $selectedCiscoId > 0 ? $allCiscos->firstWhere('id', $selectedCiscoId) : null;
        if ($selectedCisco) {
            if ($selectedDrenId > 0 && (int) $selectedCisco->dren_id !== $selectedDrenId) {
                $selectedCisco = null;
                $selectedCentreCorrection = null;
                $selectedCentreCorrectionId = 0;
            } elseif ($selectedCisco->dren_id) {
                $selectedDrenId = (int) $selectedCisco->dren_id;
            }
        }
        $selectedCiscoId = (int) ($selectedCisco->id ?? 0);

        $selectedDren = $selectedDrenId > 0 ? $drens->firstWhere('id', $selectedDrenId) : null;
        if ($selectedDren) {
            if ($selectedProvinceId > 0 && (int) $selectedDren->province_id !== $selectedProvinceId) {
                $selectedDren = null;
                $selectedCisco = null;
                $selectedCiscoId = 0;
                $selectedCentreCorrection = null;
                $selectedCentreCorrectionId = 0;
            } elseif ($selectedProvinceId === 0) {
                $selectedProvinceId = (int) ($selectedDren->province_id ?? 0);
            }
        }
        $selectedDrenId = (int) ($selectedDren->id ?? 0);
        $selectedProvince = $selectedProvinceId > 0 ? $provinces->firstWhere('id', $selectedProvinceId) : null;
        if ($selectedProvinceId > 0 && ! $selectedProvince) {
            $selectedProvinceId = 0;
        }

        // --- Listes paginées de chaque niveau.
        $drensQuery = Dren::query()->with('provinceRef')->orderBy('nom');
        if ($selectedProvinceId > 0) {
            $drensQuery->where('province_id', $selectedProvinceId);
        } elseif ($selectedProvinceId === -1) {
            $drensQuery->whereNull('province_id');
        }
        if ($search['dren'] !== '') {
            $drensQuery->where('nom', 'like', '%'.$search['dren'].'%');
        }

        $ciscosQuery = Cisco::query()->with('dren')->orderBy('nom');
        $this->applyGeoScope($ciscosQuery, $selectedProvinceId, $selectedDrenId, 0);
        if ($search['cisco'] !== '') {
            $ciscosQuery->where('nom', 'like', '%'.$search['cisco'].'%');
        }

        $centresCorrectionQuery = CentreCorrection::query()->with('cisco.dren')->orderBy('nom');
        $centresCorrectionQuery->whereHas('cisco', fn ($q) => $this->applyGeoScope($q, $selectedProvinceId, $selectedDrenId, $selectedCiscoId));
        if ($selectedTypeExamen !== 'ALL') {
            $centresCorrectionQuery->where('type_examen', $selectedTypeExamen);
        }
        if ($search['cc'] !== '') {
            $centresCorrectionQuery->where('nom', 'like', '%'.$search['cc'].'%');
        }

        $centresEcritQuery = CentreEcrit::query()->with('centreCorrection.cisco.dren')->orderBy('nom');
        if ($selectedCentreCorrectionId > 0) {
            $centresEcritQuery->where('centre_correction_id', $selectedCentreCorrectionId);
        } else {
            $centresEcritQuery->whereHas('centreCorrection.cisco', fn ($q) => $this->applyGeoScope($q, $selectedProvinceId, $selectedDrenId, $selectedCiscoId));
        }
        if ($selectedTypeExamen !== 'ALL') {
            $centresEcritQuery->where('type_examen', $selectedTypeExamen);
        }
        if ($search['ce'] !== '') {
            $centresEcritQuery->where('nom', 'like', '%'.$search['ce'].'%');
        }

        $drensPage = $drensQuery->paginate($perPage, ['*'], 'page_drens')->withQueryString();
        $ciscosPage = $ciscosQuery->paginate($perPage, ['*'], 'page_ciscos')->withQueryString();
        $centresCorrectionPage = $centresCorrectionQuery->paginate($perPage, ['*'], 'page_centres_correction')->withQueryString();
        $centresEcritPage = $centresEcritQuery->paginate($perPage, ['*'], 'page_centres_ecrit')->withQueryString();

        $settings = $this->getGlobalSettings();
        $typeFilter = $selectedTypeExamen === 'ALL' ? null : $selectedTypeExamen;
        $inscription = new BepcInscriptionConfig();

        return view('admin.references.index', [
            'provinces' => $provinces,
            'provinceStats' => $this->buildProvinceStats($typeFilter),
            'drens' => $drens,
            'drensPage' => $drensPage,
            'ciscosPage' => $ciscosPage,
            'centresCorrectionPage' => $centresCorrectionPage,
            'centresEcritPage' => $centresEcritPage,
            'drenCounts' => $this->countChildrenByDren($drensPage->pluck('id')->all(), $typeFilter),
            'ciscoCounts' => $this->countChildrenByCisco($ciscosPage->pluck('id')->all(), $typeFilter),
            'centreCorrectionCounts' => $this->countEcritByCentreCorrection($centresCorrectionPage->pluck('id')->all()),
            'selectedProvince' => $selectedProvince,
            'selectedDren' => $selectedDren,
            'selectedCisco' => $selectedCisco,
            'selectedCentreCorrection' => $selectedCentreCorrection,
            'selectedProvinceId' => $selectedProvinceId,
            'selectedDrenId' => $selectedDrenId,
            'selectedCiscoId' => $selectedCiscoId,
            'selectedCentreCorrectionId' => $selectedCentreCorrectionId,
            'selectedTypeExamen' => $selectedTypeExamen,
            'centreTypeForForms' => $selectedTypeExamen === 'ALL' ? self::TYPE_BEPC : $selectedTypeExamen,
            'search' => $search,
            'totals' => [
                'provinces' => $provinces->count(),
                'drens' => $drens->count(),
                'ciscos' => $allCiscos->count(),
                'centres_correction' => CentreCorrection::query()->when($typeFilter, fn ($q) => $q->where('type_examen', $typeFilter))->count(),
                'centres_ecrit' => CentreEcrit::query()->when($typeFilter, fn ($q) => $q->where('type_examen', $typeFilter))->count(),
            ],
            // Données pour les listes déroulantes en cascade (DREN > CISCO > centre) : évite des milliers d'<option> dans le HTML.
            'ciscoOptions' => $allCiscos->map(fn (Cisco $c) => [
                'id' => $c->id,
                'dren_id' => $c->dren_id,
                'nom' => $c->nom,
                'label' => ($c->dren->nom ?? '-').' / '.$c->nom,
            ])->values(),
            'centreCorrectionOptions' => CentreCorrection::query()->with('cisco.dren')->orderBy('nom')->get()
                ->map(fn (CentreCorrection $cc) => [
                    'id' => $cc->id,
                    'cisco_id' => $cc->cisco_id,
                    'type_examen' => $cc->type_examen,
                    'nom' => $cc->nom,
                    'label' => ($cc->cisco->dren->nom ?? '-').' / '.($cc->cisco->nom ?? '-').' / '.$cc->nom.' ('.$cc->type_examen.')',
                ])->values(),
            'dispatchingAxes' => $this->parseConfiguredList((string) ($settings->dispatching_axes ?? '')),
            'dispatchingDropPoints' => $this->parseConfiguredList((string) ($settings->dispatching_drop_points ?? '')),
            'inscriptionConfig' => $inscription->get(),
            'inscriptionUsage' => $inscription->usageByCode(),
            'inscriptionPreview' => $inscription->groupedForForm(),
        ]);
    }

    /**
     * Restreint une requête sur `ciscos` à une province / DREN / CISCO.
     * $provinceId = -1 désigne les entrées historiques sans province.
     */
    private function applyGeoScope($query, int $provinceId, int $drenId, int $ciscoId): void
    {
        if ($ciscoId > 0) {
            $query->whereKey($ciscoId);

            return;
        }
        if ($drenId > 0) {
            $query->where('dren_id', $drenId);

            return;
        }
        if ($provinceId > 0) {
            $query->where(function ($w) use ($provinceId) {
                $w->whereHas('dren', fn ($d) => $d->where('province_id', $provinceId))
                    ->orWhere(fn ($x) => $x->whereNull('dren_id')->where('province_id', $provinceId));
            });
        } elseif ($provinceId === -1) {
            $query->where(function ($w) {
                $w->whereHas('dren', fn ($d) => $d->whereNull('province_id'))
                    ->orWhere(fn ($x) => $x->whereNull('dren_id')->whereNull('province_id'));
            });
        }
    }

    /** @return array<int,array{drens:int,ciscos:int,centres_correction:int,centres_ecrit:int}> clé 0 = sans province */
    private function buildProvinceStats(?string $type): array
    {
        $pid = 'COALESCE(d.province_id, cs.province_id)';
        $stats = [];
        $touch = function (int $id) use (&$stats) {
            $stats[$id] ??= ['drens' => 0, 'ciscos' => 0, 'centres_correction' => 0, 'centres_ecrit' => 0];
        };

        foreach (DB::table('drens')->selectRaw('COALESCE(province_id, 0) as pid, COUNT(*) as n')->groupByRaw('COALESCE(province_id, 0)')->get() as $row) {
            $touch((int) $row->pid);
            $stats[(int) $row->pid]['drens'] = (int) $row->n;
        }

        foreach (DB::table('ciscos as cs')->leftJoin('drens as d', 'd.id', '=', 'cs.dren_id')
            ->selectRaw("COALESCE($pid, 0) as pid, COUNT(*) as n")->groupByRaw("COALESCE($pid, 0)")->get() as $row) {
            $touch((int) $row->pid);
            $stats[(int) $row->pid]['ciscos'] = (int) $row->n;
        }

        $cc = DB::table('centre_corrections as cc')
            ->join('ciscos as cs', 'cs.id', '=', 'cc.cisco_id')
            ->leftJoin('drens as d', 'd.id', '=', 'cs.dren_id')
            ->when($type, fn ($q) => $q->where('cc.type_examen', $type))
            ->selectRaw("COALESCE($pid, 0) as pid, COUNT(*) as n")->groupByRaw("COALESCE($pid, 0)")->get();
        foreach ($cc as $row) {
            $touch((int) $row->pid);
            $stats[(int) $row->pid]['centres_correction'] = (int) $row->n;
        }

        $ce = DB::table('centre_ecrits as ce')
            ->join('centre_corrections as cc', 'cc.id', '=', 'ce.centre_correction_id')
            ->join('ciscos as cs', 'cs.id', '=', 'cc.cisco_id')
            ->leftJoin('drens as d', 'd.id', '=', 'cs.dren_id')
            ->when($type, fn ($q) => $q->where('ce.type_examen', $type))
            ->selectRaw("COALESCE($pid, 0) as pid, COUNT(*) as n")->groupByRaw("COALESCE($pid, 0)")->get();
        foreach ($ce as $row) {
            $touch((int) $row->pid);
            $stats[(int) $row->pid]['centres_ecrit'] = (int) $row->n;
        }

        return $stats;
    }

    /** @return array<int,array{ciscos:int,centres_correction:int,centres_ecrit:int}> */
    private function countChildrenByDren(array $drenIds, ?string $type): array
    {
        $out = [];
        foreach ($drenIds as $id) {
            $out[(int) $id] = ['ciscos' => 0, 'centres_correction' => 0, 'centres_ecrit' => 0];
        }
        if ($drenIds === []) {
            return $out;
        }

        foreach (DB::table('ciscos')->whereIn('dren_id', $drenIds)->selectRaw('dren_id, COUNT(*) as n')->groupBy('dren_id')->get() as $row) {
            $out[(int) $row->dren_id]['ciscos'] = (int) $row->n;
        }
        foreach (DB::table('centre_corrections as cc')->join('ciscos as cs', 'cs.id', '=', 'cc.cisco_id')
            ->whereIn('cs.dren_id', $drenIds)->when($type, fn ($q) => $q->where('cc.type_examen', $type))
            ->selectRaw('cs.dren_id as dren_id, COUNT(*) as n')->groupBy('cs.dren_id')->get() as $row) {
            $out[(int) $row->dren_id]['centres_correction'] = (int) $row->n;
        }
        foreach (DB::table('centre_ecrits as ce')->join('centre_corrections as cc', 'cc.id', '=', 'ce.centre_correction_id')
            ->join('ciscos as cs', 'cs.id', '=', 'cc.cisco_id')
            ->whereIn('cs.dren_id', $drenIds)->when($type, fn ($q) => $q->where('ce.type_examen', $type))
            ->selectRaw('cs.dren_id as dren_id, COUNT(*) as n')->groupBy('cs.dren_id')->get() as $row) {
            $out[(int) $row->dren_id]['centres_ecrit'] = (int) $row->n;
        }

        return $out;
    }

    /** @return array<int,array{centres_correction:int,centres_ecrit:int}> */
    private function countChildrenByCisco(array $ciscoIds, ?string $type): array
    {
        $out = [];
        foreach ($ciscoIds as $id) {
            $out[(int) $id] = ['centres_correction' => 0, 'centres_ecrit' => 0];
        }
        if ($ciscoIds === []) {
            return $out;
        }

        foreach (DB::table('centre_corrections as cc')->whereIn('cc.cisco_id', $ciscoIds)
            ->when($type, fn ($q) => $q->where('cc.type_examen', $type))
            ->selectRaw('cc.cisco_id as cisco_id, COUNT(*) as n')->groupBy('cc.cisco_id')->get() as $row) {
            $out[(int) $row->cisco_id]['centres_correction'] = (int) $row->n;
        }
        foreach (DB::table('centre_ecrits as ce')->join('centre_corrections as cc', 'cc.id', '=', 'ce.centre_correction_id')
            ->whereIn('cc.cisco_id', $ciscoIds)->when($type, fn ($q) => $q->where('ce.type_examen', $type))
            ->selectRaw('cc.cisco_id as cisco_id, COUNT(*) as n')->groupBy('cc.cisco_id')->get() as $row) {
            $out[(int) $row->cisco_id]['centres_ecrit'] = (int) $row->n;
        }

        return $out;
    }

    /** @return array<int,int> centre_correction_id => nombre de centres d'écrit */
    private function countEcritByCentreCorrection(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return DB::table('centre_ecrits')->whereIn('centre_correction_id', $ids)
            ->selectRaw('centre_correction_id, COUNT(*) as n')->groupBy('centre_correction_id')->get()
            ->mapWithKeys(fn ($row) => [(int) $row->centre_correction_id => (int) $row->n])
            ->all();
    }

    /** Enregistre la configuration de la saisie BEPC par programme (PS / PE, options, langues). */
    public function updateInscription(Request $request): RedirectResponse
    {
        $request->validate([
            'categories' => ['nullable', 'array', 'max:40'],
            'categories.*.label' => ['nullable', 'string', 'max:80'],
            'categories.*.programme' => ['nullable', 'string', 'max:12'],
            'categories.*.option' => ['nullable', 'string', 'max:12'],
            'categories.*.langue' => ['nullable', 'string', 'max:40'],
            'categories.*.code' => ['nullable', 'string', 'max:60'],
            'programmes' => ['nullable', 'array', 'max:10'],
            'programmes.*' => ['nullable', 'string', 'max:80'],
        ]);

        $rows = array_values(array_filter((array) $request->input('categories', []), 'is_array'));
        $active = array_filter($rows, fn ($row) => ! empty($row['active']) && trim((string) ($row['label'] ?? '')) !== '' && trim((string) ($row['programme'] ?? '')) !== '');
        if ($request->boolean('enabled') && $active === []) {
            return back()->withInput()->withErrors(['categories' => 'Activez au moins une catégorie, ou désactivez la saisie détaillée par programme.']);
        }

        (new BepcInscriptionConfig())->save(
            $request->boolean('enabled'),
            $request->boolean('pe_anglais_obligatoire'),
            (array) $request->input('programmes', []),
            $rows
        );

        AuditLog::record($request, 'admin_config_inscription_bepc', [
            'active' => $request->boolean('enabled'),
            'pe_anglais_obligatoire' => $request->boolean('pe_anglais_obligatoire'),
            'categories' => count($rows),
        ]);

        return redirect()->route('admin.references.index', ['level' => 'inscription'])
            ->with('status', 'Configuration de la saisie BEPC enregistrée. Elle s\'applique immédiatement aux nouvelles saisies.');
    }

    public function updateDuplicateCentreCorrectionName(Request $request, CentreCorrection $centreCorrection): RedirectResponse
    {
        $validated = $request->validate([
            'nom' => [
                'required',
                'string',
                'max:255',
                Rule::unique('centre_corrections', 'nom')
                    ->where(fn ($query) => $query
                        ->where('cisco_id', $centreCorrection->cisco_id)
                        ->where('type_examen', $centreCorrection->type_examen))
                    ->ignore($centreCorrection->id),
            ],
        ]);

        $previousName = $centreCorrection->nom;
        $centreCorrection->update([
            'nom' => trim((string) $validated['nom']),
        ]);

        AuditLog::record($request, 'admin_renommage_doublon_centre_correction', [
            'centre_correction_id' => (int) $centreCorrection->id,
            'ancien_nom' => $previousName,
            'nouveau_nom' => $centreCorrection->nom,
            'type_examen' => $centreCorrection->type_examen,
        ]);

        return back()->with('status', 'Nom du centre de correction modifié.');
    }

    public function updateDuplicateCentreEcritName(Request $request, CentreEcrit $centreEcrit): RedirectResponse
    {
        $validated = $request->validate([
            'nom' => [
                'required',
                'string',
                'max:255',
                Rule::unique('centre_ecrits', 'nom')
                    ->where(fn ($query) => $query
                        ->where('centre_correction_id', $centreEcrit->centre_correction_id)
                        ->where('type_examen', $centreEcrit->type_examen))
                    ->ignore($centreEcrit->id),
            ],
        ]);

        $previousName = $centreEcrit->nom;
        $centreEcrit->update([
            'nom' => trim((string) $validated['nom']),
        ]);

        AuditLog::record($request, 'admin_renommage_doublon_centre_ecrit', [
            'centre_ecrit_id' => (int) $centreEcrit->id,
            'ancien_nom' => $previousName,
            'nouveau_nom' => $centreEcrit->nom,
            'type_examen' => $centreEcrit->type_examen,
        ]);

        return back()->with('status', 'Nom du centre d\'écrit modifié.');
    }

    public function storeDren(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'nom' => ['required', 'string', 'max:255', 'unique:drens,nom'],
            // La province doit être identifiée avant la création de la DREN.
            'province_id' => ['required', 'integer', 'exists:provinces,id'],
        ]);

        $province = Province::query()->findOrFail((int) $validated['province_id']);
        Dren::query()->create([
            'nom' => trim((string) $validated['nom']),
            'province_id' => $province->id,
            'province' => $province->nom,
        ]);

        return back()->with('status', 'DREN ajouté.');
    }

    public function updateDren(Request $request, Dren $dren): RedirectResponse
    {
        $validated = $request->validate([
            'nom' => ['required', 'string', 'max:255', Rule::unique('drens', 'nom')->ignore($dren->id)],
            'province_id' => ['nullable', 'integer', 'exists:provinces,id'],
        ]);

        $province = ! empty($validated['province_id']) ? Province::query()->find((int) $validated['province_id']) : null;
        $dren->update([
            'nom' => trim((string) $validated['nom']),
            'province_id' => $province?->id,
            'province' => $province?->nom,
        ]);

        return back()->with('status', 'DREN modifié.');
    }

    public function destroyDren(Dren $dren): RedirectResponse
    {
        $drenName = $dren->nom;
        $dren->delete();

        return back()->with('status', "DREN {$drenName} supprimé(e) avec ses CISCO et centres associés.");
    }

    public function storeCisco(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'dren_id' => ['nullable', 'integer', 'exists:drens,id', 'required_without:province_id'],
            'province_id' => ['nullable', 'integer', 'exists:provinces,id'],
            'nom' => ['required', 'string', 'max:255'],
        ]);

        Cisco::query()->create([
            'dren_id' => ! empty($validated['dren_id']) ? (int) $validated['dren_id'] : null,
            // Sans DREN (enregistrement historique), la CISCO se rattache directement à sa province.
            'province_id' => empty($validated['dren_id']) && ! empty($validated['province_id']) ? (int) $validated['province_id'] : null,
            'nom' => trim((string) $validated['nom']),
        ]);

        return back()->with('status', 'CISCO ajouté.');
    }

    public function updateCisco(Request $request, Cisco $cisco): RedirectResponse
    {
        $validated = $request->validate([
            'dren_id' => ['nullable', 'integer', 'exists:drens,id', 'required_without:province_id'],
            'province_id' => ['nullable', 'integer', 'exists:provinces,id'],
            'nom' => ['required', 'string', 'max:255'],
        ]);

        $cisco->update([
            'dren_id' => ! empty($validated['dren_id']) ? (int) $validated['dren_id'] : null,
            'province_id' => empty($validated['dren_id']) && ! empty($validated['province_id']) ? (int) $validated['province_id'] : null,
            'nom' => trim((string) $validated['nom']),
        ]);

        return back()->with('status', 'CISCO modifié.');
    }

    public function destroyCisco(Cisco $cisco): RedirectResponse
    {
        $ciscoName = $cisco->nom;
        $cisco->delete();

        return back()->with('status', "CISCO {$ciscoName} supprimé(e) avec ses centres associés.");
    }

    public function storeCentreCorrection(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'cisco_id' => ['required', 'integer', 'exists:ciscos,id'],
            'nom' => ['required', 'string', 'max:255'],
            'type_examen' => ['required', 'in:'.self::TYPE_BEPC.','.self::TYPE_CEPE],
            'is_eps_gym' => ['nullable', 'boolean'],
            'centre_type' => ['nullable', 'string', 'in:EPS/GYM'],
            'eps_capacity' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ]);

        $isEps = (bool) ($request->boolean('is_eps_gym') || $request->input('centre_type') === 'EPS/GYM');

        CentreCorrection::query()->create([
            'cisco_id' => (int) $validated['cisco_id'],
            'nom' => trim((string) $validated['nom']),
            'type_examen' => $validated['type_examen'],
            'centre_type' => $isEps ? 'EPS/GYM' : null,
            'is_eps_gym' => $isEps,
            'eps_capacity' => $isEps ? (int) ($validated['eps_capacity'] ?? 0) : null,
        ]);

        return back()->with('status', $isEps
            ? "Centre EPS/GYM {$validated['nom']} ajouté (candidats EPS saisis)."
            : 'Centre de correction ajouté.');
    }

    public function updateCentreCorrection(Request $request, CentreCorrection $centreCorrection): RedirectResponse
    {
        $validated = $request->validate([
            'cisco_id' => ['required', 'integer', 'exists:ciscos,id'],
            'nom' => ['required', 'string', 'max:255'],
            'type_examen' => ['required', 'in:'.self::TYPE_BEPC.','.self::TYPE_CEPE],
            'is_eps_gym' => ['nullable', 'boolean'],
            'centre_type' => ['nullable', 'string', 'in:EPS/GYM'],
            'eps_capacity' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ]);

        $isEps = (bool) ($request->boolean('is_eps_gym') || $request->input('centre_type') === 'EPS/GYM');

        $centreCorrection->update([
            'cisco_id' => (int) $validated['cisco_id'],
            'nom' => trim((string) $validated['nom']),
            'type_examen' => $validated['type_examen'],
            'centre_type' => $isEps ? 'EPS/GYM' : null,
            'is_eps_gym' => $isEps,
            'eps_capacity' => $isEps ? (int) ($validated['eps_capacity'] ?? 0) : null,
        ]);

        return back()->with('status', $isEps
            ? "Centre EPS/GYM {$validated['nom']} modifié (candidats EPS saisis)."
            : 'Centre de correction modifié.');
    }

    public function destroyCentreCorrection(CentreCorrection $centreCorrection): RedirectResponse
    {
        $centreName = $centreCorrection->nom;
        $typeExamen = $centreCorrection->type_examen;
        $centreCorrection->delete();

        return back()->with('status', "Centre de correction {$centreName} ({$typeExamen}) supprimé avec ses centres d'écrit et statistiques associées.");
    }

    public function storeDispatchingAxis(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'nom' => ['required', 'string', 'max:255'],
        ]);

        $axes = $this->parseConfiguredList((string) ($this->getGlobalSettings()->dispatching_axes ?? ''));
        $axes[] = trim((string) $validated['nom']);

        $this->persistConfiguredList('dispatching_axes', $axes);

        return back()->with('status', 'Axe de dispatching ajouté.');
    }

    public function updateDispatchingAxis(Request $request, int $index): RedirectResponse
    {
        $validated = $request->validate([
            'nom' => ['required', 'string', 'max:255'],
        ]);

        $axes = $this->parseConfiguredList((string) ($this->getGlobalSettings()->dispatching_axes ?? ''));
        if (! array_key_exists($index, $axes)) {
            return back()->withErrors(['dispatching_axes' => 'Axe introuvable.']);
        }

        $axes[$index] = trim((string) $validated['nom']);
        $this->persistConfiguredList('dispatching_axes', $axes);

        return back()->with('status', 'Axe de dispatching modifié.');
    }

    public function destroyDispatchingAxis(int $index): RedirectResponse
    {
        $axes = $this->parseConfiguredList((string) ($this->getGlobalSettings()->dispatching_axes ?? ''));
        if (! array_key_exists($index, $axes)) {
            return back()->withErrors(['dispatching_axes' => 'Axe introuvable.']);
        }

        unset($axes[$index]);
        $this->persistConfiguredList('dispatching_axes', $axes);

        return back()->with('status', 'Axe de dispatching supprimé.');
    }

    public function storeDispatchingDropPoint(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'nom' => ['required', 'string', 'max:255'],
        ]);

        $points = $this->parseConfiguredList((string) ($this->getGlobalSettings()->dispatching_drop_points ?? ''));
        $points[] = trim((string) $validated['nom']);

        $this->persistConfiguredList('dispatching_drop_points', $points);

        return back()->with('status', 'Point de largage ajouté.');
    }

    public function updateDispatchingDropPoint(Request $request, int $index): RedirectResponse
    {
        $validated = $request->validate([
            'nom' => ['required', 'string', 'max:255'],
        ]);

        $points = $this->parseConfiguredList((string) ($this->getGlobalSettings()->dispatching_drop_points ?? ''));
        if (! array_key_exists($index, $points)) {
            return back()->withErrors(['dispatching_drop_points' => 'Point de largage introuvable.']);
        }

        $points[$index] = trim((string) $validated['nom']);
        $this->persistConfiguredList('dispatching_drop_points', $points);

        return back()->with('status', 'Point de largage modifié.');
    }

    public function destroyDispatchingDropPoint(int $index): RedirectResponse
    {
        $points = $this->parseConfiguredList((string) ($this->getGlobalSettings()->dispatching_drop_points ?? ''));
        if (! array_key_exists($index, $points)) {
            return back()->withErrors(['dispatching_drop_points' => 'Point de largage introuvable.']);
        }

        unset($points[$index]);
        $this->persistConfiguredList('dispatching_drop_points', $points);

        return back()->with('status', 'Point de largage supprimé.');
    }

    public function storeCentreEcrit(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'centre_correction_id' => ['required', 'integer', 'exists:centre_corrections,id'],
            'nom' => ['required', 'string', 'max:255'],
            'type_examen' => ['required', 'in:'.self::TYPE_BEPC.','.self::TYPE_CEPE],
            'same_site_as_correction' => ['nullable', 'boolean'],
        ]);

        $centreCorrection = CentreCorrection::query()->findOrFail((int) $validated['centre_correction_id']);
        if ($centreCorrection->type_examen !== $validated['type_examen']) {
            return back()->withErrors([
                'type_examen' => 'Le type du centre d\'écrit doit correspondre au type du centre de correction.',
            ]);
        }

        CentreEcrit::query()->create([
            'centre_correction_id' => (int) $validated['centre_correction_id'],
            'nom' => trim((string) $validated['nom']),
            'type_examen' => $validated['type_examen'],
            'same_site_as_correction' => $request->boolean('same_site_as_correction'),
        ]);

        return back()->with('status', 'Centre d\'écrit ajouté.');
    }

    public function updateCentreEcrit(Request $request, CentreEcrit $centreEcrit): RedirectResponse
    {
        $validated = $request->validate([
            'centre_correction_id' => ['required', 'integer', 'exists:centre_corrections,id'],
            'nom' => ['required', 'string', 'max:255'],
            'type_examen' => ['required', 'in:'.self::TYPE_BEPC.','.self::TYPE_CEPE],
            'same_site_as_correction' => ['nullable', 'boolean'],
        ]);

        $centreCorrection = CentreCorrection::query()->findOrFail((int) $validated['centre_correction_id']);
        if ($centreCorrection->type_examen !== $validated['type_examen']) {
            return back()->withErrors([
                'type_examen' => 'Le type du centre d\'écrit doit correspondre au type du centre de correction.',
            ]);
        }

        $centreEcrit->update([
            'centre_correction_id' => (int) $validated['centre_correction_id'],
            'nom' => trim((string) $validated['nom']),
            'type_examen' => $validated['type_examen'],
            'same_site_as_correction' => $request->boolean('same_site_as_correction'),
        ]);

        return back()->with('status', 'Centre d\'écrit modifié.');
    }

    public function destroyCentreEcrit(CentreEcrit $centreEcrit): RedirectResponse
    {
        $centreName = $centreEcrit->nom;
        $typeExamen = $centreEcrit->type_examen;
        $centreEcrit->delete();

        return back()->with('status', "Centre d'écrit {$centreName} ({$typeExamen}) supprimé avec ses statistiques associées.");
    }

    private function getGlobalSettings(): GlobalSetting
    {
        $setting = GlobalSetting::query()->first();

        if ($setting) {
            return $setting;
        }

        return GlobalSetting::query()->create([
            'bepc_copy_margin_percent' => 5,
        ]);
    }

    private function parseConfiguredList(string $value): array
    {
        return collect(preg_split('/\r\n|\r|\n/', $value) ?: [])
            ->map(fn ($item) => trim((string) $item))
            ->filter(fn ($item) => $item !== '')
            ->unique()
            ->values()
            ->all();
    }

    private function persistConfiguredList(string $field, array $items): void
    {
        $normalized = collect($items)
            ->map(fn ($item) => trim((string) $item))
            ->filter(fn ($item) => $item !== '')
            ->unique()
            ->values()
            ->implode("\n");

        $this->getGlobalSettings()->update([
            $field => $normalized,
        ]);
    }

    private function parseSpecialCandidates(string $value, array $sallesDisponibles): array
    {
        if (trim($value) === '') {
            return [];
        }

        $sallesDisponibles = array_flip($sallesDisponibles);

        return collect(preg_split('/\r\n|\r|\n|;/', $value) ?: [])
            ->map(fn (string $line) => trim($line))
            ->filter(fn (string $line) => $line !== '')
            ->map(function (string $line) {
                $delimiter = str_contains($line, ',') ? ',' : (str_contains($line, '-') ? '-' : null);
                if ($delimiter === null) {
                    return null;
                }

                [$salleRaw, $handicapRaw] = array_pad(explode($delimiter, $line, 2), 2, '');
                $salle = (int) trim($salleRaw);
                $handicap = trim($handicapRaw);

                if ($salle <= 0 || $handicap === '') {
                    return null;
                }

                return [
                    'numero_salle' => $salle,
                    'type_handicap' => $handicap,
                ];
            })
            ->filter(fn ($item) => $item !== null && isset($sallesDisponibles[$item['numero_salle']]))
            ->unique(fn (array $item) => $item['numero_salle'].'|'.$item['type_handicap'])
            ->values()
            ->all();
    }

}

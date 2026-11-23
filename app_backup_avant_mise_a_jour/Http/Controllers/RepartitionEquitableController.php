<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Services\EnvelopePlanService;
use App\Services\EquitableSplitter;
use App\Services\Reports\ExamReportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Comptage des sujets (petites enveloppes) puis mise en grandes enveloppes :
 * groupes dynamiques, agents listés, centres répartis équitablement, suivi tracé et fiches imprimables.
 */
class RepartitionEquitableController extends Controller
{
    public function __construct(
        private readonly EnvelopePlanService $plans,
        private readonly ExamReportService $report,
    ) {
    }

    public function index(Request $request): View
    {
        [$annee, $type, $years] = $this->session($request);
        $centres = $this->plans->centres($annee, $type);
        $planId = $this->plans->planId($annee, $type, null, false);
        $stage = in_array($request->query('stage'), array_keys(EnvelopePlanService::STAGES), true) ? (string) $request->query('stage') : 'COMPTAGE';

        $filters = [
            'annee' => $annee, 'type_examen' => $type, 'stage' => $stage,
            'province' => trim((string) $request->query('province', '')),
            'dren' => trim((string) $request->query('dren', '')),
            'cisco' => trim((string) $request->query('cisco', '')),
            'centre_search' => trim((string) $request->query('centre_search', '')),
        ];

        // DREN avec leurs volumes (aide à l'équilibrage des groupes).
        $drenRows = [];
        foreach ($centres as $c) {
            $drenRows[$c['dren']] ??= ['dren' => $c['dren'], 'province' => $c['province'], 'centres' => 0, 'pe' => 0, 'ge' => 0, 'candidats' => 0];
            $drenRows[$c['dren']]['centres']++;
            $drenRows[$c['dren']]['pe'] += $c['pe'];
            $drenRows[$c['dren']]['ge'] += $c['ge'];
            $drenRows[$c['dren']]['candidats'] += $c['candidats'];
        }
        ksort($drenRows);

        $groups = [];
        $drenGroup = [];
        $agentStats = [];
        $tasksByAgent = [];
        $unassigned = collect();
        $totals = ['tasks' => 0, 'done' => 0, 'unassigned' => 0];

        if ($planId !== null) {
            foreach (DB::table('envelope_groups')->where('plan_id', $planId)->orderBy('position')->get() as $g) {
                $agents = DB::table('envelope_agents')->where('group_id', $g->id)->orderBy('position')->orderBy('id')->get();
                $groups[] = [
                    'id' => (int) $g->id, 'position' => (int) $g->position, 'name' => (string) $g->name,
                    'comptage' => $agents->where('stage', 'COMPTAGE')->pluck('name')->implode("\n"),
                    'ge' => $agents->where('stage', 'GE')->pluck('name')->implode("\n"),
                ];
            }
            $positionById = collect($groups)->pluck('position', 'id')->all();
            foreach (DB::table('envelope_group_drens')->where('plan_id', $planId)->get() as $row) {
                $drenGroup[$row->dren] = $positionById[$row->group_id] ?? 1;
            }

            $agentStats = $this->plans->agentStats($planId);

            $tasks = DB::table('envelope_tasks')->where('plan_id', $planId)->where('stage', $stage)
                ->when($filters['province'] !== '', fn ($q) => $q->where('province', $filters['province']))
                ->when($filters['dren'] !== '', fn ($q) => $q->where('dren', $filters['dren']))
                ->when($filters['cisco'] !== '', fn ($q) => $q->where('cisco', $filters['cisco']))
                ->when($filters['centre_search'] !== '', fn ($q) => $q->where('centre_ecrit', 'like', '%'.$filters['centre_search'].'%'))
                ->orderBy('dren')->orderBy('cisco')->orderBy('centre_ecrit')->orderBy('pe_from')
                ->get();
            foreach ($tasks as $t) {
                if ($t->agent_id === null) {
                    $unassigned->push($t);
                } else {
                    $tasksByAgent[$t->agent_id][] = $t;
                }
            }

            $counts = DB::table('envelope_tasks')->where('plan_id', $planId)->where('stage', $stage)
                ->selectRaw("COUNT(*) as n, SUM(CASE WHEN status = 'done' THEN 1 ELSE 0 END) as done, SUM(CASE WHEN agent_id IS NULL THEN 1 ELSE 0 END) as unassigned")->first();
            $totals = ['tasks' => (int) ($counts->n ?? 0), 'done' => (int) ($counts->done ?? 0), 'unassigned' => (int) ($counts->unassigned ?? 0)];
        }

        // Valeurs proposées pour l'impression et les filtres.
        $choices = [
            'provinces' => collect($centres)->pluck('province')->unique()->sort()->values()->all(),
            'drens' => array_keys($drenRows),
            'ciscos' => collect($centres)->pluck('cisco')->unique()->sort()->values()->all(),
        ];

        return view('repartition.equitable', [
            'filters' => $filters,
            'years' => $years,
            'planId' => $planId,
            'stage' => $stage,
            'stages' => EnvelopePlanService::STAGES,
            'stats' => [
                'centres' => count($centres),
                'candidats' => array_sum(array_column($centres, 'candidats')),
                'salles' => array_sum(array_column($centres, 'salles')),
                'pe' => array_sum(array_column($centres, 'pe')),
                'ge' => array_sum(array_column($centres, 'ge')),
            ],
            'drenRows' => array_values($drenRows),
            'groups' => $groups,
            'drenGroup' => $drenGroup,
            'agentStats' => $agentStats,
            'tasksByAgent' => $tasksByAgent,
            'unassigned' => $unassigned,
            'totals' => $totals,
            'choices' => $choices,
            'settings' => $this->plans->settings($planId),
            'groupLevels' => EquitableSplitter::GROUP_LEVELS,
            'agentLevels' => EquitableSplitter::AGENT_LEVELS,
            'preview' => ($planId !== null && $groups !== []) ? $this->plans->previewGroups($planId, $annee, $type) : [],
            'journal' => AuditLog::query()->with('user')->where('action', 'like', 'envelope_%')->orderByDesc('created_at')->limit(15)->get(),
        ]);
    }

    public function saveConfig(Request $request): RedirectResponse
    {
        [$annee, $type] = $this->session($request);
        $request->validate([
            'groups' => ['required', 'array', 'min:1', 'max:24'],
            'groups.*.name' => ['nullable', 'string', 'max:80'],
            'groups.*.comptage' => ['nullable', 'string', 'max:5000'],
            'groups.*.ge' => ['nullable', 'string', 'max:5000'],
            'group_mode' => ['nullable', 'in:auto,manual'],
            'group_level' => ['nullable', 'in:'.implode(',', array_keys(EquitableSplitter::GROUP_LEVELS))],
            'agent_level' => ['nullable', 'in:'.implode(',', array_keys(EquitableSplitter::AGENT_LEVELS))],
            'drens' => ['nullable', 'array'],
            'drens.*.name' => ['required_with:drens', 'string', 'max:160'],
            'drens.*.group' => ['nullable', 'integer', 'min:1', 'max:24'],
        ]);

        $drenGroups = [];
        foreach ((array) $request->input('drens', []) as $row) {
            if (! empty($row['name'])) {
                $drenGroups[(string) $row['name']] = max(1, (int) ($row['group'] ?? 1));
            }
        }

        $planId = $this->plans->planId($annee, $type, $request->user()?->id);
        $this->plans->saveConfig($planId, (array) $request->input('groups'), $drenGroups, [
            'group_mode' => (string) $request->input('group_mode', 'auto'),
            'group_level' => (string) $request->input('group_level', 'DREN'),
            'agent_level' => (string) $request->input('agent_level', 'PE'),
        ]);
        AuditLog::record($request, 'envelope_config', ['annee' => $annee, 'type' => $type, 'groupes' => count((array) $request->input('groups')), 'formation' => (string) $request->input('group_mode', 'auto').'/'.(string) $request->input('group_level', 'DREN'), 'agents' => (string) $request->input('agent_level', 'PE')]);

        $message = 'Groupes et agents enregistrés.';
        if ($request->boolean('generate')) {
            $summary = $this->plans->generate($planId, $annee, $type, false);
            AuditLog::record($request, 'envelope_repartition', ['annee' => $annee, 'type' => $type] + $summary);
            $message .= ' Centres répartis : '.$summary['created'].' tâche(s) créée(s)'
                .($summary['kept'] > 0 ? ', '.$summary['kept'].' déjà terminée(s) conservée(s)' : '')
                .($summary['unassigned'] > 0 ? ', '.$summary['unassigned'].' sans agent (ajoutez des agents au groupe)' : '').'.';
        }

        return redirect()->route('repartition.equitable', ['annee' => $annee, 'type_examen' => $type])->with('status', $message);
    }

    public function generate(Request $request): RedirectResponse
    {
        [$annee, $type] = $this->session($request);
        $planId = $this->plans->planId($annee, $type, $request->user()?->id);
        $force = $request->boolean('force');

        $summary = $this->plans->generate($planId, $annee, $type, $force);
        AuditLog::record($request, 'envelope_repartition', ['annee' => $annee, 'type' => $type, 'force' => $force] + $summary);

        return redirect()->route('repartition.equitable', ['annee' => $annee, 'type_examen' => $type, 'stage' => $request->input('stage', 'COMPTAGE')])
            ->with('status', 'Répartition terminée : '.$summary['created'].' tâche(s) créée(s)'
                .($summary['kept'] > 0 ? ', '.$summary['kept'].' terminée(s) conservée(s)' : '').'.');
    }

    public function updateTask(Request $request, int $task): RedirectResponse
    {
        $row = DB::table('envelope_tasks')->where('id', $task)->first();
        abort_unless($row, 404);

        $v = $request->validate([
            'action' => ['required', 'in:done,undo,reassign'],
            'value' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'note' => ['nullable', 'string', 'max:500'],
            'agent_id' => ['nullable', 'integer'],
        ]);

        $label = $row->centre_ecrit.' ('.($row->stage === 'GE' ? 'grandes enveloppes' : 'comptage').')';
        $now = now();

        if ($v['action'] === 'done') {
            $value = $v['value'] ?? ($row->stage === 'GE' ? $row->pe : $row->pe);
            DB::table('envelope_tasks')->where('id', $row->id)->update([
                'status' => 'done', 'done_pe' => (int) $value,
                'done_ge' => $row->stage === 'GE' ? (int) $row->ge : null,
                'done_at' => $now, 'done_by' => $request->user()?->name,
                'note' => $v['note'] ?? $row->note, 'updated_at' => $now,
            ]);
            AuditLog::record($request, 'envelope_valide', ['centre' => $label, 'prevu' => (int) $row->pe, 'constate' => (int) $value, 'agent_id' => $row->agent_id]);
            $message = 'Validé : '.$row->centre_ecrit.' ('.$value.' PE'.((int) $value !== (int) $row->pe ? ', prévu '.$row->pe : '').').';
        } elseif ($v['action'] === 'undo') {
            DB::table('envelope_tasks')->where('id', $row->id)->update([
                'status' => 'pending', 'done_pe' => null, 'done_ge' => null, 'done_at' => null, 'done_by' => null, 'updated_at' => $now,
            ]);
            AuditLog::record($request, 'envelope_annule', ['centre' => $label]);
            $message = 'Validation annulée : '.$row->centre_ecrit.'.';
        } else {
            $agent = DB::table('envelope_agents')->where('id', (int) ($v['agent_id'] ?? 0))
                ->where('group_id', $row->group_id)->where('stage', $row->stage)->first();
            if (! $agent) {
                return back()->withErrors(['task' => 'Choisissez un agent du même groupe et de la même étape.']);
            }
            $before = $row->agent_id ? (string) DB::table('envelope_agents')->where('id', $row->agent_id)->value('name') : 'non affecté';
            DB::table('envelope_tasks')->where('id', $row->id)->update(['agent_id' => $agent->id, 'updated_at' => $now]);
            AuditLog::record($request, 'envelope_reaffecte', ['centre' => $label, 'de' => $before, 'vers' => $agent->name]);
            $message = $row->centre_ecrit.' confié à '.$agent->name.'.';
        }

        return back()->with('status', $message);
    }

    /** Fiches imprimables : une par agent, ou récapitulatif pour l'administration. */
    public function print(Request $request): View|RedirectResponse
    {
        [$annee, $type] = $this->session($request);
        $planId = $this->plans->planId($annee, $type, null, false);
        if ($planId === null) {
            return redirect()->route('repartition.equitable', ['annee' => $annee, 'type_examen' => $type])
                ->withErrors(['plan' => 'Aucun plan : enregistrez d\'abord les groupes et agents, puis répartissez les centres.']);
        }

        $doc = $request->query('doc') === 'recap' ? 'recap' : 'fiches';
        $stage = in_array($request->query('stage'), array_keys(EnvelopePlanService::STAGES), true) ? (string) $request->query('stage') : 'COMPTAGE';
        $scope = in_array($request->query('scope'), ['group', 'dren', 'cisco', 'province'], true) ? (string) $request->query('scope') : 'all';
        $value = trim((string) $request->query('value', ''));

        $query = DB::table('envelope_tasks as t')
            ->leftJoin('envelope_agents as a', 'a.id', '=', 't.agent_id')
            ->join('envelope_groups as g', 'g.id', '=', 't.group_id')
            ->where('t.plan_id', $planId)
            ->select(['t.*', 'a.name as agent_name', 'a.position as agent_position', 'g.name as group_name', 'g.position as group_position']);
        if ($doc === 'fiches') {
            $query->where('t.stage', $stage);
        }
        if ($scope !== 'all' && $value !== '') {
            match ($scope) {
                'group' => $query->where('t.group_id', (int) $value),
                'dren' => $query->where('t.dren', $value),
                'cisco' => $query->where('t.cisco', $value),
                'province' => $query->where('t.province', $value),
            };
        }
        $rows = $query->orderBy('g.position')->orderBy('t.stage')->orderByRaw('a.position IS NULL')->orderBy('a.position')
            ->orderBy('t.dren')->orderBy('t.cisco')->orderBy('t.centre_ecrit')->orderBy('t.pe_from')->get();

        $scopeLabel = 'Toutes les zones';
        if ($scope !== 'all' && $value !== '') {
            $scopeLabel = match ($scope) {
                'group' => 'Groupe : '.(string) DB::table('envelope_groups')->where('id', (int) $value)->value('name'),
                'dren' => 'Région (DREN) : '.$value,
                'cisco' => 'CISCO : '.$value,
                'province' => 'Province : '.$value,
            };
        }

        // Une fiche par (groupe, étape, agent).
        $sheets = [];
        foreach ($rows as $r) {
            $key = $r->group_id.'|'.$r->stage.'|'.($r->agent_id ?? 0);
            $sheets[$key] ??= [
                'group' => (string) $r->group_name, 'stage' => (string) $r->stage,
                'agent' => $r->agent_name ?? 'NON AFFECTÉ', 'tasks' => [],
                'pe' => 0, 'ge' => 0, 'salles' => 0, 'candidats' => 0, 'done' => 0,
            ];
            $from = $r->pe_from ?? 1;
            $to = $r->pe_to ?? $r->pe;
            $r->pe_range = $r->pe > 0 ? ($from === $to ? 'PE'.$from : 'PE'.$from.' → PE'.$to) : '—';
            $r->detail_rows = $r->detail ? (json_decode((string) $r->detail, true) ?: []) : [];
            $r->partial = $r->pe_from !== null;
            $sheets[$key]['tasks'][] = $r;
            $sheets[$key]['pe'] += (int) $r->pe;
            $sheets[$key]['ge'] += (int) $r->ge;
            $sheets[$key]['salles'] += (int) $r->salles;
            $sheets[$key]['candidats'] += (int) $r->candidats;
            $sheets[$key]['done'] += $r->status === 'done' ? 1 : 0;
        }

        AuditLog::record($request, 'envelope_impression', ['doc' => $doc, 'stage' => $stage, 'scope' => $scopeLabel, 'fiches' => count($sheets)]);

        return view('repartition.equitable-fiches', [
            'doc' => $doc, 'stage' => $stage, 'stages' => EnvelopePlanService::STAGES,
            'annee' => $annee, 'type' => $type, 'scopeLabel' => $scopeLabel,
            'sheets' => array_values($sheets),
            'hasProgrammes' => $rows->contains(fn ($r) => $r->sujets_ps > 0 || $r->sujets_pe > 0),
            'back' => route('repartition.equitable', ['annee' => $annee, 'type_examen' => $type, 'stage' => $stage]),
            'printedAt' => now()->format('d/m/Y H:i'),
            'printedBy' => $request->user()?->name,
        ]);
    }

    // ---------------------------------------------------------------- privé

    /** @return array{0:string,1:string,2:array<int,string>} */
    private function session(Request $request): array
    {
        $years = $this->report->years();
        $annee = trim((string) $request->input('annee', ''));
        if ($annee === '' || ! in_array($annee, $years, true)) {
            $annee = $years[0] ?? '';
        }
        $type = strtoupper(trim((string) $request->input('type_examen', 'BEPC')));
        if (! in_array($type, ['BEPC', 'CEPE'], true)) {
            $type = 'BEPC';
        }

        return [$annee, $type, $years];
    }
}

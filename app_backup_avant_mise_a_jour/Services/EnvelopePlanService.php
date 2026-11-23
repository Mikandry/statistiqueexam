<?php

namespace App\Services;

use App\Services\Reports\ExamReportService;
use App\Services\Reports\ReportText;
use Illuminate\Support\Facades\DB;

/**
 * Répartition équitable du comptage des sujets (petites enveloppes, PE) et de la mise en grandes enveloppes (GE).
 *
 *  - Étape COMPTAGE : l'unité de travail est le PE (une par salle occupée) ; un agent peut recevoir une tranche
 *    « PE 9 → PE 15 » d'un centre : les parts sont égales à un PE près.
 *  - Étape GE : l'unité est la grande enveloppe (qui regroupe 3 PE en BEPC, 6 en CEPE).
 *  - Les groupes sont formés par découpage de la liste des centres (province > DREN > CISCO > centre) en parts égales ;
 *    on choisit où un groupe peut s'arrêter : fin de DREN, de CISCO, de centre, ou au PE près.
 *  - Dans un groupe, on choisit de même si un agent peut recevoir une partie de centre (PE), des centres entiers,
 *    des CISCO entières ou des DREN entières.
 */
class EnvelopePlanService
{
    public const STAGES = ['COMPTAGE' => 'Comptage (petites enveloppes)', 'GE' => 'Grandes enveloppes'];

    private const PE_PER_GE_BEPC = 3;
    private const PE_PER_GE_CEPE = 6;

    public function __construct(private readonly ExamReportService $report)
    {
    }

    /**
     * Centres d'une session avec leurs PE (une par salle occupée) et leurs GE.
     *
     * @return array<int,array<string,mixed>>
     */
    public function centres(string $annee, string $type): array
    {
        if ($annee === '') {
            return [];
        }

        $provinceByDren = [];
        foreach (DB::table('drens as d')->leftJoin('provinces as p', 'p.id', '=', 'd.province_id')->get(['d.nom as dren', 'd.province as legacy', 'p.nom as province']) as $r) {
            $provinceByDren[(string) $r->dren] = (string) ($r->province ?: ($r->legacy ?: 'Sans province'));
        }

        $out = [];
        foreach ($this->report->centreList($annee, $type) as $c) {
            $rooms = $c['room_sizes'] ?? [];
            $pe = $rooms !== [] ? count($rooms) : (int) $c['salles'];
            $out[] = [
                'id' => (int) $c['id'],
                'province' => $provinceByDren[$c['dren']] ?? 'Sans province',
                'dren' => (string) $c['dren'],
                'cisco' => (string) $c['cisco'],
                'centre_correction' => (string) $c['centre_correction'],
                'centre_ecrit' => (string) $c['centre_ecrit'],
                'salles' => $pe,
                'candidats' => (int) $c['candidats'],
                'rooms' => $rooms,
                'pe' => $pe,
                'ge' => count($this->geDistribution($pe, $type)),
                'sujets_ps' => (int) ($c['programmes']['PS'] ?? 0),
                'sujets_pe' => (int) ($c['programmes']['PE'] ?? 0),
            ];
        }
        usort($out, fn ($a, $b) => strcmp($a['province'].'|'.$a['dren'].'|'.$a['cisco'].'|'.$a['centre_ecrit'], $b['province'].'|'.$b['dren'].'|'.$b['cisco'].'|'.$b['centre_ecrit']));

        return $out;
    }

    /** Nombre de PE dans chaque grande enveloppe d'un centre. @return array<int,int> */
    public function geDistribution(int $pe, string $type): array
    {
        if ($pe <= 0) {
            return [];
        }
        if ($type === 'CEPE') {
            $groups = max(1, (int) ceil($pe / self::PE_PER_GE_CEPE));
            $distribution = array_fill(0, $groups, intdiv($pe, $groups));
            for ($i = 0; $i < $pe % $groups; $i++) {
                $distribution[$i]++;
            }

            return $distribution;
        }

        $distribution = array_fill(0, intdiv($pe, self::PE_PER_GE_BEPC), self::PE_PER_GE_BEPC);
        $rest = $pe % self::PE_PER_GE_BEPC;
        if ($rest === 2) {
            $distribution[] = 2;
        } elseif ($rest === 1) {
            if (count($distribution) > 0) {
                $distribution[count($distribution) - 1] = 2;
                $distribution[] = 2;
            } else {
                $distribution[] = 1;
            }
        }

        return $distribution;
    }

    public function planId(string $annee, string $type, ?int $userId = null, bool $create = true): ?int
    {
        $id = DB::table('envelope_plans')->where('annee', $annee)->where('type_examen', $type)->value('id');
        if ($id === null && $create) {
            $id = DB::table('envelope_plans')->insertGetId([
                'annee' => $annee, 'type_examen' => $type, 'created_by' => $userId, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $id === null ? null : (int) $id;
    }

    /** @return array{group_mode:string,group_level:string,agent_level:string} */
    public function settings(?int $planId): array
    {
        $row = $planId ? DB::table('envelope_plans')->where('id', $planId)->first() : null;
        $mode = (string) ($row->group_mode ?? 'auto');
        $groupLevel = (string) ($row->group_level ?? 'DREN');
        $agentLevel = (string) ($row->agent_level ?? 'PE');

        return [
            'group_mode' => in_array($mode, ['auto', 'manual'], true) ? $mode : 'auto',
            'group_level' => isset(EquitableSplitter::GROUP_LEVELS[$groupLevel]) ? $groupLevel : 'DREN',
            'agent_level' => isset(EquitableSplitter::AGENT_LEVELS[$agentLevel]) ? $agentLevel : 'PE',
        ];
    }

    /**
     * Enregistre réglages, groupes, agents et (en mode manuel) rattachement des DREN. Groupes et agents existants
     * sont mis à jour sur place : leurs tâches terminées sont conservées.
     *
     * @param  array<int,array{name?:string,comptage?:string,ge?:string}>  $groups
     * @param  array<string,int>  $drenGroups  nom de DREN => position du groupe (mode manuel)
     * @param  array{group_mode?:string,group_level?:string,agent_level?:string}  $settings
     */
    public function saveConfig(int $planId, array $groups, array $drenGroups, array $settings = []): void
    {
        DB::transaction(function () use ($planId, $groups, $drenGroups, $settings) {
            $clean = $this->settings($planId);
            foreach (['group_mode', 'group_level', 'agent_level'] as $key) {
                if (isset($settings[$key])) {
                    $clean[$key] = (string) $settings[$key];
                }
            }
            $clean = array_intersect_key($clean, array_flip(['group_mode', 'group_level', 'agent_level']));
            DB::table('envelope_plans')->where('id', $planId)->update($clean + ['updated_at' => now()]);

            $existing = DB::table('envelope_groups')->where('plan_id', $planId)->get()->keyBy('position');
            $idByPosition = [];

            foreach (array_values($groups) as $i => $group) {
                $position = $i + 1;
                $name = mb_substr(trim((string) ($group['name'] ?? '')) ?: 'Groupe '.$position, 0, 80);
                if (isset($existing[$position])) {
                    DB::table('envelope_groups')->where('id', $existing[$position]->id)->update(['name' => $name, 'updated_at' => now()]);
                    $groupId = (int) $existing[$position]->id;
                } else {
                    $groupId = (int) DB::table('envelope_groups')->insertGetId([
                        'plan_id' => $planId, 'position' => $position, 'name' => $name, 'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
                $idByPosition[$position] = $groupId;
                $this->syncAgents($planId, $groupId, 'COMPTAGE', $this->lines((string) ($group['comptage'] ?? '')));
                $this->syncAgents($planId, $groupId, 'GE', $this->lines((string) ($group['ge'] ?? '')));
            }

            DB::table('envelope_groups')->where('plan_id', $planId)->whereNotIn('position', array_keys($idByPosition) ?: [0])->delete();

            DB::table('envelope_group_drens')->where('plan_id', $planId)->delete();
            $rows = [];
            foreach ($drenGroups as $dren => $position) {
                if (isset($idByPosition[(int) $position]) && trim((string) $dren) !== '') {
                    $rows[] = ['plan_id' => $planId, 'group_id' => $idByPosition[(int) $position], 'dren' => (string) $dren, 'created_at' => now(), 'updated_at' => now()];
                }
            }
            if ($rows !== []) {
                DB::table('envelope_group_drens')->insert($rows);
            }
        });
    }

    /**
     * Aperçu des zones confiées à chaque groupe (sans rien enregistrer) : on voit quelles DREN / CISCO
     * (entières ou partielles) reviennent à chaque groupe et le nombre de PE et de GE.
     *
     * @return array<int,array{pe:int,ge:int,centres:int,zones:array<int,string>}> indexé par id de groupe
     */
    public function previewGroups(int $planId, string $annee, string $type): array
    {
        $centres = $this->centres($annee, $type);
        $settings = $this->settings($planId);
        $groupIds = DB::table('envelope_groups')->where('plan_id', $planId)->orderBy('position')->pluck('id')->map(fn ($id) => (int) $id)->all();
        $drenToGroup = DB::table('envelope_group_drens')->where('plan_id', $planId)->pluck('group_id', 'dren')->all();
        $out = [];
        foreach ($groupIds as $id) {
            $out[$id] = ['pe' => 0, 'ge' => 0, 'centres' => 0, 'zones' => [], '_seen' => []];
        }

        foreach (['COMPTAGE', 'GE'] as $stage) {
            $atoms = $this->atoms($centres, $stage, $type);
            $groupOf = $this->groupOfAtoms($atoms, $centres, $groupIds, $settings['group_mode'], $settings['group_level'], $drenToGroup);
            foreach ($atoms as $i => $atom) {
                $g = $groupOf[$i] ?? null;
                if ($g === null || ! isset($out[$g])) {
                    continue;
                }
                $out[$g][$stage === 'COMPTAGE' ? 'pe' : 'ge'] += $stage === 'COMPTAGE' ? $atom['w'] : 1;
                $out[$g]['_seen'][$atom['ci']] = true;
            }

            if ($stage === 'COMPTAGE') {
                $totals = [];
                foreach ($centres as $c) {
                    $totals['d'][$c['dren']] = ($totals['d'][$c['dren']] ?? 0) + $c['pe'];
                    $totals['c'][$c['dren'].'|'.$c['cisco']] = ($totals['c'][$c['dren'].'|'.$c['cisco']] ?? 0) + $c['pe'];
                }
                $perGroup = [];
                foreach ($atoms as $i => $atom) {
                    $g = $groupOf[$i] ?? null;
                    if ($g === null) {
                        continue;
                    }
                    $c = $centres[$atom['ci']];
                    $perGroup[$g]['d'][$c['dren']] = ($perGroup[$g]['d'][$c['dren']] ?? 0) + 1;
                    $perGroup[$g]['c'][$c['dren']][$c['cisco']] = ($perGroup[$g]['c'][$c['dren']][$c['cisco']] ?? 0) + 1;
                }
                foreach ($perGroup as $g => $data) {
                    if (! isset($out[$g])) {
                        continue;
                    }
                    foreach ($data['d'] as $dren => $count) {
                        if ($count === $totals['d'][$dren]) {
                            $out[$g]['zones'][] = $dren.' (entière)';

                            continue;
                        }
                        foreach ($data['c'][$dren] as $cisco => $n) {
                            $all = $totals['c'][$dren.'|'.$cisco];
                            $out[$g]['zones'][] = $dren.' › '.$cisco.($n === $all ? ' (entière)' : " ({$n} PE sur {$all})");
                        }
                    }
                }
            }
        }
        foreach ($out as $id => $row) {
            $out[$id]['centres'] = count($row['_seen']);
            unset($out[$id]['_seen']);
        }

        return $out;
    }

    /**
     * Répartit les centres : groupes d'abord, puis agents de chaque groupe, pour chaque étape.
     * Sans « force », les tâches déjà validées (dont l'agent et le groupe n'ont pas changé) sont conservées ;
     * seul le reste est redistribué, en tenant compte de ce que chaque agent a déjà fait.
     *
     * @return array{created:int,kept:int,unassigned:int,removed:int}
     */
    public function generate(int $planId, string $annee, string $type, bool $force = false): array
    {
        $summary = ['created' => 0, 'kept' => 0, 'unassigned' => 0, 'removed' => 0];
        $centres = $this->centres($annee, $type);
        $centreIndex = [];
        foreach ($centres as $i => $c) {
            $centreIndex[$c['id']] = $i;
        }
        $settings = $this->settings($planId);
        $groupIds = DB::table('envelope_groups')->where('plan_id', $planId)->orderBy('position')->pluck('id')->map(fn ($id) => (int) $id)->all();
        $drenToGroup = DB::table('envelope_group_drens')->where('plan_id', $planId)->pluck('group_id', 'dren')->all();
        $agents = DB::table('envelope_agents')->where('plan_id', $planId)->orderBy('position')->orderBy('id')->get();
        $agentsByKey = $agents->groupBy(fn ($a) => $a->group_id.'|'.$a->stage);
        $agentIds = $agents->pluck('id')->flip()->all();

        DB::transaction(function () use (&$summary, $planId, $type, $centres, $centreIndex, $settings, $groupIds, $drenToGroup, $agentsByKey, $agentIds, $force) {
            if ($force) {
                $summary['removed'] += DB::table('envelope_tasks')->where('plan_id', $planId)->delete();
            }
            $existing = DB::table('envelope_tasks')->where('plan_id', $planId)->get();

            foreach (array_keys(self::STAGES) as $stage) {
                $atoms = $this->atoms($centres, $stage, $type);
                $atomAt = [];
                foreach ($atoms as $i => $atom) {
                    $atomAt[$centres[$atom['ci']]['id'].'|'.$atom['k']] = $i;
                }
                $groupOf = $this->groupOfAtoms($atoms, $centres, $groupIds, $settings['group_mode'], $settings['group_level'], $drenToGroup);

                // Tâches validées : conservées seulement si tous leurs atomes sont toujours dans le même groupe.
                $covered = [];
                $kept = [];
                foreach ($existing->where('stage', $stage) as $task) {
                    $keep = $task->status === 'done' && $task->agent_id !== null && isset($agentIds[$task->agent_id]) && isset($centreIndex[$task->centre_ecrit_id]);
                    $taskAtoms = [];
                    if ($keep) {
                        $centre = $centres[$centreIndex[$task->centre_ecrit_id]];
                        $from = $stage === 'GE' ? ($task->ge_from ?? 1) : ($task->pe_from ?? 1);
                        $to = $stage === 'GE' ? ($task->ge_to ?? $task->ge) : ($task->pe_to ?? $task->pe);
                        for ($k = (int) $from; $k <= (int) $to; $k++) {
                            $idx = $atomAt[$centre['id'].'|'.$k] ?? null;
                            if ($idx === null || ($groupOf[$idx] ?? null) !== (int) $task->group_id || isset($covered[$idx])) {
                                $keep = false;
                                break;
                            }
                            $taskAtoms[] = $idx;
                        }
                    }
                    if ($keep && $taskAtoms !== []) {
                        foreach ($taskAtoms as $idx) {
                            $covered[$idx] = true;
                        }
                        $kept[] = $task;
                        $summary['kept']++;
                    } else {
                        DB::table('envelope_tasks')->where('id', $task->id)->delete();
                        $summary['removed']++;
                    }
                }

                foreach ($groupIds as $groupId) {
                    $sub = [];
                    foreach ($atoms as $i => $atom) {
                        if (($groupOf[$i] ?? null) === $groupId && ! isset($covered[$i])) {
                            $sub[] = $i;
                        }
                    }
                    if ($sub === []) {
                        continue;
                    }

                    $list = ($agentsByKey[$groupId.'|'.$stage] ?? collect())->values();
                    $agentOf = $this->agentOfAtoms($sub, $atoms, $centres, $list->all(), $kept, $groupId, $settings['agent_level']);

                    $run = null;
                    $rows = [];
                    $flush = function () use (&$run, &$rows, $centres, $stage, $type, $groupId, &$summary) {
                        if ($run !== null) {
                            $rows[] = $this->taskRow($centres[$run['ci']], $stage, $type, $groupId, $run['agent'], $run['k0'], $run['k1']);
                            if ($run['agent'] === null) {
                                $summary['unassigned']++;
                            }
                        }
                        $run = null;
                    };
                    foreach ($sub as $pos => $i) {
                        $atom = $atoms[$i];
                        $agent = $agentOf[$pos];
                        if ($run !== null && $run['agent'] === $agent && $run['ci'] === $atom['ci'] && $atom['k'] === $run['k1'] + 1) {
                            $run['k1'] = $atom['k'];
                        } else {
                            $flush();
                            $run = ['agent' => $agent, 'ci' => $atom['ci'], 'k0' => $atom['k'], 'k1' => $atom['k']];
                        }
                    }
                    $flush();

                    foreach ($rows as &$row) {
                        $row['plan_id'] = $planId;
                    }
                    unset($row);
                    foreach (array_chunk($rows, 200) as $chunk) {
                        DB::table('envelope_tasks')->insert($chunk);
                    }
                    $summary['created'] += count($rows);
                }
            }

            DB::table('envelope_plans')->where('id', $planId)->update(['generated_at' => now(), 'updated_at' => now()]);
        });

        return $summary;
    }

    /**
     * Charge par agent et par étape : centres, PE, GE, avancement.
     *
     * @return array<int,array<string,mixed>>
     */
    public function agentStats(int $planId): array
    {
        $tasks = DB::table('envelope_tasks')->where('plan_id', $planId)
            ->selectRaw("agent_id, group_id, stage, COUNT(DISTINCT centre_ecrit_id) as centres, COALESCE(SUM(pe),0) as pe, COALESCE(SUM(ge),0) as ge, COALESCE(SUM(candidats),0) as candidats, COUNT(*) as taches, SUM(CASE WHEN status = 'done' THEN 1 ELSE 0 END) as done, COALESCE(SUM(CASE WHEN status = 'done' THEN COALESCE(done_pe, pe) ELSE 0 END),0) as done_pe")
            ->groupBy('agent_id', 'group_id', 'stage')->get()
            ->keyBy(fn ($r) => ($r->agent_id ?? 0).'|'.$r->stage);

        $out = [];
        foreach (DB::table('envelope_agents')->where('plan_id', $planId)->orderBy('position')->orderBy('id')->get() as $agent) {
            $t = $tasks[$agent->id.'|'.$agent->stage] ?? null;
            $out[] = [
                'id' => (int) $agent->id, 'group_id' => (int) $agent->group_id, 'stage' => (string) $agent->stage, 'name' => (string) $agent->name,
                'centres' => (int) ($t->centres ?? 0), 'taches' => (int) ($t->taches ?? 0), 'pe' => (int) ($t->pe ?? 0), 'ge' => (int) ($t->ge ?? 0),
                'candidats' => (int) ($t->candidats ?? 0), 'done' => (int) ($t->done ?? 0), 'done_pe' => (int) ($t->done_pe ?? 0),
            ];
        }

        return $out;
    }

    /** @return array<int,string> noms uniques, un par ligne, dans l'ordre saisi */
    public function lines(string $text): array
    {
        $seen = [];
        $out = [];
        foreach (preg_split('/\r\n|\r|\n|;/', $text) ?: [] as $line) {
            $name = mb_substr(trim(preg_replace('/\s+/', ' ', $line) ?? $line), 0, 120);
            $key = ReportText::norm($name);
            if ($name !== '' && ! isset($seen[$key])) {
                $seen[$key] = true;
                $out[] = $name;
            }
        }

        return $out;
    }

    // ----------------------------------------------------------------- privé

    /** Atomes d'une étape : un par PE (comptage) ou un par grande enveloppe (GE). @return array<int,array{ci:int,k:int,w:int}> */
    private function atoms(array $centres, string $stage, string $type): array
    {
        $atoms = [];
        foreach ($centres as $ci => $c) {
            if ($c['pe'] <= 0) {
                continue;
            }
            if ($stage === 'COMPTAGE') {
                for ($k = 1; $k <= $c['pe']; $k++) {
                    $atoms[] = ['ci' => $ci, 'k' => $k, 'w' => 1];
                }
            } else {
                foreach ($this->geDistribution($c['pe'], $type) as $g => $size) {
                    $atoms[] = ['ci' => $ci, 'k' => $g + 1, 'w' => $size];
                }
            }
        }

        return $atoms;
    }

    /** Identifiant de bloc de chaque atome selon le niveau de coupure. @return array<int,string> */
    private function blockIds(array $indexes, array $atoms, array $centres, string $level): array
    {
        $ids = [];
        foreach ($indexes as $i) {
            $c = $centres[$atoms[$i]['ci']];
            $ids[] = match ($level) {
                'PE' => 'a'.$i,
                'CENTRE' => 'c'.$c['id'],
                'CISCO' => $c['dren'].'|'.$c['cisco'],
                default => $c['dren'],
            };
        }

        return $ids;
    }

    /** Groupe (id) de chaque atome. @return array<int,int|null> */
    private function groupOfAtoms(array $atoms, array $centres, array $groupIds, string $mode, string $level, array $drenToGroup): array
    {
        $result = [];
        if ($mode === 'manual' || $groupIds === []) {
            foreach ($atoms as $i => $atom) {
                $g = $drenToGroup[$centres[$atom['ci']]['dren']] ?? null;
                $result[$i] = $g !== null ? (int) $g : null;
            }

            return $result;
        }

        $all = array_keys($atoms);
        $chunks = EquitableSplitter::split(
            $this->blockIds($all, $atoms, $centres, $level),
            array_column($atoms, 'w'),
            array_fill(0, count($groupIds), 1)
        );
        foreach ($all as $i) {
            $result[$i] = $groupIds[$chunks[$i] ?? 0];
        }

        return $result;
    }

    /**
     * Agent de chaque atome restant d'un groupe (parallèle à $sub), ou null s'il n'y a aucun agent.
     * Les parts tiennent compte du travail déjà validé : un agent qui a déjà beaucoup fait reçoit moins.
     *
     * @param  array<int,int>  $sub  indices d'atomes
     * @return array<int,int|null>
     */
    private function agentOfAtoms(array $sub, array $atoms, array $centres, array $agents, array $kept, int $groupId, string $level): array
    {
        $k = count($agents);
        if ($k === 0) {
            return array_fill(0, count($sub), null);
        }

        $weights = array_map(fn ($i) => $atoms[$i]['w'], $sub);
        $remaining = array_sum($weights);
        $keptLoad = array_fill(0, $k, 0);
        $position = [];
        foreach ($agents as $j => $agent) {
            $position[(int) $agent->id] = $j;
        }
        foreach ($kept as $task) {
            if ((int) $task->group_id === $groupId && isset($position[(int) $task->agent_id])) {
                $keptLoad[$position[(int) $task->agent_id]] += (int) $task->pe;
            }
        }

        // Part restante de chaque agent = (cible égale) − (déjà fait), ramenée au travail qui reste.
        $target = (array_sum($keptLoad) + $remaining) / $k;
        $deficit = array_map(fn ($done) => max(0.0, $target - $done), $keptLoad);
        $sum = array_sum($deficit);
        $shares = $sum > 0 ? array_map(fn ($d) => $d / $sum * $remaining, $deficit) : array_fill(0, $k, $remaining / $k);

        $ids = $this->blockIds($sub, $atoms, $centres, $level);
        $chunks = $level === 'PE'
            ? EquitableSplitter::split($ids, $weights, $shares)
            : EquitableSplitter::balanceBlocks($ids, $weights, $shares);

        $out = [];
        foreach (array_keys($sub) as $pos) {
            $out[$pos] = (int) $agents[$chunks[$pos] ?? 0]->id;
        }

        return $out;
    }

    /** Ligne de tâche pour une tranche [k0, k1] de PE (comptage) ou de GE d'un centre. @return array<string,mixed> */
    private function taskRow(array $centre, string $stage, string $type, int $groupId, ?int $agentId, int $k0, int $k1): array
    {
        $rooms = $centre['rooms'];
        $detail = [];
        $row = [
            'group_id' => $groupId, 'stage' => $stage, 'agent_id' => $agentId, 'centre_ecrit_id' => $centre['id'],
            'province' => $centre['province'], 'dren' => $centre['dren'], 'cisco' => $centre['cisco'],
            'centre_correction' => $centre['centre_correction'], 'centre_ecrit' => $centre['centre_ecrit'],
            'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
            'pe_from' => null, 'pe_to' => null, 'ge_from' => null, 'ge_to' => null,
        ];

        if ($stage === 'COMPTAGE') {
            $candidats = 0;
            for ($k = $k0; $k <= $k1; $k++) {
                $room = $rooms[$k - 1] ?? [$k, 0];
                $candidats += (int) $room[1];
                $detail[] = ['pe' => $k, 'salle' => (int) $room[0], 'cand' => (int) $room[1]];
            }
            $peFrom = $k0;
            $peTo = $k1;
            $geCount = 0;
            $row['pe_from'] = $k0;
            $row['pe_to'] = $k1;
        } else {
            $distribution = $this->geDistribution($centre['pe'], $type);
            $peFrom = array_sum(array_slice($distribution, 0, $k0 - 1)) + 1;
            $peTo = array_sum(array_slice($distribution, 0, $k1));
            $candidats = 0;
            $cursor = $peFrom;
            for ($g = $k0; $g <= $k1; $g++) {
                $size = (int) ($distribution[$g - 1] ?? 0);
                $sum = 0;
                for ($p = $cursor; $p < $cursor + $size; $p++) {
                    $sum += (int) (($rooms[$p - 1] ?? [0, 0])[1]);
                }
                $detail[] = ['ge' => $g, 'pe_from' => $cursor, 'pe_to' => $cursor + $size - 1, 'pe' => $size, 'cand' => $sum];
                $candidats += $sum;
                $cursor += $size;
            }
            $geCount = $k1 - $k0 + 1;
            $row['ge_from'] = $k0;
            $row['ge_to'] = $k1;
            $row['pe_from'] = $peFrom;
            $row['pe_to'] = $peTo;
        }

        $whole = $peFrom === 1 && $peTo === $centre['pe'];

        return $row + [
            'salles' => $peTo - $peFrom + 1,
            'candidats' => $candidats,
            'pe' => $peTo - $peFrom + 1,
            'ge' => $geCount,
            'sujets_ps' => $whole ? $centre['sujets_ps'] : 0,
            'sujets_pe' => $whole ? $centre['sujets_pe'] : 0,
            'detail' => json_encode($detail, JSON_UNESCAPED_UNICODE),
        ];
    }

    private function syncAgents(int $planId, int $groupId, string $stage, array $names): void
    {
        $existing = DB::table('envelope_agents')->where('group_id', $groupId)->where('stage', $stage)->get()
            ->keyBy(fn ($a) => ReportText::norm((string) $a->name));
        $keep = [];
        foreach ($names as $position => $name) {
            $key = ReportText::norm($name);
            if (isset($existing[$key])) {
                DB::table('envelope_agents')->where('id', $existing[$key]->id)->update(['name' => $name, 'position' => $position, 'updated_at' => now()]);
                $keep[] = (int) $existing[$key]->id;
            } else {
                $keep[] = (int) DB::table('envelope_agents')->insertGetId([
                    'plan_id' => $planId, 'group_id' => $groupId, 'stage' => $stage, 'name' => $name,
                    'position' => $position, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
        DB::table('envelope_agents')->where('group_id', $groupId)->where('stage', $stage)->whereNotIn('id', $keep ?: [0])->delete();
    }
}

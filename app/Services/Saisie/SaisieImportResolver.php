<?php

namespace App\Services\Saisie;

use App\Models\CentreCorrection;
use App\Models\CentreEcrit;
use App\Models\Cisco;
use App\Models\Dren;
use App\Services\Reports\NameMatchingService;
use App\Services\Reports\ReportText;
use Illuminate\Support\Facades\DB;

/**
 * Rapproche les noms du canevas (DREN, CISCO, centre de correction, centre d'écrit, axe, point de largage)
 * de ceux de la base. Un nom inconnu n'est jamais deviné en silence : il faut une décision de l'utilisateur
 *  - « utiliser » un nom existant proposé (les plus ressemblants),
 *  - « ajouter » le nouvel élément (CISCO, centre de correction, centre d'écrit, axe, point ; jamais une DREN),
 *  - « ignorer » le centre.
 */
class SaisieImportResolver
{
    /** @var array<string,mixed>|null */
    private ?array $ref = null;

    public function __construct(private readonly NameMatchingService $matcher)
    {
    }

    /**
     * @param  array<string,mixed>  $block
     * @param  array<string,string>  $decisions  clé de décision => « use:ID » | « use:valeur » | « add » | « skip »
     * @param  array<int,string>  $axes
     * @param  array<int,string>  $points
     * @return array<string,mixed>
     */
    public function resolve(array $block, string $type, array $decisions, string $defaultAxe, string $defaultPoint, array $axes, array $points): array
    {
        $ref = $this->reference();
        $items = [];
        $names = $block['names'];
        $ids = ['dren' => null, 'cisco' => null, 'cc' => null, 'ce' => null];
        $parentNew = false;
        $blocked = false;

        // $dren = $this->level('dren', $names['dren'], $ref['drens'], 'root', $decisions, false, false, $blocked);
        $dren = $this->level('dren', $names['dren'], $ref['drens'], 'root', $decisions, true, false, $blocked);
        $parentNew = $dren['state'] === 'add'; // nouvelle DREN : sa CISCO, son centre de correction et son centre seront créés aussi
        $items[] = $dren;
        $ids['dren'] = $dren['id'];
        $blocked = $blocked || in_array($dren['state'], ['pending', 'skip', 'blocked'], true);

        $ciscoPool = $ids['dren'] !== null ? ($ref['ciscoByDren'][$ids['dren']] ?? []) : [];
        $cisco = $this->level('cisco', $names['cisco'], $ciscoPool, (string) $ids['dren'], $decisions, true, $parentNew, $blocked);
        $items[] = $cisco;
        $ids['cisco'] = $cisco['id'];
        $parentNew = $parentNew || $cisco['state'] === 'add';
        $blocked = $blocked || in_array($cisco['state'], ['pending', 'skip', 'blocked'], true);

        $ccName = (string) $names['cc'];
        $ceName = (string) $names['ce'];
        if ($ccName === '' && $ceName !== '' && $ids['cisco'] !== null && ! $parentNew && ! $blocked) {
            // Centre de correction non précisé : on cherche le centre d'écrit dans la CISCO.
            $found = $ref['ceByCisco'][$ids['cisco']][$type][ReportText::norm($ceName)] ?? [];
            if (count($found) === 1) {
                $ceId = (int) $found[0];
                $ids['cc'] = (int) $ref['ces'][$ceId]['cc_id'];
                $ids['ce'] = $ceId;
                $items[] = ['level' => 'cc', 'name' => (string) $ref['ccs'][$ids['cc']]['nom'], 'state' => 'ok', 'id' => $ids['cc'], 'key' => '', 'suggestions' => [], 'canAdd' => false, 'note' => 'déduit du centre d\'écrit'];
                $items[] = ['level' => 'ce', 'name' => $ceName, 'state' => 'ok', 'id' => $ceId, 'key' => '', 'suggestions' => [], 'canAdd' => false];

                return $this->finish($items, $ids, $block, $type, $decisions, $defaultAxe, $defaultPoint, $axes, $points, $ref);
            }
        }
        if ($ccName === '') {
            $ccName = $ceName; // convention : centre de correction sur le même site que le centre d'écrit
        }
        if ($ceName === '') {
            $ceName = $ccName;
        }

        $ccPool = $ids['cisco'] !== null ? ($ref['ccByCisco'][$ids['cisco']][$type] ?? []) : [];
        $cc = $this->level('cc', $ccName, $ccPool, (string) $ids['cisco'], $decisions, true, $parentNew, $blocked);
        $items[] = $cc;
        $ids['cc'] = $cc['id'];
        $parentNew = $parentNew || $cc['state'] === 'add';
        $blocked = $blocked || in_array($cc['state'], ['pending', 'skip', 'blocked'], true);

        $cePool = $ids['cc'] !== null ? ($ref['ceByCc'][$ids['cc']][$type] ?? []) : [];
        $ce = $this->level('ce', $ceName, $cePool, (string) $ids['cc'], $decisions, true, $parentNew, $blocked);
        $items[] = $ce;
        $ids['ce'] = $ce['id'];

        return $this->finish($items, $ids, $block, $type, $decisions, $defaultAxe, $defaultPoint, $axes, $points, $ref);
    }

    /**
     * Crée les éléments dont l'ajout a été confirmé (CISCO, centre de correction, centre d'écrit).
     *
     * @return array{dren:int,cisco:int,cc:int,ce:int}
     */
        public function materialize(array $resolved, array $block, string $type, array $provinceChoices = []): array
    {
        $ids = $resolved['ids'];
        $names = $block['names'];

        if ($ids['dren'] === null) {
            $provinceId = (int) ($provinceChoices[$resolved['items'][0]['key'] ?? ''] ?? 0);
            $ids['dren'] = (int) Dren::query()->firstOrCreate(['nom' => $names['dren']], ['province_id' => $provinceId > 0 ? $provinceId : null])->id;
        }
        $ccName = $names['cc'] !== '' ? $names['cc'] : $names['ce'];
        $ceName = $names['ce'] !== '' ? $names['ce'] : $names['cc'];

        if ($ids['cisco'] === null) {
            $ids['cisco'] = (int) Cisco::query()->firstOrCreate(['dren_id' => $ids['dren'], 'nom' => $names['cisco']])->id;
        }
        if ($ids['cc'] === null) {
            $ids['cc'] = (int) CentreCorrection::query()->firstOrCreate(
                ['cisco_id' => $ids['cisco'], 'nom' => $ccName, 'type_examen' => $type],
                ['is_eps_gym' => false, 'eps_capacity' => null]
            )->id;
        }
        if ($ids['ce'] === null) {
            $ids['ce'] = (int) CentreEcrit::query()->firstOrCreate(
                ['centre_correction_id' => $ids['cc'], 'nom' => $ceName, 'type_examen' => $type],
                ['same_site_as_correction' => false]
            )->id;
        }

        return ['dren' => (int) $ids['dren'], 'cisco' => (int) $ids['cisco'], 'cc' => (int) $ids['cc'], 'ce' => (int) $ids['ce']];
    }

    // ---------------------------------------------------------------- privé

    /** @return array<string,mixed> */
    private function finish(array $items, array $ids, array $block, string $type, array $decisions, string $defaultAxe, string $defaultPoint, array $axes, array $points, array $ref): array
    {
        $axe = $this->listValue('axe', (string) ($block['axe'] !== '' ? $block['axe'] : $defaultAxe), $axes, $decisions);
        $items[] = $axe['item'];

        $point = null;
        $ciscoName = $ids['cisco'] !== null ? (string) ($ref['ciscos'][$ids['cisco']]['nom'] ?? '') : (string) $block['names']['cisco'];
        if ($type === 'CEPE') {
            // Règle de la saisie : au CEPE, le point de largage est la CISCO.
            $pointValue = $ciscoName !== '' ? $ciscoName : (string) $block['names']['cisco'];
        } else {
            $point = $this->listValue('point', (string) ($block['point'] !== '' ? $block['point'] : $defaultPoint), $points, $decisions);
            $items[] = $point['item'];
            $pointValue = $point['value'];
        }

        $status = 'ready';
        if ($block['errors'] !== [] || ($block['empty_rooms'] ?? []) !== []) {
            $status = 'error';
        } elseif (array_filter($items, fn ($i) => $i['state'] === 'skip') !== []) {
            $status = 'skip';
        } elseif (array_filter($items, fn ($i) => in_array($i['state'], ['pending', 'blocked'], true)) !== []) {
            $status = 'pending';
        }

        return [
            'items' => $items,
            'ids' => $ids,
            'status' => $status,
            'axe' => $axe['value'],
            'axe_add' => $axe['add'],
            'point' => $pointValue,
            'point_add' => $point['add'] ?? false,
        ];
    }

    /**
     * @param  array<int,string>  $pool  id => nom des candidats (frères)
     * @return array<string,mixed>
     */
    private function level(string $level, string $name, array $pool, string $parentKey, array $decisions, bool $canAdd, bool $parentNew, bool $blocked): array
    {
        $item = ['level' => $level, 'name' => $name, 'state' => 'pending', 'id' => null, 'key' => md5($level.'|'.$parentKey.'|'.ReportText::norm($name)), 'suggestions' => [], 'canAdd' => $canAdd];

        if ($blocked) {
            return ['state' => 'blocked'] + $item;
        }
        if ($parentNew) {
            return ['state' => 'add'] + $item; // le parent sera créé : ses enfants aussi
        }
        if (trim($name) === '') {
            return ['state' => 'pending', 'canAdd' => false] + $item;
        }

        $norm = ReportText::norm($name);
        foreach ($pool as $id => $nom) {
            if (ReportText::norm((string) $nom) === $norm) {
                return ['state' => 'ok', 'id' => (int) $id] + $item;
            }
        }

        $decision = $decisions[$item['key']] ?? '';
        if ($decision === 'skip') {
            return ['state' => 'skip'] + $item;
        }
        if ($decision === 'add' && $canAdd) {
            return ['state' => 'add'] + $item;
        }
        if (str_starts_with($decision, 'use:') && isset($pool[(int) substr($decision, 4)])) {
            return ['state' => 'matched', 'id' => (int) substr($decision, 4)] + $item;
        }

        $scored = [];
        foreach ($pool as $id => $nom) {
            $score = $this->matcher->similarity($name, (string) $nom);
            if ($score >= 45.0) {
                $scored[] = ['id' => (int) $id, 'label' => (string) $nom, 'score' => $score];
            }
        }
        usort($scored, fn ($a, $b) => $b['score'] <=> $a['score']);
        $item['suggestions'] = array_slice($scored, 0, 4);
        if ($item['suggestions'] === []) {
            // Aucun nom ressemblant : on propose la liste du même niveau (limitée).
            $item['suggestions'] = array_slice(array_map(fn ($id, $nom) => ['id' => (int) $id, 'label' => (string) $nom, 'score' => 0.0], array_keys($pool), $pool), 0, 60);
        }

        return $item;
    }

    /**
     * Axe ou point de largage : doit appartenir à la liste configurée (sinon confirmation).
     *
     * @return array{item:array<string,mixed>,value:string,add:bool}
     */
    private function listValue(string $level, string $value, array $list, array $decisions): array
    {
        $item = ['level' => $level, 'name' => $value, 'state' => 'pending', 'id' => null, 'key' => md5($level.'|'.ReportText::norm($value)), 'suggestions' => [], 'canAdd' => $value !== ''];
        $norm = ReportText::norm($value);
        foreach ($list as $entry) {
            if ($norm !== '' && ReportText::norm($entry) === $norm) {
                $item['state'] = 'ok';

                return ['item' => $item, 'value' => (string) $entry, 'add' => false];
            }
        }

        $decision = $decisions[$item['key']] ?? '';
        if ($decision === 'skip') {
            $item['state'] = 'skip';

            return ['item' => $item, 'value' => $value, 'add' => false];
        }
        if ($decision === 'add' && $value !== '') {
            $item['state'] = 'add';

            return ['item' => $item, 'value' => $value, 'add' => true];
        }
        if (str_starts_with($decision, 'use:') && in_array(substr($decision, 4), $list, true)) {
            $item['state'] = 'matched';

            return ['item' => $item, 'value' => substr($decision, 4), 'add' => false];
        }

        $scored = [];
        foreach ($list as $entry) {
            $score = $value !== '' ? $this->matcher->similarity($value, (string) $entry) : 0.0;
            $scored[] = ['id' => null, 'label' => (string) $entry, 'score' => $score];
        }
        usort($scored, fn ($a, $b) => $b['score'] <=> $a['score']);
        $item['suggestions'] = $scored;

        return ['item' => $item, 'value' => '', 'add' => false];
    }

    /** @return array<string,mixed> */
    private function reference(): array
    {
        if ($this->ref !== null) {
            return $this->ref;
        }

        $ref = ['drens' => [], 'ciscos' => [], 'ciscoByDren' => [], 'ccs' => [], 'ccByCisco' => [], 'ces' => [], 'ceByCc' => [], 'ceByCisco' => []];
        foreach (DB::table('drens')->orderBy('nom')->get(['id', 'nom']) as $r) {
            $ref['drens'][(int) $r->id] = (string) $r->nom;
        }
        foreach (DB::table('ciscos')->orderBy('nom')->get(['id', 'dren_id', 'nom']) as $r) {
            $ref['ciscos'][(int) $r->id] = ['dren_id' => (int) $r->dren_id, 'nom' => (string) $r->nom];
            $ref['ciscoByDren'][(int) $r->dren_id][(int) $r->id] = (string) $r->nom;
        }
        foreach (DB::table('centre_corrections')->orderBy('nom')->get(['id', 'cisco_id', 'nom', 'type_examen']) as $r) {
            $ref['ccs'][(int) $r->id] = ['cisco_id' => (int) $r->cisco_id, 'nom' => (string) $r->nom, 'type' => (string) $r->type_examen];
            $ref['ccByCisco'][(int) $r->cisco_id][(string) $r->type_examen][(int) $r->id] = (string) $r->nom;
        }
        foreach (DB::table('centre_ecrits')->orderBy('nom')->get(['id', 'centre_correction_id', 'nom', 'type_examen']) as $r) {
            $ref['ces'][(int) $r->id] = ['cc_id' => (int) $r->centre_correction_id, 'nom' => (string) $r->nom, 'type' => (string) $r->type_examen];
            $ref['ceByCc'][(int) $r->centre_correction_id][(string) $r->type_examen][(int) $r->id] = (string) $r->nom;
            $ciscoId = $ref['ccs'][(int) $r->centre_correction_id]['cisco_id'] ?? null;
            if ($ciscoId !== null) {
                $ref['ceByCisco'][$ciscoId][(string) $r->type_examen][ReportText::norm((string) $r->nom)][] = (int) $r->id;
            }
        }

        return $this->ref = $ref;
    }
}

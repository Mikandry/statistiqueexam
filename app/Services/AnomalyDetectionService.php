<?php

namespace App\Services;

use App\Models\GlobalSetting;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Détecte les anomalies de saisie dans repartition_salles : point/axe manquant ou hors liste,
 * saisie incohérente d'un même centre, effectifs douteux.
 *
 * Une « anomalie » = un centre d'écrit pour une année, avec un type et un message.
 * Les doublons de noms et les suppressions sont traités ailleurs (ReferenceManagementController / journal).
 */
class AnomalyDetectionService
{
    /** Au-delà, l'effectif d'une salle est signalé comme douteux (faute de frappe probable : 250 au lieu de 25). */
    public const EFFECTIF_SALLE_MAX = 80;

    public const CEPE_KEY = 'TOTAL';

    public const TYPES = [
        'point_manquant' => ['label' => 'Point de largage manquant', 'severity' => 'red'],
        'axe_manquant' => ['label' => 'Axe manquant', 'severity' => 'red'],
        'incoherence' => ['label' => 'Saisie incohérente (axe/point multiples)', 'severity' => 'red'],
        'point_hors_liste' => ['label' => 'Point hors liste configurée', 'severity' => 'amber'],
        'axe_hors_liste' => ['label' => 'Axe hors liste configurée', 'severity' => 'amber'],
        'point_cepe' => ['label' => 'CEPE : point ≠ CISCO', 'severity' => 'amber'],
        'effectif_eleve' => ['label' => 'Effectif de salle inhabituel', 'severity' => 'amber'],
        'effectif_nul' => ['label' => 'Centre à effectif total nul', 'severity' => 'amber'],
    ];

    /**
     * @return Collection<int, array<string,mixed>>
     */
    public function detect(): Collection
    {
        $settings = GlobalSetting::query()->first();
        $knownPoints = $this->parseList((string) ($settings->dispatching_drop_points ?? ''));
        $knownAxes = $this->parseList((string) ($settings->dispatching_axes ?? ''));

        $cursor = DB::table('repartition_salles as rs')
            ->join('centre_ecrits as ce', 'ce.id', '=', 'rs.centre_ecrit_id')
            ->join('centre_corrections as cc', 'cc.id', '=', 'ce.centre_correction_id')
            ->join('ciscos as cs', 'cs.id', '=', 'cc.cisco_id')
            ->leftJoin('drens as d', 'd.id', '=', 'cs.dren_id')
            ->select([
                'rs.id', 'rs.centre_ecrit_id', 'rs.annee', 'rs.langue', 'rs.numero_salle', 'rs.effectif',
                'rs.axe_dispatching', 'rs.point_largage', 'rs.saisi_par',
                'ce.nom as centre', 'cs.nom as cisco', 'd.nom as dren',
            ])
            ->orderBy('rs.id')
            ->cursor();

        $groups = [];
        foreach ($cursor as $row) {
            $key = $row->centre_ecrit_id.'|'.$row->annee;
            $groups[$key] ??= [
                'centre_ecrit_id' => (int) $row->centre_ecrit_id,
                'annee' => (string) $row->annee,
                'centre' => (string) $row->centre,
                'cisco' => (string) $row->cisco,
                'dren' => (string) ($row->dren ?? '-'),
                'saisi_par' => (string) $row->saisi_par,
                'axes' => [],
                'points' => [],
                'total' => 0,
                'cepe' => false,
                'high' => [],
            ];

            $axe = trim((string) $row->axe_dispatching);
            $point = trim((string) $row->point_largage);
            $groups[$key]['axes'][$axe] = true;
            $groups[$key]['points'][$point] = true;
            $groups[$key]['total'] += (int) $row->effectif;
            $groups[$key]['cepe'] = $groups[$key]['cepe'] || $row->langue === self::CEPE_KEY;
            if ((int) $row->effectif > self::EFFECTIF_SALLE_MAX) {
                $groups[$key]['high'][] = 'salle '.$row->numero_salle.' ('.$row->langue.') = '.(int) $row->effectif;
            }
        }

        $anomalies = collect();
        foreach ($groups as $g) {
            $axes = array_keys($g['axes']);
            $points = array_keys($g['points']);
            $realAxes = array_values(array_filter($axes, fn ($v) => $v !== ''));
            $realPoints = array_values(array_filter($points, fn ($v) => $v !== ''));
            $base = [
                'centre_ecrit_id' => $g['centre_ecrit_id'],
                'annee' => $g['annee'],
                'centre' => $g['centre'],
                'cisco' => $g['cisco'],
                'dren' => $g['dren'],
                'saisi_par' => $g['saisi_par'],
                'axe' => implode(' | ', $realAxes),
                'point' => implode(' | ', $realPoints),
            ];

            if ($realPoints === []) {
                $anomalies->push($base + $this->meta('point_manquant', 'Aucun point de largage enregistré pour ce centre.'));
            }
            if ($realAxes === []) {
                $anomalies->push($base + $this->meta('axe_manquant', 'Aucun axe de dispatching enregistré pour ce centre.'));
            }
            if (count($realAxes) > 1 || count($realPoints) > 1 || (in_array('', $points, true) && $realPoints !== [])) {
                $anomalies->push($base + $this->meta('incoherence', 'Les salles de ce centre n\'ont pas toutes le même axe/point : '
                    .'axes = '.($base['axe'] ?: '∅').' ; points = '.($base['point'] ?: '∅').'.'));
            }

            if (count($realPoints) === 1) {
                $point = $realPoints[0];
                if ($g['cepe']) {
                    // Règle de saisie : pour le CEPE, le point de largage est la CISCO.
                    if (mb_strtolower($point) !== mb_strtolower($g['cisco'])) {
                        $anomalies->push($base + $this->meta('point_cepe', "Point « {$point} » différent de la CISCO « {$g['cisco']} »."));
                    }
                } elseif ($knownPoints !== [] && ! in_array(mb_strtolower($point), array_map('mb_strtolower', $knownPoints), true)) {
                    $anomalies->push($base + $this->meta('point_hors_liste', "« {$point} » n'est pas dans la liste des points de largage (faute de frappe ou point ajouté en « Autre »)."));
                }
            }
            if (count($realAxes) === 1 && $knownAxes !== []
                && ! in_array(mb_strtolower($realAxes[0]), array_map('mb_strtolower', $knownAxes), true)) {
                $anomalies->push($base + $this->meta('axe_hors_liste', "« {$realAxes[0]} » n'est pas dans la liste des axes configurés."));
            }

            if ($g['high'] !== []) {
                $anomalies->push($base + $this->meta('effectif_eleve', 'Effectif supérieur à '.self::EFFECTIF_SALLE_MAX.' : '.implode(' ; ', array_slice($g['high'], 0, 4)).(count($g['high']) > 4 ? '…' : '')));
            }
            if ($g['total'] === 0) {
                $anomalies->push($base + $this->meta('effectif_nul', 'Le centre est saisi mais le total des candidats est 0.'));
            }
        }

        return $anomalies
            ->sortBy([['dren', 'asc'], ['cisco', 'asc'], ['centre', 'asc']])
            ->values();
    }

    /** @return array{type:string,label:string,severity:string,detail:string} */
    private function meta(string $type, string $detail): array
    {
        return [
            'type' => $type,
            'label' => self::TYPES[$type]['label'],
            'severity' => self::TYPES[$type]['severity'],
            'detail' => $detail,
        ];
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

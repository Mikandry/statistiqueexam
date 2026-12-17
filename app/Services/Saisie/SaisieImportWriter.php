<?php

namespace App\Services\Saisie;

use App\Models\GlobalSetting;
use App\Models\RepartitionSalle;
use App\Services\BepcInscriptionConfig;
use Illuminate\Support\Facades\DB;

/**
 * Enregistre un centre importé exactement comme la saisie manuelle : mêmes tables, mêmes lignes
 * (un TOTAL par salle au CEPE ; TOTAL_BEPC par salle + détail par programme + étrangers au BEPC),
 * salles indisponibles sans aucune ligne, dispatching (axe et point de largage) sur chaque ligne.
 */
class SaisieImportWriter
{
    private const FOREIGN = 'Etranger (anglais obligatoire)';

    public function __construct(private readonly BepcInscriptionConfig $config)
    {
    }

    /** @return int nombre de candidats enregistrés */
    public function save(int $centreId, string $annee, string $type, array $block, string $axe, string $point, string $by): int
    {
        $detail = $type === 'BEPC' && $this->config->isEnabled();
        $candidats = 0;

        DB::transaction(function () use ($centreId, $annee, $type, $block, $axe, $point, $by, $detail, &$candidats) {
            // Remplace la saisie précédente du centre pour l'année (comme la saisie manuelle).
            RepartitionSalle::query()->where('centre_ecrit_id', $centreId)->where('annee', $annee)->where('langue', '!=', self::FOREIGN)->delete();
            DB::table('repartition_salles_specifiques')->where('centre_ecrit_id', $centreId)->where('annee', $annee)->delete();
            DB::table('repartition_salle_categories')->where('centre_ecrit_id', $centreId)->where('annee', $annee)->delete();
            if ($type === 'BEPC') {
                RepartitionSalle::query()->where('centre_ecrit_id', $centreId)->where('annee', $annee)->where('langue', self::FOREIGN)->delete();
            }

            $now = now();
            $categoryRows = [];
            foreach ($block['rooms'] as $room => $data) {
                if ($data['unavailable']) {
                    continue;
                }
                $room = (int) $room;
                $candidats += (int) $data['total'];

                RepartitionSalle::updateOrCreate(
                    ['centre_ecrit_id' => $centreId, 'annee' => $annee, 'langue' => $type === 'CEPE' ? 'TOTAL' : RepartitionSalle::BEPC_TOTAL_KEY, 'numero_salle' => $room],
                    ['effectif' => (int) $data['total'], 'eps_inapt_effectif' => 0, 'saisi_par' => $by, 'axe_dispatching' => $axe, 'point_largage' => $point]
                );

                if ($type === 'BEPC' && (int) $data['foreign'] > 0) {
                    RepartitionSalle::updateOrCreate(
                        ['centre_ecrit_id' => $centreId, 'annee' => $annee, 'langue' => self::FOREIGN, 'numero_salle' => $room],
                        ['effectif' => (int) $data['foreign'], 'eps_inapt_effectif' => 0, 'saisi_par' => $by, 'axe_dispatching' => $axe, 'point_largage' => $point]
                    );
                }

                if ($detail) {
                    foreach ($data['values'] as $code => $count) {
                        if ((int) $count > 0) {
                            $categoryRows[] = [
                                'centre_ecrit_id' => $centreId, 'annee' => $annee, 'numero_salle' => $room, 'categorie' => (string) $code,
                                'effectif' => (int) $count, 'saisi_par' => $by, 'created_at' => $now, 'updated_at' => $now,
                            ];
                        }
                    }
                }
            }
            if ($categoryRows !== []) {
                DB::table('repartition_salle_categories')->insert($categoryRows);
            }
        });

        return $candidats;
    }

    /** Ajoute une valeur à une liste configurée (axes ou points de largage), une ligne par valeur. */
    public function appendConfigured(string $column, string $value): void
    {
        $value = trim($value);
        if ($value === '' || ! in_array($column, ['dispatching_axes', 'dispatching_drop_points'], true)) {
            return;
        }
        $setting = GlobalSetting::query()->first() ?? GlobalSetting::query()->create(['bepc_copy_margin_percent' => 5]);
        $lines = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string) $setting->{$column}) ?: [])));
        foreach ($lines as $line) {
            if (mb_strtolower($line) === mb_strtolower($value)) {
                return;
            }
        }
        $lines[] = $value;
        $setting->update([$column => implode("\n", $lines)]);
    }
}

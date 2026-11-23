<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\CentreEcrit;
use App\Models\CorrectionRequest;
use App\Models\RepartitionSalle;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Corrections appliquées par l'administrateur sur les données saisies.
 * Point d'entrée unique : les écrans Statistiques, Dispatching et Anomalies passent tous par ici,
 * ce qui garantit que chaque correction est tracée dans le journal (AuditLog).
 */
class StatCorrectionService
{
    public const MAX_EFFECTIF = 1000;

    /** Modifie l'effectif d'une salle et trace l'ancienne valeur. */
    public function updateEffectif(Request $request, RepartitionSalle $stat, int $effectif, string $source = 'admin'): void
    {
        $this->assertEffectif($effectif);
        $old = (int) $stat->effectif;
        if ($old === $effectif) {
            return;
        }

        $stat->update(['effectif' => $effectif]);

        AuditLog::record($request, 'admin_modification_effectif', $this->centreMeta($stat->centre_ecrit_id, $stat->annee) + [
            'salle_id' => (int) $stat->id,
            'numero_salle' => (int) $stat->numero_salle,
            'langue' => (string) $stat->langue,
            'ancien' => $old,
            'nouveau' => $effectif,
            'source' => $source,
        ]);
    }

    /**
     * Modifie l'axe et/ou le point de largage de toutes les lignes d'un centre (pour une année).
     *
     * @return int nombre de lignes modifiées
     */
    public function updateDispatch(Request $request, int $centreEcritId, ?string $annee, ?string $axe, ?string $point, string $source = 'admin'): int
    {
        $axe = $axe !== null ? trim($axe) : null;
        $point = $point !== null ? trim($point) : null;
        $changes = [];
        if ($axe !== null && $axe !== '') {
            $changes['axe_dispatching'] = $axe;
        }
        if ($point !== null && $point !== '') {
            $changes['point_largage'] = $point;
        }
        if ($changes === []) {
            throw new InvalidArgumentException('Aucun axe ou point de largage fourni.');
        }

        $query = RepartitionSalle::query()->where('centre_ecrit_id', $centreEcritId);
        if ($annee !== null && $annee !== '') {
            $query->where('annee', $annee);
        }

        $before = (clone $query)->get(['axe_dispatching', 'point_largage']);
        $oldAxes = $before->pluck('axe_dispatching')->filter()->unique()->values()->all();
        $oldPoints = $before->pluck('point_largage')->filter()->unique()->values()->all();

        $count = $query->update($changes);

        if ($count > 0) {
            AuditLog::record($request, 'admin_changement_dispatching_centre', $this->centreMeta($centreEcritId, $annee) + [
                'ancien_axe' => implode(' | ', $oldAxes),
                'nouvel_axe' => $changes['axe_dispatching'] ?? null,
                'ancien_point' => implode(' | ', $oldPoints),
                'nouveau_point' => $changes['point_largage'] ?? null,
                'lignes' => $count,
                'source' => $source,
            ]);
        }

        return $count;
    }

    /**
     * Efface les statistiques d'un centre (toutes années, ou une seule) et garde une trace
     * chiffrée de ce qui a été perdu (nombre de lignes, candidats).
     *
     * @return int nombre de lignes supprimées
     */
    public function deleteCentreStats(Request $request, int $centreEcritId, ?string $annee = null, string $source = 'admin'): int
    {
        $query = RepartitionSalle::query()->where('centre_ecrit_id', $centreEcritId);
        if ($annee !== null && $annee !== '') {
            $query->where('annee', $annee);
        }

        $summary = (clone $query)->selectRaw('COUNT(*) as lignes, COALESCE(SUM(effectif), 0) as candidats')->first();
        $meta = $this->centreMeta($centreEcritId, $annee) + [
            'lignes' => (int) ($summary->lignes ?? 0),
            'candidats' => (int) ($summary->candidats ?? 0),
            'source' => $source,
        ];

        $deleted = $query->delete();

        // Le détail par programme (PS / PE) disparaît avec la saisie du centre.
        $categories = DB::table('repartition_salle_categories')->where('centre_ecrit_id', $centreEcritId);
        if ($annee !== null && $annee !== '') {
            $categories->where('annee', $annee);
        }
        $categories->delete();

        if ($deleted > 0) {
            AuditLog::record($request, 'admin_suppression_stats_centre', $meta);
        }

        return $deleted;
    }

    /**
     * Applique une demande de correction.
     * Lève InvalidArgumentException si la demande n'est plus applicable (données déjà modifiées/supprimées).
     */
    public function approve(Request $request, CorrectionRequest $correction, ?string $adminNote = null): void
    {
        if (! $correction->isPending()) {
            throw new InvalidArgumentException('Cette demande a déjà été traitée.');
        }

        DB::transaction(function () use ($request, $correction, $adminNote) {
            switch ($correction->type) {
                case CorrectionRequest::TYPE_EFFECTIF:
                    $stat = RepartitionSalle::query()->find($correction->repartition_salle_id);
                    if (! $stat) {
                        throw new InvalidArgumentException('La salle concernée n\'existe plus : refusez la demande ou corrigez manuellement.');
                    }
                    if (! is_numeric($correction->new_value)) {
                        throw new InvalidArgumentException('Le nouvel effectif demandé est invalide.');
                    }
                    $this->updateEffectif($request, $stat, (int) $correction->new_value, 'demande_utilisateur');
                    break;

                case CorrectionRequest::TYPE_POINT:
                case CorrectionRequest::TYPE_AXE:
                    if (! $correction->centre_ecrit_id) {
                        throw new InvalidArgumentException('Le centre concerné n\'existe plus.');
                    }
                    $isPoint = $correction->type === CorrectionRequest::TYPE_POINT;
                    $count = $this->updateDispatch(
                        $request,
                        (int) $correction->centre_ecrit_id,
                        $correction->annee,
                        $isPoint ? null : $correction->new_value,
                        $isPoint ? $correction->new_value : null,
                        'demande_utilisateur'
                    );
                    if ($count === 0) {
                        throw new InvalidArgumentException('Aucune donnée saisie à modifier pour ce centre.');
                    }
                    break;

                case CorrectionRequest::TYPE_SUPPRESSION:
                    if (! $correction->centre_ecrit_id) {
                        throw new InvalidArgumentException('Le centre concerné n\'existe plus.');
                    }
                    if ($this->deleteCentreStats($request, (int) $correction->centre_ecrit_id, $correction->annee, 'demande_utilisateur') === 0) {
                        throw new InvalidArgumentException('Aucune donnée saisie à effacer pour ce centre.');
                    }
                    break;

                default:
                    // « autre » : rien à appliquer automatiquement, l'admin corrige à la main.
                    break;
            }

            $correction->update([
                'status' => CorrectionRequest::STATUS_APPROVED,
                'admin_note' => $adminNote,
                'resolved_by' => $request->user()?->id,
                'resolved_at' => now(),
            ]);

            AuditLog::record($request, 'correction_acceptee', [
                'demande_id' => (int) $correction->id,
                'type' => $correction->type,
                'centre' => $correction->centre_label,
                'demandeur_id' => $correction->user_id,
            ]);
        });
    }

    public function reject(Request $request, CorrectionRequest $correction, ?string $adminNote = null): void
    {
        if (! $correction->isPending()) {
            throw new InvalidArgumentException('Cette demande a déjà été traitée.');
        }

        $correction->update([
            'status' => CorrectionRequest::STATUS_REJECTED,
            'admin_note' => $adminNote,
            'resolved_by' => $request->user()?->id,
            'resolved_at' => now(),
        ]);

        AuditLog::record($request, 'correction_refusee', [
            'demande_id' => (int) $correction->id,
            'type' => $correction->type,
            'centre' => $correction->centre_label,
            'demandeur_id' => $correction->user_id,
        ]);
    }

    /** Libellé « DREN / CISCO / Centre » d'un centre d'écrit, pour le journal et les demandes. */
    public function centreLabel(?int $centreEcritId): string
    {
        if (! $centreEcritId) {
            return '-';
        }

        $centre = CentreEcrit::query()->with('centreCorrection.cisco.dren')->find($centreEcritId);
        if (! $centre) {
            return "Centre #{$centreEcritId} (supprimé)";
        }

        return implode(' / ', array_filter([
            $centre->centreCorrection?->cisco?->dren?->nom,
            $centre->centreCorrection?->cisco?->nom,
            $centre->nom,
        ]));
    }

    private function centreMeta(?int $centreEcritId, ?string $annee): array
    {
        return [
            'centre_ecrit_id' => $centreEcritId ? (int) $centreEcritId : null,
            'centre' => $this->centreLabel($centreEcritId),
            'annee' => $annee,
        ];
    }

    private function assertEffectif(int $effectif): void
    {
        if ($effectif < 0 || $effectif > self::MAX_EFFECTIF) {
            throw new InvalidArgumentException('L\'effectif doit être compris entre 0 et '.self::MAX_EFFECTIF.'.');
        }
    }
}

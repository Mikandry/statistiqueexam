<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Demande de correction envoyée par un utilisateur de saisie à l'administrateur. */
class CorrectionRequest extends Model
{
    public const TYPE_EFFECTIF = 'effectif';
    public const TYPE_POINT = 'point_largage';
    public const TYPE_AXE = 'axe';
    public const TYPE_SUPPRESSION = 'suppression';
    public const TYPE_AUTRE = 'autre';

    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';

    public const TYPES = [
        self::TYPE_EFFECTIF => 'Effectif erroné',
        self::TYPE_POINT => 'Mauvais point de largage',
        self::TYPE_AXE => 'Mauvais axe de dispatching',
        self::TYPE_SUPPRESSION => 'Effacer les données du centre',
        self::TYPE_AUTRE => 'Autre erreur',
    ];

    protected $fillable = [
        'user_id',
        'type',
        'centre_ecrit_id',
        'centre_label',
        'annee',
        'repartition_salle_id',
        'old_value',
        'new_value',
        'reason',
        'status',
        'admin_note',
        'resolved_by',
        'resolved_at',
    ];

    protected function casts(): array
    {
        return ['resolved_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function centreEcrit(): BelongsTo
    {
        return $this->belongsTo(CentreEcrit::class);
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    /** Une demande « autre » ne peut pas être appliquée automatiquement : l'admin la marque traitée. */
    public function isAutoApplicable(): bool
    {
        return $this->type !== self::TYPE_AUTRE;
    }
}

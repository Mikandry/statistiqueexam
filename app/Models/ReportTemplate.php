<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Modèle de rapport enregistré (sections, graphiques, filtres par défaut). */
class ReportTemplate extends Model
{
    protected $fillable = ['name', 'user_id', 'config'];

    protected function casts(): array
    {
        return ['config' => 'array'];
    }
}

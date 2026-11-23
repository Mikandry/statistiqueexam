<?php

namespace App\Services;

use App\Models\CentreCorrection;
use App\Models\CentreEcrit;
use Illuminate\Support\Collection;

/** Regroupe les centres portant le même nom (casse et espaces ignorés), par type d'examen. */
class DuplicateCentreService
{
    public function correctionGroups(): Collection
    {
        return CentreCorrection::query()
            ->with('cisco.dren')
            ->orderBy('type_examen')
            ->orderBy('nom')
            ->get()
            ->groupBy(fn (CentreCorrection $centre) => ($centre->type_examen ?? '').'|'.$this->normalize($centre->nom))
            ->filter(fn (Collection $centres) => $centres->count() > 1)
            ->map(function (Collection $centres) {
                $first = $centres->first();

                return [
                    'nom' => (string) $first->nom,
                    'type_examen' => (string) ($first->type_examen ?? ''),
                    'count' => $centres->count(),
                    'centres' => $centres
                        ->sortBy(fn (CentreCorrection $centre) => ($centre->cisco->dren->nom ?? '').'|'.($centre->cisco->nom ?? ''))
                        ->values(),
                ];
            })
            ->sortBy(fn (array $group) => $group['type_examen'].'|'.$this->normalize($group['nom']))
            ->values();
    }

    public function ecritGroups(): Collection
    {
        return CentreEcrit::query()
            ->with('centreCorrection.cisco.dren')
            ->orderBy('type_examen')
            ->orderBy('nom')
            ->get()
            ->groupBy(fn (CentreEcrit $centre) => ($centre->type_examen ?? '').'|'.$this->normalize($centre->nom))
            ->filter(fn (Collection $centres) => $centres->count() > 1)
            ->map(function (Collection $centres) {
                $first = $centres->first();

                return [
                    'nom' => (string) $first->nom,
                    'type_examen' => (string) ($first->type_examen ?? ''),
                    'count' => $centres->count(),
                    'centres' => $centres
                        ->sortBy(fn (CentreEcrit $centre) => ($centre->centreCorrection->cisco->dren->nom ?? '').'|'.($centre->centreCorrection->cisco->nom ?? '').'|'.($centre->centreCorrection->nom ?? ''))
                        ->values(),
                ];
            })
            ->sortBy(fn (array $group) => $group['type_examen'].'|'.$this->normalize($group['nom']))
            ->values();
    }

    private function normalize(string $name): string
    {
        $normalized = preg_replace('/\s+/', ' ', trim($name)) ?? trim($name);

        return function_exists('mb_strtolower') ? mb_strtolower($normalized) : strtolower($normalized);
    }
}

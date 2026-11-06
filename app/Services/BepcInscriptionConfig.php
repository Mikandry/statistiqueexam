<?php

namespace App\Services;

use App\Models\GlobalSetting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Configuration de la saisie BEPC par programme.
 *
 *  - Programme PS : option A (avec une langue : Allemand, Espagnol ou Anglais) ou option B (sans langue).
 *  - Programme PE : pas d'option ; l'anglais peut être facultatif (deux champs : avec / sans anglais)
 *    ou obligatoire (un seul champ).
 *
 * Tout est modifiable depuis Référentiels > Inscriptions BEPC : on peut renommer, désactiver, réordonner
 * ou ajouter des catégories si l'organisation des inscriptions change.
 */
class BepcInscriptionConfig
{
    /** Langues reconnues pour les regroupements (dispatching, rapports). Les autres libellés restent tels quels. */
    public const LANGUAGES = ['Allemand', 'Espagnol', 'Anglais'];

    /** @return array<int,array<string,mixed>> */
    public static function defaultCategories(): array
    {
        return [
            ['code' => 'PS_A_ALL', 'programme' => 'PS', 'option' => 'A', 'langue' => 'Allemand', 'label' => 'Allemand', 'active' => true],
            ['code' => 'PS_A_ESP', 'programme' => 'PS', 'option' => 'A', 'langue' => 'Espagnol', 'label' => 'Espagnol', 'active' => true],
            ['code' => 'PS_A_ANG', 'programme' => 'PS', 'option' => 'A', 'langue' => 'Anglais', 'label' => 'Anglais', 'active' => true],
            ['code' => 'PS_B', 'programme' => 'PS', 'option' => 'B', 'langue' => '', 'label' => 'Sans langue', 'active' => true],
            ['code' => 'PE_ANG', 'programme' => 'PE', 'option' => '', 'langue' => 'Anglais', 'label' => 'Avec anglais', 'active' => true],
            ['code' => 'PE_SANS', 'programme' => 'PE', 'option' => '', 'langue' => '', 'label' => 'Sans anglais', 'active' => true],
        ];
    }

    /** @return array{enabled:bool,pe_anglais_obligatoire:bool,programmes:array<string,string>,categories:array<int,array<string,mixed>>} */
    public function get(): array
    {
        $config = [
            'enabled' => true,
            'pe_anglais_obligatoire' => false,
            'programmes' => ['PS' => 'Programme PS', 'PE' => 'Programme PE'],
            'categories' => self::defaultCategories(),
        ];

        $raw = $this->storedJson();
        if (is_array($raw)) {
            if (array_key_exists('enabled', $raw)) {
                $config['enabled'] = (bool) $raw['enabled'];
            }
            if (array_key_exists('pe_anglais_obligatoire', $raw)) {
                $config['pe_anglais_obligatoire'] = (bool) $raw['pe_anglais_obligatoire'];
            }
            if (isset($raw['programmes']) && is_array($raw['programmes']) && $raw['programmes'] !== []) {
                $config['programmes'] = array_map('strval', $raw['programmes']);
            }
            if (isset($raw['categories']) && is_array($raw['categories']) && $raw['categories'] !== []) {
                $config['categories'] = $this->normalizeCategories($raw['categories']);
            }
        }

        return $config;
    }

    public function isEnabled(): bool
    {
        return $this->get()['enabled'];
    }

    /**
     * Catégories proposées dans le formulaire de saisie, dans l'ordre configuré.
     * Si « anglais obligatoire pour le PE » est coché, les champs PE sans langue sont masqués :
     * il ne reste qu'un seul champ PE.
     *
     * @return array<int,array<string,mixed>>
     */
    public function activeCategories(?array $config = null): array
    {
        $config ??= $this->get();
        $out = [];
        foreach ($config['categories'] as $category) {
            if (! $category['active']) {
                continue;
            }
            if ($config['pe_anglais_obligatoire'] && strtoupper((string) $category['programme']) === 'PE' && (string) $category['langue'] === '') {
                continue;
            }
            if ($config['pe_anglais_obligatoire'] && strtoupper((string) $category['programme']) === 'PE' && (string) $category['langue'] !== '') {
                $category['label'] = $category['label'].' (obligatoire)';
            }
            $out[] = $category;
        }

        return $out;
    }

    /**
     * Catégories regroupées pour l'affichage : programme > option > champs.
     *
     * @return array<int,array{programme:string,title:string,items:array<int,array<string,mixed>>}>
     */
    public function groupedForForm(): array
    {
        $config = $this->get();
        $groups = [];
        foreach ($this->activeCategories($config) as $category) {
            $programme = (string) $category['programme'];
            $groups[$programme] ??= [
                'programme' => $programme,
                'title' => $config['programmes'][$programme] ?? ('Programme '.$programme),
                'items' => [],
            ];
            $groups[$programme]['items'][] = $category;
        }

        return array_values($groups);
    }

    /** Libellé complet d'un code, y compris pour les catégories désactivées depuis (historique). */
    public function labelFor(string $code): string
    {
        foreach ($this->get()['categories'] as $category) {
            if ($category['code'] === $code) {
                return $this->fullLabel($category);
            }
        }

        return $code;
    }

    /** « PS · Option A · Allemand », « PE · Avec anglais »… */
    public function fullLabel(array $category): string
    {
        $parts = [strtoupper((string) $category['programme'])];
        if ((string) $category['option'] !== '') {
            $parts[] = 'Option '.$category['option'];
        }
        $parts[] = (string) $category['label'];

        return implode(' · ', $parts);
    }

    /** @return array<string,array<string,mixed>> catégories indexées par code (toutes, actives ou non) */
    public function byCode(): array
    {
        $map = [];
        foreach ($this->get()['categories'] as $category) {
            $map[$category['code']] = $category;
        }

        return $map;
    }

    /**
     * Enregistre la configuration envoyée par le formulaire d'administration.
     * Les codes existants sont conservés (les données saisies y font référence) ; les nouvelles lignes reçoivent un code.
     * Une ligne supprimée alors que des données existent est simplement désactivée.
     *
     * @param  array<int,array<string,mixed>>  $rows
     */
    public function save(bool $enabled, bool $peMandatory, array $programmeLabels, array $rows): void
    {
        $usage = $this->usageByCode();
        $existing = $this->byCode();
        $categories = [];
        $usedCodes = [];

        foreach ($rows as $row) {
            $label = trim((string) ($row['label'] ?? ''));
            $programme = strtoupper(trim((string) ($row['programme'] ?? '')));
            if ($label === '' || $programme === '') {
                continue;
            }
            $code = trim((string) ($row['code'] ?? ''));
            $remove = ! empty($row['remove']);
            if ($code !== '' && $remove && ($usage[$code] ?? 0) === 0) {
                continue; // supprimée : aucune donnée ne s'y rattache
            }
            if ($code === '') {
                $base = strtoupper(Str::slug($programme.' '.($row['option'] ?? '').' '.$label, '_'));
                $code = mb_substr($base !== '' ? $base : 'CAT', 0, 50);
                $n = 2;
                $candidate = $code;
                while (isset($usedCodes[$candidate]) || isset($existing[$candidate])) {
                    $candidate = mb_substr($code, 0, 46).'_'.$n++;
                }
                $code = $candidate;
            }
            if (isset($usedCodes[$code])) {
                continue;
            }
            $usedCodes[$code] = true;
            $categories[] = [
                'code' => $code,
                'programme' => mb_substr($programme, 0, 12),
                'option' => mb_substr(strtoupper(trim((string) ($row['option'] ?? ''))), 0, 12),
                'langue' => mb_substr(trim((string) ($row['langue'] ?? '')), 0, 40),
                'label' => mb_substr($label, 0, 80),
                'active' => $remove ? false : ! empty($row['active']),
            ];
        }

        // Une catégorie qui contient déjà des données ne peut pas disparaître de la liste : on la garde désactivée.
        foreach ($existing as $code => $category) {
            if (! isset($usedCodes[$code]) && ($usage[$code] ?? 0) > 0) {
                $category['active'] = false;
                $categories[] = $category;
            }
        }

        $programmes = [];
        foreach ($programmeLabels as $code => $label) {
            $code = strtoupper(trim((string) $code));
            if ($code !== '' && trim((string) $label) !== '') {
                $programmes[$code] = mb_substr(trim((string) $label), 0, 80);
            }
        }
        foreach ($categories as $category) {
            $programmes[$category['programme']] ??= 'Programme '.$category['programme'];
        }

        $setting = GlobalSetting::query()->first() ?? GlobalSetting::query()->create(['bepc_copy_margin_percent' => 5]);
        $setting->update(['bepc_inscription_config' => json_encode([
            'enabled' => $enabled,
            'pe_anglais_obligatoire' => $peMandatory,
            'programmes' => $programmes,
            'categories' => $categories === [] ? self::defaultCategories() : $categories,
        ], JSON_UNESCAPED_UNICODE)]);
    }

    /** Nombre de salles ayant une saisie, par code de catégorie (pour protéger les catégories utilisées). @return array<string,int> */
    public function usageByCode(): array
    {
        if (! Schema::hasTable('repartition_salle_categories')) {
            return [];
        }

        return DB::table('repartition_salle_categories')
            ->selectRaw('categorie, COUNT(*) as n')
            ->groupBy('categorie')
            ->pluck('n', 'categorie')
            ->map(fn ($n) => (int) $n)
            ->all();
    }

    /** Regroupe une catégorie sous une langue (colonnes ESP / ALL / ANG / B du dispatching et des rapports). */
    public static function languageKey(array $category): string
    {
        $langue = trim((string) ($category['langue'] ?? ''));
        $norm = mb_strtolower($langue);
        if ($langue === '') {
            return strtoupper((string) $category['programme']) === 'PS' && (string) ($category['option'] ?? '') !== '' ? 'option_b' : 'sans_langue';
        }
        if (str_starts_with($norm, 'all')) {
            return 'allemand';
        }
        if (str_starts_with($norm, 'esp')) {
            return 'espagnol';
        }
        if (str_starts_with($norm, 'ang')) {
            return 'anglais';
        }

        return 'autre';
    }

    // ---------------------------------------------------------------- privé

    /** @return mixed */
    private function storedJson()
    {
        try {
            $value = GlobalSetting::query()->value('bepc_inscription_config');
        } catch (\Throwable $e) {
            return null; // colonne pas encore migrée
        }

        return is_string($value) && $value !== '' ? json_decode($value, true) : null;
    }

    /** @return array<int,array<string,mixed>> */
    private function normalizeCategories(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            if (! is_array($row) || trim((string) ($row['code'] ?? '')) === '') {
                continue;
            }
            $out[] = [
                'code' => (string) $row['code'],
                'programme' => strtoupper((string) ($row['programme'] ?? '')),
                'option' => strtoupper((string) ($row['option'] ?? '')),
                'langue' => (string) ($row['langue'] ?? ''),
                'label' => (string) ($row['label'] ?? $row['code']),
                'active' => ! array_key_exists('active', $row) || (bool) $row['active'],
            ];
        }

        return $out === [] ? self::defaultCategories() : $out;
    }
}

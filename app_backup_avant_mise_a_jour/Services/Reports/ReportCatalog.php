<?php

namespace App\Services\Reports;

/** Liste des sorties (rapports) proposées au ministère et des sections qui les composent. */
final class ReportCatalog
{
    /** Sections disponibles (ordre = ordre d'affichage dans un rapport). */
    public const SECTIONS = [
        'summary' => 'Chiffres clés (candidats, salles, centres, handicap)',
        'evolution' => 'Évolution par rapport à l\'année précédente',
        'trend' => 'Tendance sur plusieurs années',
        'programmes' => 'Répartition par programme (PS / PE), option et langue (BEPC)',
        'programme_ps' => 'Programme PS : récapitulatif (option A / B, langues, DREN)',
        'programme_pe' => 'Programme PE : récapitulatif (avec / sans anglais, DREN)',
        'programme_diff' => 'Écarts entre les programmes PS et PE',
        'langues' => 'Candidats par langue / option (BEPC)',
        'handicap' => 'Candidats en situation de handicap, par type',
        'by_dren' => 'Récapitulatif par DREN',
        'by_cisco' => 'Récapitulatif par CISCO',
        'by_centre' => 'Récapitulatif par centre',
        'ranking_dren' => 'Classement des DREN',
        'ranking_cisco' => 'Classement des CISCO',
        'ranking_centre' => 'Classement des centres',
        'comparison' => 'Comparaison détaillée avec N-1 (DREN, CISCO, centres)',
        'sex' => 'Statistiques par sexe',
        'anomalies' => 'Anomalies de saisie',
        'matching' => 'Centres N-1 non rapprochés (noms différents)',
    ];

    /** Graphique proposé par défaut pour chaque section (none = tableau seul). */
    public const DEFAULT_CHARTS = [
        'summary' => 'none',
        'evolution' => 'bar',
        'trend' => 'line',
        'programmes' => 'donut',
        'programme_ps' => 'donut',
        'programme_pe' => 'donut',
        'programme_diff' => 'hbar',
        'langues' => 'donut',
        'handicap' => 'hbar',
        'by_dren' => 'hbar',
        'by_cisco' => 'hbar',
        'by_centre' => 'none',
        'ranking_dren' => 'hbar',
        'ranking_cisco' => 'hbar',
        'ranking_centre' => 'hbar',
        'comparison' => 'hbar',
        'sex' => 'bar',
        'anomalies' => 'hbar',
        'matching' => 'none',
    ];

    /** Types de graphique acceptés par section (none = aucun). */
    public const CHART_CHOICES = [
        'none' => 'Aucun',
        'bar' => 'Barres verticales',
        'hbar' => 'Barres horizontales',
        'line' => 'Courbe',
        'pie' => 'Camembert',
        'donut' => 'Anneau',
    ];

    public const FORMATS = [
        'html' => 'Aperçu',
        'pdf' => 'PDF',
        'docx' => 'Word',
        'xlsx' => 'Excel',
        'csv' => 'CSV',
    ];

    /**
     * Sorties du centre de rapports.
     * mode : libellé affiché ; formats : formats proposés ; sections : contenu.
     */
    public const OUTPUTS = [
        'recap_national' => [
            'title' => 'Récapitulatif national',
            'description' => 'Candidats, salles, centres, handicap, langues et évolution sur l\'ensemble du pays.',
            'mode' => 'Génération immédiate',
            'sections' => ['summary', 'evolution', 'programmes', 'programme_ps', 'programme_pe', 'programme_diff', 'langues', 'handicap'],
            'formats' => ['html', 'pdf', 'docx', 'xlsx'],
        ],
        'recap_dren' => [
            'title' => 'Récapitulatif par DREN',
            'description' => 'Une ligne par DREN : CISCO, centres, salles, candidats, handicap et évolution.',
            'mode' => 'Génération immédiate',
            'sections' => ['summary', 'by_dren'],
            'formats' => ['html', 'pdf', 'docx', 'xlsx', 'csv'],
            'csv_table' => 'by_dren',
        ],
        'recap_cisco' => [
            'title' => 'Récapitulatif par CISCO',
            'description' => 'Une ligne par CISCO avec ses centres, salles, candidats et handicap.',
            'mode' => 'Génération immédiate',
            'sections' => ['by_cisco'],
            'formats' => ['html', 'pdf', 'docx', 'xlsx', 'csv'],
            'csv_table' => 'by_cisco',
        ],
        'recap_centre' => [
            'title' => 'Récapitulatif par centre',
            'description' => 'Détail centre d\'écrit par centre d\'écrit (liste complète en Excel/CSV).',
            'mode' => 'Génération immédiate',
            'sections' => ['by_centre'],
            'formats' => ['html', 'pdf', 'docx', 'xlsx', 'csv'],
            'csv_table' => 'by_centre',
        ],
        'recap_programmes' => [
            'title' => 'Récapitulatif par programme (PS / PE)',
            'description' => 'Programme PS (options A et B, langues) et programme PE (avec / sans anglais) : volumes, répartition par DREN et écarts entre les deux.',
            'mode' => 'Génération immédiate',
            'sections' => ['programmes', 'programme_ps', 'programme_pe', 'programme_diff'],
            'formats' => ['html', 'pdf', 'docx', 'xlsx', 'csv'],
            'csv_table' => 'programme_diff_dren',
        ],
        'sexe' => [
            'title' => 'Statistiques par sexe',
            'description' => 'Garçons et filles, au niveau national et par DREN (données à saisir ou importer).',
            'mode' => 'Génération immédiate',
            'sections' => ['sex'],
            'formats' => ['html', 'pdf', 'docx', 'xlsx', 'csv'],
            'csv_table' => 'sex',
        ],
        'classement_centres' => [
            'title' => 'Classement des centres',
            'description' => 'Centres classés par nombre de candidats, avec part et cumul.',
            'mode' => 'Génération immédiate',
            'sections' => ['ranking_centre'],
            'formats' => ['html', 'pdf', 'docx', 'xlsx', 'csv'],
            'csv_table' => 'ranking_centre',
        ],
        'classement_cisco' => [
            'title' => 'Classement des CISCO',
            'description' => 'CISCO classées par nombre de candidats.',
            'mode' => 'Génération immédiate',
            'sections' => ['ranking_cisco'],
            'formats' => ['html', 'pdf', 'docx', 'xlsx', 'csv'],
            'csv_table' => 'ranking_cisco',
        ],
        'classement_dren' => [
            'title' => 'Classement des DREN',
            'description' => 'DREN classées par nombre de candidats.',
            'mode' => 'Génération immédiate',
            'sections' => ['ranking_dren'],
            'formats' => ['html', 'pdf', 'docx', 'xlsx', 'csv'],
            'csv_table' => 'ranking_dren',
        ],
        'comparaison' => [
            'title' => 'Comparaison avec les sessions précédentes',
            'description' => 'Évolution des chiffres clés, tendance, écarts par DREN, CISCO et centre, et centres non rapprochés.',
            'mode' => 'Génération immédiate',
            'sections' => ['evolution', 'trend', 'comparison', 'matching'],
            'formats' => ['html', 'pdf', 'docx', 'xlsx'],
        ],
        'general' => [
            'title' => 'Rapport statistique général',
            'description' => 'Le rapport complet pour le ministère : chiffres clés, évolution, langues, handicap, DREN, classements, sexe et anomalies.',
            'mode' => 'Génération automatique en PDF',
            'sections' => ['summary', 'evolution', 'trend', 'programmes', 'programme_ps', 'programme_pe', 'programme_diff', 'langues', 'handicap', 'by_dren', 'ranking_dren', 'ranking_cisco', 'sex', 'anomalies'],
            'formats' => ['pdf', 'docx', 'html', 'xlsx'],
            'cover' => true,
        ],
        'export' => [
            'title' => 'Export des données traitées',
            'description' => 'Toutes les données chiffrées, sans limite de lignes : un classeur Excel (un onglet par tableau) ou un CSV.',
            'mode' => 'Génération automatique en Excel/CSV',
            'sections' => ['summary', 'by_dren', 'by_cisco', 'by_centre', 'programmes', 'langues', 'handicap', 'sex', 'anomalies'],
            'formats' => ['xlsx', 'csv'],
            'csv_table' => 'by_centre',
            'no_charts' => true,
        ],
        'anomalies' => [
            'title' => 'Rapport des anomalies',
            'description' => 'Erreurs de saisie détectées : points manquants, saisies incohérentes, effectifs douteux.',
            'mode' => 'Génération automatique',
            'sections' => ['anomalies'],
            'formats' => ['html', 'pdf', 'docx', 'xlsx', 'csv'],
            'csv_table' => 'anomalies',
        ],
    ];

    /** @return array<string,mixed> */
    public static function defaultConfig(): array
    {
        return [
            'title' => '',
            'subtitle' => '',
            'organisation_1' => 'République de Madagascar',
            'organisation_2' => 'Ministère de l\'Éducation Nationale',
            'author' => '',
            'sections' => ['summary', 'evolution', 'handicap', 'by_dren'],
            'charts' => self::DEFAULT_CHARTS,
            'display' => [],
            'top_n' => 15,
            'max_rows' => 300,
            'cover' => false,
        ];
    }

    /** Config complète pour une sortie prédéfinie. @return array<string,mixed> */
    public static function configForOutput(string $output): array
    {
        $def = self::OUTPUTS[$output] ?? null;
        $config = self::defaultConfig();
        if ($def === null) {
            return $config;
        }
        $config['sections'] = $def['sections'];
        $config['cover'] = (bool) ($def['cover'] ?? false);
        if (! empty($def['no_charts'])) {
            $config['charts'] = array_fill_keys(array_keys(self::SECTIONS), 'none');
        }

        return $config;
    }

    /**
     * Nettoie une configuration reçue d'un formulaire ou d'un modèle enregistré.
     *
     * @return array<string,mixed>
     */
    public static function sanitizeConfig(array $input): array
    {
        $config = self::defaultConfig();

        foreach (['title', 'subtitle', 'organisation_1', 'organisation_2', 'author'] as $key) {
            if (array_key_exists($key, $input)) {
                $config[$key] = mb_substr(trim((string) $input[$key]), 0, 200);
            }
        }

        if (isset($input['sections']) && is_array($input['sections'])) {
            // On garde l'ordre canonique, quel que soit l'ordre de réception.
            $config['sections'] = array_values(array_filter(
                array_keys(self::SECTIONS),
                fn (string $key) => in_array($key, $input['sections'], true)
            ));
        }

        foreach ((array) ($input['charts'] ?? []) as $section => $kind) {
            if (is_string($section) && is_string($kind) && isset(self::SECTIONS[$section], self::CHART_CHOICES[$kind])) {
                $config['charts'][$section] = $kind;
            }
        }
        foreach ((array) ($input['display'] ?? []) as $section => $mode) {
            if (is_string($section) && isset(self::SECTIONS[$section]) && in_array($mode, ['both', 'table', 'chart'], true)) {
                $config['display'][$section] = $mode;
            }
        }

        $config['top_n'] = max(3, min(50, (int) ($input['top_n'] ?? $config['top_n'])));
        $config['max_rows'] = max(20, min(5000, (int) ($input['max_rows'] ?? $config['max_rows'])));
        $config['cover'] = ! empty($input['cover']);

        return $config;
    }
}

<?php

namespace App\Services\Reports;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Import « facile » du fichier de la session précédente : Excel (.xlsx/.xls/.ods) ou CSV,
 * colonnes reconnues automatiquement (DREN, CISCO, centre de correction, centre d'écrit, salles, candidats,
 * et pour le BEPC les langues en option), cellules fusionnées (DREN/CISCO vides) remplies vers le bas.
 */
class PreviousImportService
{
    public const ROLES = [
        'dren' => 'DREN',
        'cisco' => 'CISCO',
        'centre_correction' => 'Centre de correction',
        'centre_ecrit' => 'Centre d\'écrit',
        'total_salles' => 'Total salles',
        'total_candidats' => 'Total candidats',
        'anglais' => 'Anglais',
        'espagnol' => 'Espagnol',
        'allemand' => 'Allemand',
        'option_b' => 'Option B',
    ];

    /** Expressions reconnaissant un en-tête (texte normalisé : minuscules, sans accents). Ordre = priorité. */
    private const PATTERNS = [
        'total_salles' => '/\b(total|nombre|nb|nbre)\b.*\bsalles?\b|^salles?$/',
        'total_candidats' => '/\b(total|nombre|nb|nbre|effectif)\b.*\bcandidats?\b|^candidats?$|^effectif( total)?$/',
        'centre_correction' => '/centre.*correction|^correction$|^cc$/',
        'centre_ecrit' => '/centre.*(ecrit|examen)|^ecrit$|^ce$|^centre$|^etablissement$|nom (du )?centre/',
        'cisco' => '/^cisco$|circonscription|^district$/',
        'dren' => '/^dren$|^region$|direction regionale/',
        'anglais' => '/^(anglais|ang|english)$/',
        'espagnol' => '/^(espagnol|esp|espanol)$/',
        'allemand' => '/^(allemand|all|deutsch)$/',
        'option_b' => '/^(option b|optionb|opt b)$/',
    ];

    /**
     * Lit un fichier et choisit automatiquement la feuille et la ligne d'en-tête les plus plausibles.
     *
     * @return array{rows:array<int,array<int,string>>,header_row:int,mapping:array<string,int|null>,sheet:string}
     */
    public function read(string $path, string $originalName): array
    {
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $candidates = [];

        if (in_array($ext, ['csv', 'txt', 'tsv'], true)) {
            $candidates['CSV'] = $this->readCsv($path);
        } else {
            $spreadsheet = IOFactory::load($path);
            foreach ($spreadsheet->getAllSheets() as $sheet) {
                $raw = $sheet->toArray(null, true, false, false);
                $candidates[$sheet->getTitle()] = array_map(fn ($row) => array_map(fn ($v) => $this->cell($v), $row), $raw);
            }
        }

        $best = ['rows' => [], 'header_row' => 0, 'mapping' => [], 'sheet' => '', 'score' => -1];
        foreach ($candidates as $name => $rows) {
            [$headerRow, $mapping, $score] = $this->detectHeader($rows);
            if ($score > $best['score']) {
                $best = ['rows' => $rows, 'header_row' => $headerRow, 'mapping' => $mapping, 'sheet' => (string) $name, 'score' => $score];
            }
        }
        unset($best['score']);

        return $best;
    }

    /**
     * @param  array<string,int|null>  $mapping  rôle => index de colonne
     * @return array{valid:array<int,array<string,mixed>>,errors:array<int,string>,merged:int}
     */
    public function extract(array $rows, int $headerRow, array $mapping): array
    {
        $valid = [];
        $errors = [];
        $merged = 0;
        $fill = ['dren' => '', 'cisco' => ''];

        for ($i = $headerRow + 1, $n = count($rows); $i < $n; $i++) {
            $row = $rows[$i];
            $get = function (string $role) use ($row, $mapping): string {
                $index = $mapping[$role] ?? null;

                return $index === null ? '' : $this->clean((string) ($row[$index] ?? ''));
            };

            $dren = $get('dren');
            $cisco = $get('cisco');
            $cc = $get('centre_correction');
            $ce = $get('centre_ecrit');
            $candRaw = $get('total_candidats');
            $sallesRaw = $get('total_salles');

            if ($dren === '' && $cisco === '' && $cc === '' && $ce === '' && $candRaw === '' && $sallesRaw === '') {
                continue;
            }
            $lead = $dren !== '' ? $dren : ($cisco !== '' ? $cisco : ($ce !== '' ? $ce : $cc));
            if (preg_match('/^(sous[\s-]*)?total|^ensemble|^national/i', $lead) === 1) {
                continue; // lignes de total du fichier source
            }

            // Cellules fusionnées : DREN / CISCO vides = valeur de la ligne précédente.
            if ($dren !== '') {
                if (ReportText::norm($dren) !== ReportText::norm($fill['dren'])) {
                    $fill['cisco'] = '';
                }
                $fill['dren'] = $dren;
            } else {
                $dren = $fill['dren'];
            }
            if ($cisco !== '') {
                $fill['cisco'] = $cisco;
            } else {
                $cisco = $fill['cisco'];
            }

            $line = $i + 1;
            if ($dren === '' || $cisco === '' || $ce === '') {
                $errors[] = "Ligne {$line} : DREN, CISCO ou centre d'écrit manquant.";

                continue;
            }
            $candidats = ReportText::int($candRaw);
            if ($candidats === null) {
                $errors[] = "Ligne {$line} ({$ce}) : total de candidats manquant ou non numérique.";

                continue;
            }

            $item = [
                'line' => $line,
                'dren' => $dren, 'cisco' => $cisco, 'centre_correction' => $cc, 'centre_ecrit' => $ce,
                'total_candidats' => $candidats,
                'total_salles' => ReportText::int($sallesRaw) ?? 0,
            ];
            foreach (['anglais', 'espagnol', 'allemand', 'option_b'] as $lang) {
                $item[$lang] = isset($mapping[$lang]) ? ReportText::int($get($lang)) : null;
            }

            // Une même ligne répétée (ex. une ligne par langue) est additionnée.
            $key = $this->key($item);
            if (isset($valid[$key])) {
                $valid[$key]['total_candidats'] += $item['total_candidats'];
                $valid[$key]['total_salles'] += $item['total_salles'];
                foreach (['anglais', 'espagnol', 'allemand', 'option_b'] as $lang) {
                    if ($item[$lang] !== null) {
                        $valid[$key][$lang] = ($valid[$key][$lang] ?? 0) + $item[$lang];
                    }
                }
                $merged++;
            } else {
                $valid[$key] = $item;
            }
        }

        return ['valid' => array_values($valid), 'errors' => $errors, 'merged' => $merged];
    }

    /**
     * Enregistre les lignes dans repartition_stats_imports (compatible avec l'ancien rapport).
     *
     * @return array{created:int,updated:int}
     */
    public function apply(string $annee, string $type, array $valid, bool $withLanguages): array
    {
        $created = 0;
        $updated = 0;
        $langColumns = $withLanguages && $type === 'BEPC'
            ? array_values(array_filter(['anglais', 'espagnol', 'allemand', 'option_b'], fn ($c) => Schema::hasColumn('repartition_stats_imports', $c)))
            : [];

        foreach ($valid as $item) {
            $key = ReportText::legacyCentreKey($type, $item['dren'], $item['cisco'], $item['centre_correction'], $item['centre_ecrit']);
            $payload = [
                'dren' => mb_substr($item['dren'], 0, 120),
                'cisco' => mb_substr($item['cisco'], 0, 120),
                'centre_correction' => mb_substr($item['centre_correction'], 0, 160),
                'centre_ecrit' => mb_substr($item['centre_ecrit'], 0, 160),
                'total_salles' => (int) $item['total_salles'],
                'total_candidats' => (int) $item['total_candidats'],
                'updated_at' => now(),
            ];
            foreach ($langColumns as $column) {
                $payload[$column] = $item[$column];
            }

            $where = ['annee' => $annee, 'type_examen' => $type, 'centre_key' => $key];
            if (DB::table('repartition_stats_imports')->where($where)->exists()) {
                DB::table('repartition_stats_imports')->where($where)->update($payload);
                $updated++;
            } else {
                DB::table('repartition_stats_imports')->insert($where + $payload + ['created_at' => now()]);
                $created++;
            }
        }

        return ['created' => $created, 'updated' => $updated];
    }

    /** Modèle Excel à remplir. @return string chemin du fichier temporaire */
    public function templateXlsx(): string
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Session précédente');
        $headers = ['DREN', 'CISCO', 'Centre de correction', 'Centre d\'écrit', 'Total salles', 'Total candidats', 'Anglais', 'Espagnol', 'Allemand', 'Option B'];
        foreach ($headers as $i => $label) {
            $sheet->setCellValueExplicit(Coordinate::stringFromColumnIndex($i + 1).'1', $label, DataType::TYPE_STRING);
        }
        $sheet->getStyle('A1:J1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0F766E']],
        ]);
        $examples = [
            ['ANALAMANGA', 'ANTANANARIVO RENIVOHITRA', 'CEG Exemple', 'CEG Exemple', 12, 301, 250, 40, 11, 0],
            ['ANALAMANGA', 'ANTANANARIVO RENIVOHITRA', 'CEG Exemple', 'EPP Annexe', 5, 118, 100, 12, 6, 0],
        ];
        foreach ($examples as $r => $line) {
            foreach ($line as $c => $value) {
                $sheet->setCellValue(Coordinate::stringFromColumnIndex($c + 1).($r + 2), $value);
            }
        }
        foreach (range('A', 'J') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }
        $note = $spreadsheet->createSheet();
        $note->setTitle('Mode d\'emploi');
        foreach ([
            'Une ligne par centre d\'écrit. Les colonnes DREN, CISCO, Centre d\'écrit et Total candidats sont obligatoires.',
            'Pour le CEPE : Total salles et Total candidats suffisent (ignorez les colonnes de langues).',
            'Pour le BEPC : les colonnes Anglais / Espagnol / Allemand / Option B sont facultatives (vous pouvez les laisser vides ou les supprimer).',
            'Les cellules DREN / CISCO fusionnées ou laissées vides sont complétées avec la ligne précédente.',
            'Les noms doivent ressembler à ceux de la saisie ; les écarts seront signalés pour correction avant la comparaison.',
        ] as $i => $text) {
            $note->setCellValue('A'.($i + 1), $text);
        }
        $note->getColumnDimension('A')->setWidth(130);
        $spreadsheet->setActiveSheetIndex(0);

        $path = tempnam(sys_get_temp_dir(), 'rpt_tpl_');
        (new Xlsx($spreadsheet))->save($path);

        return $path;
    }

    // ------------------------------------------------------------------ privé

    /** @return array{0:int,1:array<string,int|null>,2:int} ligne d'en-tête, correspondance, score */
    private function detectHeader(array $rows): array
    {
        $best = [0, [], 0];
        foreach (array_slice($rows, 0, 20, true) as $index => $row) {
            $mapping = [];
            foreach ($row as $col => $label) {
                $role = $this->roleOf((string) $label);
                if ($role !== null && ! array_key_exists($role, $mapping)) {
                    $mapping[$role] = (int) $col;
                }
            }
            $score = count($mapping);
            // Les colonnes indispensables pèsent plus lourd.
            foreach (['dren', 'cisco', 'centre_ecrit', 'total_candidats'] as $role) {
                if (isset($mapping[$role])) {
                    $score += 2;
                }
            }
            if ($score > $best[2]) {
                $best = [(int) $index, $mapping, $score];
            }
        }

        return $best;
    }

    private function roleOf(string $label): ?string
    {
        $norm = ReportText::norm($label);
        if ($norm === '') {
            return null;
        }
        foreach (self::PATTERNS as $role => $pattern) {
            if (preg_match($pattern, $norm) === 1) {
                return $role;
            }
        }

        return null;
    }

    private function readCsv(string $path): array
    {
        $content = (string) file_get_contents($path);
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;
        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }
        $lines = preg_split('/\r\n|\r|\n/', $content) ?: [];
        $first = (string) ($lines[0] ?? '');
        $counts = [';' => substr_count($first, ';'), ',' => substr_count($first, ','), "\t" => substr_count($first, "\t")];
        arsort($counts);
        $delimiter = (string) array_key_first($counts);

        $rows = [];
        foreach ($lines as $line) {
            if (trim($line) === '') {
                continue;
            }
            $rows[] = array_map(fn ($v) => $this->clean((string) $v), str_getcsv($line, $delimiter));
        }

        return $rows;
    }

    private function cell(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        if (is_float($value) && floor($value) === $value) {
            return (string) (int) $value;
        }

        return $this->clean((string) $value);
    }

    private function clean(string $value): string
    {
        $value = str_replace("\u{00A0}", ' ', $value);

        return trim(preg_replace('/\s+/', ' ', $value) ?? $value);
    }

    private function key(array $item): string
    {
        return ReportText::norm($item['dren']).'|'.ReportText::norm($item['cisco']).'|'.ReportText::norm($item['centre_correction']).'|'.ReportText::norm($item['centre_ecrit']);
    }
}

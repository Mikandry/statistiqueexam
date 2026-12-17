<?php

namespace App\Services\Saisie;

use PhpOffice\PhpSpreadsheet\IOFactory;

/** Lit un fichier Excel (.xlsx, .xls, .ods) ou CSV et rend un tableau de lignes de texte. */
class TabularFileReader
{
    /** @return array<int,array<int,string>> */
    public function read(string $path, string $originalName): array
    {
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if (in_array($ext, ['csv', 'txt', 'tsv'], true)) {
            return $this->csv($path);
        }

        $spreadsheet = IOFactory::load($path);
        foreach ($spreadsheet->getAllSheets() as $sheet) {
            $rows = array_map(
                fn ($row) => array_map(fn ($value) => $this->cell($value), $row),
                $sheet->toArray(null, true, false, false)
            );
            foreach ($rows as $row) {
                if (array_filter($row, fn ($c) => $c !== '') !== []) {
                    return $rows;
                }
            }
        }

        return [];
    }

    /** @return array<int,array<int,string>> */
    private function csv(string $path): array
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
            if (trim($line) !== '') {
                $rows[] = array_map(fn ($v) => $this->clean((string) $v), str_getcsv($line, $delimiter));
            }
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
        return trim(preg_replace('/\s+/', ' ', str_replace("\u{00A0}", ' ', $value)) ?? $value);
    }
}

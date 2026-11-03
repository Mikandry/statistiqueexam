<?php

namespace App\Services\Reports\Renderers;

/** CSV (UTF-8 avec BOM, séparateur « ; » : s'ouvre directement dans Excel en français). */
class CsvRenderer
{
    /** @return array{0:string,1:string}|null [contenu, clé du tableau] ou null s'il n'y a aucun tableau */
    public function render(array $doc, ?string $tableKey): ?array
    {
        $table = null;
        foreach ($doc['blocks'] as $block) {
            if ($block['type'] !== 'table') {
                continue;
            }
            if ($table === null) {
                $table = $block;
            }
            if ($tableKey !== null && $block['key'] === $tableKey) {
                $table = $block;
                break;
            }
        }
        if ($table === null) {
            return null;
        }

        $handle = fopen('php://temp', 'r+');
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, array_map(fn ($c) => (string) $c['label'], $table['columns']), ';');

        $rows = $table['rows'];
        if (! empty($table['totals'])) {
            $rows[] = $table['totals'];
        }
        foreach ($rows as $row) {
            $line = [];
            foreach ($table['columns'] as $col) {
                $value = $row[$col['k']] ?? null;
                $line[] = $value === null ? '' : (is_float($value) ? str_replace('.', ',', (string) $value) : (string) $value);
            }
            fputcsv($handle, $line, ';');
        }
        rewind($handle);
        $content = (string) stream_get_contents($handle);
        fclose($handle);

        return [$content, (string) $table['key']];
    }
}

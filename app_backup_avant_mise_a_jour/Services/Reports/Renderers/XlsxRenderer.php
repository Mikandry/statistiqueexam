<?php

namespace App\Services\Reports\Renderers;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/** Classeur Excel : un onglet « Résumé » puis un onglet par tableau, toujours avec toutes les lignes. */
class XlsxRenderer
{
    private const NUMBER_FORMATS = [
        'int' => '#,##0',
        'auto' => '#,##0.##',
        'dec1' => '#,##0.0',
        'pct' => '0.0"%"',
        'pctsign' => '+0.0"%";-0.0"%";0.0"%"',
        'delta' => '+#,##0.##;-#,##0.##;0',
    ];

    /** @return string chemin du fichier temporaire généré */
    public function render(array $doc): string
    {
        $spreadsheet = new Spreadsheet();
        $summary = $spreadsheet->getActiveSheet();
        $summary->setTitle('Résumé');
        $used = ['Résumé' => true];

        $r = 1;
        foreach ($doc['blocks'] as $block) {
            if ($block['type'] === 'title') {
                $summary->setCellValueExplicit('A'.$r, (string) $block['title'], DataType::TYPE_STRING);
                $summary->getStyle('A'.$r)->getFont()->setBold(true)->setSize(15);
                $r++;
                foreach ($block['lines'] as $line) {
                    $summary->setCellValueExplicit('A'.$r, (string) $line, DataType::TYPE_STRING);
                    $r++;
                }
                $r++;
            } elseif ($block['type'] === 'kpis') {
                foreach ($block['items'] as $item) {
                    $summary->setCellValueExplicit('A'.$r, (string) $item['label'], DataType::TYPE_STRING);
                    $summary->setCellValueExplicit('B'.$r, (string) $item['value'], DataType::TYPE_STRING);
                    $summary->setCellValueExplicit('C'.$r, (string) ($item['sub'] ?? ''), DataType::TYPE_STRING);
                    $summary->getStyle('B'.$r)->getFont()->setBold(true);
                    $summary->getStyle('B'.$r)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                    $r++;
                }
                $r++;
            } elseif ($block['type'] === 'note') {
                $summary->setCellValueExplicit('A'.$r, (string) $block['text'], DataType::TYPE_STRING);
                $r++;
            }
        }
        foreach (['A', 'B', 'C'] as $col) {
            $summary->getColumnDimension($col)->setAutoSize(true);
        }

        foreach ($doc['blocks'] as $block) {
            if ($block['type'] !== 'table') {
                continue;
            }
            $sheet = $spreadsheet->createSheet();
            $sheet->setTitle($this->sheetName((string) ($block['title'] ?: $block['key']), $used));
            $this->writeTable($sheet, $block);
        }

        $spreadsheet->setActiveSheetIndex(0);
        $path = tempnam(sys_get_temp_dir(), 'rpt_xlsx_');
        (new Xlsx($spreadsheet))->save($path);

        return $path;
    }

    private function writeTable($sheet, array $block): void
    {
        $columns = $block['columns'];
        foreach ($columns as $i => $col) {
            $address = Coordinate::stringFromColumnIndex($i + 1).'1';
            $sheet->setCellValueExplicit($address, (string) $col['label'], DataType::TYPE_STRING);
        }
        $lastCol = Coordinate::stringFromColumnIndex(count($columns));
        $sheet->getStyle('A1:'.$lastCol.'1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0F766E']],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
        ]);

        $rowNumber = 2;
        $rows = $block['rows'];
        if (! empty($block['totals'])) {
            $rows[] = $block['totals'];
        }
        $lastDataRow = 1;
        foreach ($rows as $n => $row) {
            foreach ($columns as $i => $col) {
                $address = Coordinate::stringFromColumnIndex($i + 1).$rowNumber;
                $value = $row[$col['k']] ?? null;
                if ($value === null || $value === '') {
                    continue;
                }
                if ($col['fmt'] === 'text' || ! is_numeric($value)) {
                    $sheet->setCellValueExplicit($address, (string) $value, DataType::TYPE_STRING);
                } else {
                    $sheet->setCellValueExplicit($address, $value + 0, DataType::TYPE_NUMERIC);
                    $sheet->getStyle($address)->getNumberFormat()->setFormatCode(self::NUMBER_FORMATS[$col['fmt']] ?? '#,##0');
                }
            }
            $lastDataRow = $rowNumber;
            $rowNumber++;
        }
        if (! empty($block['totals'])) {
            $sheet->getStyle('A'.$lastDataRow.':'.$lastCol.$lastDataRow)->getFont()->setBold(true);
        }

        foreach ($columns as $i => $col) {
            $letter = Coordinate::stringFromColumnIndex($i + 1);
            $sheet->getColumnDimension($letter)->setAutoSize(true);
            if ($col['align'] === 'right') {
                $sheet->getStyle($letter.'2:'.$letter.max(2, $lastDataRow))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            }
        }
        $sheet->freezePane('A2');
        if ($lastDataRow > 1) {
            $sheet->setAutoFilter('A1:'.$lastCol.$lastDataRow);
        }
    }

    /** Nom d'onglet valide (31 caractères max, sans \ / * ? : [ ]) et unique. */
    private function sheetName(string $title, array &$used): string
    {
        $name = trim(preg_replace('/[\\\\\/\*\?:\[\]]+/', ' ', $title) ?? $title);
        $name = mb_substr($name === '' ? 'Tableau' : $name, 0, 28);
        $candidate = $name;
        $i = 2;
        while (isset($used[mb_strtolower($candidate)]) || isset($used[$candidate])) {
            $candidate = mb_substr($name, 0, 26).' '.$i++;
        }
        $used[$candidate] = true;
        $used[mb_strtolower($candidate)] = true;

        return $candidate;
    }
}

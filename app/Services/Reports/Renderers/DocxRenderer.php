<?php

namespace App\Services\Reports\Renderers;

use App\Services\Reports\ReportText;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Settings;
use PhpOffice\PhpWord\Shared\Converter;

/** Document Word (.docx) avec tableaux mis en forme et graphiques natifs (modifiables dans Word). */
class DocxRenderer
{
    private const PALETTE = ['0F766E', '2563EB', 'F59E0B', '7C3AED', 'DC2626', '0891B2', '65A30D', 'DB2777', '475569', 'EA580C'];
    private const CHART_TYPES = ['bar' => 'column', 'hbar' => 'bar', 'line' => 'line', 'pie' => 'pie', 'donut' => 'doughnut'];

    /** @return string chemin du fichier temporaire généré */
    public function render(array $doc): string
    {
        Settings::setOutputEscapingEnabled(true);

        $word = new PhpWord();
        $word->setDefaultFontName('Calibri');
        $word->setDefaultFontSize(10);
        $word->addTitleStyle(1, ['bold' => true, 'size' => 15, 'color' => '0F766E'], ['spaceBefore' => 240, 'spaceAfter' => 120]);
        $word->addTitleStyle(2, ['bold' => true, 'size' => 12, 'color' => '334155'], ['spaceBefore' => 160, 'spaceAfter' => 80]);

        $section = $word->addSection([
            'orientation' => 'landscape',
            'marginTop' => Converter::cmToTwip(1.5),
            'marginBottom' => Converter::cmToTwip(1.5),
            'marginLeft' => Converter::cmToTwip(1.5),
            'marginRight' => Converter::cmToTwip(1.5),
        ]);
        $section->addFooter()->addPreserveText('Page {PAGE} sur {NUMPAGES}', ['size' => 8, 'color' => '64748B'], ['alignment' => 'center']);

        $width = Converter::cmToTwip(26.7);
        foreach ($doc['blocks'] as $block) {
            match ($block['type']) {
                'title' => $this->title($section, $block),
                'heading' => $section->addTitle((string) $block['text'], (int) ($block['level'] ?? 1)),
                'kpis' => $this->kpis($section, $block, $width),
                'table' => $this->table($section, $block, $width),
                'chart' => $this->chart($section, $block),
                'note' => $section->addText((string) $block['text'], ['italic' => true, 'size' => 9, 'color' => $this->toneColor((string) ($block['tone'] ?? 'info'))], ['spaceAfter' => 120]),
                'pagebreak' => $section->addPageBreak(),
                default => null,
            };
        }

        $path = tempnam(sys_get_temp_dir(), 'rpt_docx_');
        IOFactory::createWriter($word, 'Word2007')->save($path);

        return $path;
    }

    private function title($section, array $b): void
    {
        $center = ['alignment' => 'center', 'spaceAfter' => 0];
        foreach (['org1', 'org2'] as $key) {
            if (($b[$key] ?? '') !== '') {
                $section->addText(mb_strtoupper((string) $b[$key]), ['bold' => true, 'size' => 10], $center);
            }
        }
        $section->addTextBreak($b['cover'] ? 6 : 1);
        $section->addText((string) $b['title'], ['bold' => true, 'size' => $b['cover'] ? 28 : 20, 'color' => '0F766E'], ['alignment' => $b['cover'] ? 'center' : 'left', 'spaceAfter' => 60]);
        if (($b['subtitle'] ?? '') !== '') {
            $section->addText((string) $b['subtitle'], ['size' => 13, 'color' => '475569'], ['alignment' => $b['cover'] ? 'center' : 'left']);
        }
        $section->addTextBreak(1);
        foreach ($b['lines'] as $line) {
            $section->addText((string) $line, ['size' => 10, 'color' => '334155'], ['alignment' => $b['cover'] ? 'center' : 'left', 'spaceAfter' => 20]);
        }
        if (($b['author'] ?? '') !== '') {
            $section->addText('Préparé par : '.$b['author'], ['size' => 10, 'color' => '334155'], ['alignment' => $b['cover'] ? 'center' : 'left']);
        }
        if ($b['cover']) {
            $section->addPageBreak();
        } else {
            $section->addTextBreak(1);
        }
    }

    private function kpis($section, array $b, int $width): void
    {
        $perRow = 4;
        $cellW = (int) floor($width / $perRow);
        $table = $section->addTable(['borderSize' => 4, 'borderColor' => 'CBD5E1', 'cellMargin' => 80]);
        foreach (array_chunk($b['items'], $perRow) as $chunk) {
            $table->addRow();
            for ($i = 0; $i < $perRow; $i++) {
                $cell = $table->addCell($cellW, ['bgColor' => 'F8FAFC']);
                $item = $chunk[$i] ?? null;
                if ($item === null) {
                    $cell->addText('');

                    continue;
                }
                $cell->addText(mb_strtoupper((string) $item['label']), ['size' => 7, 'color' => '64748B', 'bold' => true], ['spaceAfter' => 0]);
                $cell->addText((string) $item['value'], ['size' => 17, 'bold' => true, 'color' => '0F172A'], ['spaceAfter' => 0]);
                if (! empty($item['sub'])) {
                    $color = ($item['trend'] ?? null) === 'up' ? '15803D' : (($item['trend'] ?? null) === 'down' ? 'B91C1C' : '64748B');
                    $cell->addText((string) $item['sub'], ['size' => 8, 'color' => $color], ['spaceAfter' => 0]);
                }
            }
        }
        $section->addTextBreak(1);
    }

    private function table($section, array $b, int $width): void
    {
        if (($b['title'] ?? '') !== '') {
            $section->addTitle((string) $b['title'], 2);
        }
        $columns = $b['columns'];
        $weight = max(1, array_sum(array_column($columns, 'w')));
        $widths = array_map(fn ($c) => (int) floor($width * $c['w'] / $weight), $columns);

        $table = $section->addTable(['borderSize' => 4, 'borderColor' => 'CBD5E1', 'cellMargin' => 50]);
        $table->addRow(null, ['tblHeader' => true, 'cantSplit' => true]);
        foreach ($columns as $i => $col) {
            $table->addCell($widths[$i], ['bgColor' => '0F766E', 'valign' => 'center'])
                ->addText((string) $col['label'], ['bold' => true, 'size' => 8, 'color' => 'FFFFFF'], ['alignment' => $col['align'], 'spaceAfter' => 0]);
        }

        $rows = $b['rows'];
        $limit = $b['limit'] ?? null;
        $truncated = $limit !== null && count($rows) > $limit;
        if ($truncated) {
            $rows = array_slice($rows, 0, $limit);
        }

        foreach ($rows as $n => $row) {
            $table->addRow(null, ['cantSplit' => true]);
            foreach ($columns as $i => $col) {
                $table->addCell($widths[$i], $n % 2 === 1 ? ['bgColor' => 'F8FAFC'] : [])
                    ->addText(ReportText::cell($row[$col['k']] ?? null, $col['fmt']), ['size' => 8], ['alignment' => $col['align'], 'spaceAfter' => 0]);
            }
        }
        if (! empty($b['totals'])) {
            $table->addRow(null, ['cantSplit' => true]);
            foreach ($columns as $i => $col) {
                $value = $b['totals'][$col['k']] ?? null;
                $table->addCell($widths[$i], ['bgColor' => 'E2E8F0'])
                    ->addText($value === null ? '' : ReportText::cell($value, $col['fmt']), ['size' => 8, 'bold' => true], ['alignment' => $col['align'], 'spaceAfter' => 0]);
            }
        }
        if ($truncated) {
            $section->addText('… '.(count($b['rows']) - $limit).' ligne(s) supplémentaire(s) : voir l\'export Excel/CSV pour la liste complète.', ['italic' => true, 'size' => 8, 'color' => '64748B']);
        }
        $section->addTextBreak(1);
    }

    private function chart($section, array $b): void
    {
        $type = self::CHART_TYPES[$b['kind']] ?? 'column';
        $isPie = in_array($type, ['pie', 'doughnut'], true);
        $count = count($b['labels']);
        $height = $type === 'bar' ? max(7, min(22, 2.5 + $count * 0.55)) : 9;

        $section->addText((string) $b['title'], ['bold' => true, 'size' => 10, 'color' => '334155'], ['spaceAfter' => 40, 'keepNext' => true]);
        $style = [
            'width' => Converter::cmToEmu(23),
            'height' => Converter::cmToEmu($height),
            'showLegend' => $isPie || count($b['series']) > 1,
            'legendPosition' => 'b',
            'showAxisLabels' => true,
            'showGridY' => true,
            'colors' => array_slice(self::PALETTE, 0, $isPie ? max(1, $count) : count($b['series'])),
            'dataLabelOptions' => [
                'showVal' => ! $isPie && $count <= 15,
                'showCatName' => false,
                'showLegendKey' => false,
                'showSerName' => false,
                'showPercent' => $isPie,
                'showLeaderLines' => false,
                'showBubbleSize' => false,
            ],
        ];
        if ($isPie) {
            $style['colors'] = array_map(fn ($i) => self::PALETTE[$i % count(self::PALETTE)], range(0, max(0, $count - 1)));
        }

        try {
            $first = $b['series'][0];
            $chart = $section->addChart($type, array_map('strval', $b['labels']), $this->numbers($first['values']), $style, (string) $first['name']);
            if (! $isPie) {
                foreach (array_slice($b['series'], 1) as $series) {
                    $chart->addSeries(array_map('strval', $b['labels']), $this->numbers($series['values']), (string) $series['name']);
                }
            }
        } catch (\Throwable $e) {
            $section->addText('[Graphique non disponible : '.$e->getMessage().']', ['italic' => true, 'size' => 8, 'color' => 'B91C1C']);
        }
        $section->addTextBreak(1);
    }

    /** @return array<int,float|int> */
    private function numbers(array $values): array
    {
        return array_map(fn ($v) => $v === null ? 0 : $v + 0, $values);
    }

    private function toneColor(string $tone): string
    {
        return match ($tone) {
            'warn' => 'B45309',
            'ok' => '15803D',
            default => '475569',
        };
    }
}

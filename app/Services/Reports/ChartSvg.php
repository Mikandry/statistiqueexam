<?php

namespace App\Services\Reports;

/**
 * Graphiques SVG générés côté serveur (aucune dépendance JavaScript ni réseau).
 * Utilisés dans l'aperçu HTML et dans le PDF (via <img src="data:image/svg+xml;base64,...">).
 * On n'emploie que des formes simples (rect, line, polygon, path, circle, text) pour rester compatible dompdf.
 */
final class ChartSvg
{
    public const PALETTE = ['#0f766e', '#2563eb', '#f59e0b', '#7c3aed', '#dc2626', '#0891b2', '#65a30d', '#db2777', '#475569', '#ea580c'];
    public const KINDS = ['bar', 'hbar', 'line', 'pie', 'donut'];

    private const FONT = 'DejaVu Sans, Arial, sans-serif';

    /**
     * @param  array<int,string>  $labels
     * @param  array<int,array{name:string,values:array<int,int|float|null>}>  $series
     */
    public static function render(string $kind, array $labels, array $series, array $opts = []): string
    {
        $labels = array_values(array_map('strval', $labels));
        if ($labels === [] || $series === []) {
            return '';
        }

        return match ($kind) {
            'hbar' => self::hbar($labels, $series, $opts),
            'line' => self::line($labels, $series, $opts),
            'pie' => self::pie($labels, $series, $opts, false),
            'donut' => self::pie($labels, $series, $opts, true),
            default => self::bar($labels, $series, $opts),
        };
    }

    public static function asImgTag(string $svg, int $widthPx = 0): string
    {
        if ($svg === '') {
            return '';
        }
        $style = $widthPx > 0 ? "width:{$widthPx}px;" : 'width:100%;';

        return '<img alt="graphique" style="'.$style.'height:auto;" src="data:image/svg+xml;base64,'.base64_encode($svg).'">';
    }

    // ------------------------------------------------------------------ bar

    private static function bar(array $labels, array $series, array $opts): string
    {
        $w = (int) ($opts['width'] ?? 760);
        $n = count($labels);
        $rotate = $n > 6;
        $h = (int) ($opts['height'] ?? 320);
        $left = 62;
        $right = 16;
        $top = count($series) > 1 ? 34 : 16;
        $bottom = $rotate ? 92 : 40;
        $plotW = $w - $left - $right;
        $plotH = $h - $top - $bottom;

        [$yMin, $yMax, $step] = self::scale($series);
        $span = max(1e-9, $yMax - $yMin);
        $y = fn (float $v): float => $top + $plotH * ($yMax - $v) / $span;

        $out = self::open($w, $h);
        $out .= self::legend($series, $left, 10);
        for ($t = $yMin; $t <= $yMax + $step / 2; $t += $step) {
            $ty = round($y($t), 1);
            $out .= '<line x1="'.$left.'" y1="'.$ty.'" x2="'.($w - $right).'" y2="'.$ty.'" stroke="#e2e8f0" stroke-width="1"/>';
            $out .= self::text($left - 6, $ty + 3, self::num($t), 10, '#64748b', 'end');
        }

        $groupW = $plotW / $n;
        $k = count($series);
        $barW = max(2, ($groupW * 0.72) / $k);
        $zeroY = round($y(0), 1);
        foreach ($series as $si => $s) {
            $color = self::PALETTE[$si % count(self::PALETTE)];
            foreach ($labels as $i => $label) {
                $v = $s['values'][$i] ?? null;
                if ($v === null) {
                    continue;
                }
                $x = $left + $i * $groupW + ($groupW - $barW * $k) / 2 + $si * $barW;
                $vy = round($y((float) $v), 1);
                $by = min($vy, $zeroY);
                $bh = max(0.5, abs($zeroY - $vy));
                $out .= '<rect x="'.round($x, 1).'" y="'.$by.'" width="'.round($barW - 1, 1).'" height="'.round($bh, 1).'" fill="'.$color.'"/>';
                if ($n <= 12 && $k <= 2) {
                    $out .= self::text($x + ($barW - 1) / 2, ($v >= 0 ? $by - 3 : $by + $bh + 10), self::num((float) $v), 9, '#334155', 'middle');
                }
            }
        }
        $out .= '<line x1="'.$left.'" y1="'.$zeroY.'" x2="'.($w - $right).'" y2="'.$zeroY.'" stroke="#94a3b8" stroke-width="1"/>';

        foreach ($labels as $i => $label) {
            $cx = $left + $i * $groupW + $groupW / 2;
            $ly = $h - $bottom + 14;
            $out .= $rotate
                ? self::text($cx, $ly, self::cut($label, 16), 9, '#334155', 'end', -35)
                : self::text($cx, $ly, self::cut($label, 18), 10, '#334155', 'middle');
        }

        return $out.'</svg>';
    }

    // ----------------------------------------------------------------- hbar

    private static function hbar(array $labels, array $series, array $opts): string
    {
        $w = (int) ($opts['width'] ?? 760);
        $n = count($labels);
        $k = count($series);
        $rowH = 16 * $k + 8;
        $top = $k > 1 ? 30 : 8;
        $left = 230;
        $right = 70;
        $h = $top + $n * $rowH + 12;
        $plotW = $w - $left - $right;

        $values = [];
        foreach ($series as $s) {
            foreach ($s['values'] as $v) {
                if ($v !== null) {
                    $values[] = (float) $v;
                }
            }
        }
        $xMax = max(0.0, $values === [] ? 0.0 : max($values));
        $xMin = min(0.0, $values === [] ? 0.0 : min($values));
        $span = max(1e-9, $xMax - $xMin);
        $x = fn (float $v): float => $left + $plotW * ($v - $xMin) / $span;
        $zeroX = round($x(0), 1);

        $out = self::open($w, $h);
        $out .= self::legend($series, $left, 8);
        foreach ($labels as $i => $label) {
            $rowTop = $top + $i * $rowH;
            $out .= self::text($left - 8, $rowTop + $rowH / 2 + 3, self::cut($label, 36), 10, '#334155', 'end');
            foreach ($series as $si => $s) {
                $v = $s['values'][$i] ?? null;
                if ($v === null) {
                    continue;
                }
                $vx = round($x((float) $v), 1);
                $bx = min($vx, $zeroX);
                $bw = max(0.5, abs($vx - $zeroX));
                $by = $rowTop + 3 + $si * 16;
                $out .= '<rect x="'.$bx.'" y="'.$by.'" width="'.round($bw, 1).'" height="13" fill="'.self::PALETTE[$si % count(self::PALETTE)].'"/>';
                $out .= self::text(($v >= 0 ? $bx + $bw + 4 : $bx - 4), $by + 10, self::num((float) $v), 9, '#334155', $v >= 0 ? 'start' : 'end');
            }
        }
        $out .= '<line x1="'.$zeroX.'" y1="'.$top.'" x2="'.$zeroX.'" y2="'.($h - 8).'" stroke="#94a3b8" stroke-width="1"/>';

        return $out.'</svg>';
    }

    // ----------------------------------------------------------------- line

    private static function line(array $labels, array $series, array $opts): string
    {
        $w = (int) ($opts['width'] ?? 760);
        $h = (int) ($opts['height'] ?? 320);
        $n = count($labels);
        $rotate = $n > 8;
        $left = 62;
        $right = 20;
        $top = count($series) > 1 ? 34 : 18;
        $bottom = $rotate ? 80 : 40;
        $plotW = $w - $left - $right;
        $plotH = $h - $top - $bottom;

        [$yMin, $yMax, $step] = self::scale($series);
        $span = max(1e-9, $yMax - $yMin);
        $y = fn (float $v): float => $top + $plotH * ($yMax - $v) / $span;
        $xAt = fn (int $i): float => $n === 1 ? $left + $plotW / 2 : $left + $plotW * $i / ($n - 1);

        $out = self::open($w, $h);
        $out .= self::legend($series, $left, 10);
        for ($t = $yMin; $t <= $yMax + $step / 2; $t += $step) {
            $ty = round($y($t), 1);
            $out .= '<line x1="'.$left.'" y1="'.$ty.'" x2="'.($w - $right).'" y2="'.$ty.'" stroke="#e2e8f0" stroke-width="1"/>';
            $out .= self::text($left - 6, $ty + 3, self::num($t), 10, '#64748b', 'end');
        }

        foreach ($series as $si => $s) {
            $color = self::PALETTE[$si % count(self::PALETTE)];
            $points = [];
            foreach ($labels as $i => $label) {
                $v = $s['values'][$i] ?? null;
                if ($v !== null) {
                    $points[] = [round($xAt($i), 1), round($y((float) $v), 1), (float) $v];
                }
            }
            if (count($points) > 1) {
                $out .= '<polyline fill="none" stroke="'.$color.'" stroke-width="2.5" points="'.implode(' ', array_map(fn ($p) => $p[0].','.$p[1], $points)).'"/>';
            }
            foreach ($points as $p) {
                $out .= '<circle cx="'.$p[0].'" cy="'.$p[1].'" r="3.5" fill="'.$color.'"/>';
                if ($n <= 12) {
                    $out .= self::text($p[0], $p[1] - 8, self::num($p[2]), 9, '#334155', 'middle');
                }
            }
        }
        foreach ($labels as $i => $label) {
            $out .= $rotate
                ? self::text($xAt($i), $h - $bottom + 14, self::cut($label, 14), 9, '#334155', 'end', -35)
                : self::text($xAt($i), $h - $bottom + 16, self::cut($label, 16), 10, '#334155', 'middle');
        }

        return $out.'</svg>';
    }

    // ------------------------------------------------------------------ pie

    private static function pie(array $labels, array $series, array $opts, bool $donut): string
    {
        $w = (int) ($opts['width'] ?? 760);
        $values = [];
        foreach ($labels as $i => $label) {
            $v = (float) ($series[0]['values'][$i] ?? 0);
            if ($v > 0) {
                $values[] = [$label, $v];
            }
        }
        if ($values === []) {
            return '';
        }
        $total = array_sum(array_column($values, 1));
        $h = max(260, 30 + count($values) * 22);
        $r = min(115, ($h - 30) / 2);
        $cx = 150;
        $cy = $h / 2;

        $out = self::open($w, $h);
        $angle = -M_PI / 2;
        foreach ($values as $i => [$label, $v]) {
            $color = self::PALETTE[$i % count(self::PALETTE)];
            $sweep = $v / $total * 2 * M_PI;
            if (count($values) === 1) {
                $out .= '<circle cx="'.$cx.'" cy="'.$cy.'" r="'.$r.'" fill="'.$color.'"/>';
            } else {
                $pts = [];
                $steps = max(2, (int) ceil($sweep / (M_PI / 60)));
                for ($s = 0; $s <= $steps; $s++) {
                    $a = $angle + $sweep * $s / $steps;
                    $pts[] = round($cx + $r * cos($a), 1).','.round($cy + $r * sin($a), 1);
                }
                $out .= '<polygon fill="'.$color.'" stroke="#ffffff" stroke-width="1.5" points="'.round($cx, 1).','.round($cy, 1).' '.implode(' ', $pts).'"/>';
            }
            if ($v / $total >= 0.06) {
                $mid = $angle + $sweep / 2;
                $lr = $donut ? $r * 0.78 : $r * 0.62;
                $out .= self::text($cx + $lr * cos($mid), $cy + $lr * sin($mid) + 3, number_format($v / $total * 100, 0).'%', 10, '#ffffff', 'middle');
            }
            $angle += $sweep;
        }
        if ($donut) {
            $out .= '<circle cx="'.$cx.'" cy="'.$cy.'" r="'.round($r * 0.52, 1).'" fill="#ffffff"/>';
            $out .= self::text($cx, $cy - 2, self::num($total), 14, '#0f172a', 'middle');
            $out .= self::text($cx, $cy + 13, 'total', 9, '#64748b', 'middle');
        }

        $ly = max(18, ($h - count($values) * 22) / 2 + 12);
        foreach ($values as $i => [$label, $v]) {
            $color = self::PALETTE[$i % count(self::PALETTE)];
            $out .= '<rect x="320" y="'.round($ly - 10 + $i * 22, 1).'" width="12" height="12" fill="'.$color.'"/>';
            $out .= self::text(340, $ly + $i * 22, self::cut($label, 34).' — '.self::num($v).' ('.number_format($v / $total * 100, 1, ',', ' ').' %)', 11, '#334155', 'start');
        }

        return $out.'</svg>';
    }

    // -------------------------------------------------------------- helpers

    private static function open(int $w, int $h): string
    {
        return '<svg xmlns="http://www.w3.org/2000/svg" width="'.$w.'" height="'.$h.'" viewBox="0 0 '.$w.' '.$h.'" font-family="'.self::FONT.'">'
            .'<rect x="0" y="0" width="'.$w.'" height="'.$h.'" fill="#ffffff"/>';
    }

    private static function legend(array $series, int $x, int $y): string
    {
        if (count($series) < 2) {
            return '';
        }
        $out = '';
        $cursor = $x;
        foreach ($series as $i => $s) {
            $out .= '<rect x="'.$cursor.'" y="'.($y - 8).'" width="12" height="12" fill="'.self::PALETTE[$i % count(self::PALETTE)].'"/>';
            $out .= self::text($cursor + 17, $y + 2, (string) $s['name'], 11, '#334155', 'start');
            $cursor += 40 + 7 * mb_strlen((string) $s['name']);
        }

        return $out;
    }

    private static function text(float $x, float $y, string $text, int $size, string $fill, string $anchor = 'start', int $rotate = 0): string
    {
        $transform = $rotate !== 0 ? ' transform="rotate('.$rotate.' '.round($x, 1).' '.round($y, 1).')"' : '';

        return '<text x="'.round($x, 1).'" y="'.round($y, 1).'" font-size="'.$size.'" fill="'.$fill.'" text-anchor="'.$anchor.'"'.$transform.'>'
            .htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8').'</text>';
    }

    private static function cut(string $label, int $max): string
    {
        return mb_strlen($label) > $max ? mb_substr($label, 0, $max - 1).'…' : $label;
    }

    private static function num(float $v): string
    {
        $abs = abs($v);
        if ($abs >= 10 || floor($v) === $v) {
            return number_format($v, 0, ',', ' ');
        }

        return number_format($v, 1, ',', ' ');
    }

    /** @return array{0:float,1:float,2:float} yMin, yMax, step */
    private static function scale(array $series): array
    {
        $values = [0.0];
        foreach ($series as $s) {
            foreach ($s['values'] as $v) {
                if ($v !== null) {
                    $values[] = (float) $v;
                }
            }
        }
        $min = min($values);
        $max = max($values);
        if ($max === $min) {
            $max = $min + 1;
        }
        $raw = ($max - $min) / 5;
        $pow = 10 ** floor(log10($raw));
        $norm = $raw / $pow;
        $step = ($norm <= 1 ? 1 : ($norm <= 2 ? 2 : ($norm <= 5 ? 5 : 10))) * $pow;

        return [floor($min / $step) * $step, ceil($max / $step) * $step, $step];
    }
}

<?php

namespace App\Services;

/**
 * Découpe équitable d'une suite ordonnée d'« atomes » (un PE, une grande enveloppe…) en morceaux consécutifs.
 *
 * Les atomes consécutifs qui portent le même identifiant de bloc (même centre, même CISCO, même DREN…)
 * forment un bloc qu'on ne coupe jamais : c'est ce qui permet de choisir où s'arrêtent les groupes ou les agents
 * (à la fin d'une DREN, d'une CISCO, d'un centre, ou n'importe où au PE près).
 * Chaque coupure est placée au bloc dont le cumul est le plus proche de la part théorique : avec des blocs d'un PE,
 * deux agents ne diffèrent jamais de plus d'un PE.
 */
final class EquitableSplitter
{
    public const GROUP_LEVELS = [
        'DREN' => 'Chaque groupe finit à la fin d\'une région (DREN)',
        'CISCO' => 'Chaque groupe finit à la fin d\'une CISCO',
        'CENTRE' => 'Chaque groupe finit à la fin d\'un centre',
        'PE' => 'Au PE près (un centre peut être partagé entre deux groupes)',
    ];

    public const AGENT_LEVELS = [
        'PE' => 'Au PE près : parts égales à un PE près (un centre peut être partagé)',
        'CENTRE' => 'Centres entiers (un centre n\'est jamais partagé)',
        'CISCO' => 'CISCO entières',
        'DREN' => 'Régions (DREN) entières',
    ];

    /**
     * @param  array<int,string>  $blockIds  identifiant de bloc de chaque atome, dans l'ordre
     * @param  array<int,int|float>  $weights  poids de chaque atome (nombre de PE)
     * @param  array<int,int|float>  $shares  part souhaitée de chaque morceau (≥ 0 ; 0 = ce morceau ne reçoit rien)
     * @return array<int,int> numéro de morceau (0..K-1) de chaque atome
     */
    public static function split(array $blockIds, array $weights, array $shares): array
    {
        $weights = array_values($weights);
        $blockIds = array_values($blockIds);
        $shares = array_values($shares);
        $n = count($weights);
        $k = count($shares);
        if ($n === 0) {
            return [];
        }
        if ($k <= 1) {
            return array_fill(0, $n, 0);
        }

        // Blocs insécables : suites d'atomes consécutifs de même identifiant.
        $blocks = [];
        foreach ($weights as $i => $w) {
            if ($i > 0 && $blockIds[$i] === $blockIds[$i - 1]) {
                $last = count($blocks) - 1;
                $blocks[$last]['end'] = $i;
                $blocks[$last]['w'] += $w;
            } else {
                $blocks[] = ['start' => $i, 'end' => $i, 'w' => $w];
            }
        }
        $nb = count($blocks);

        $prefix = [0];
        foreach ($blocks as $b) {
            $prefix[] = $prefix[count($prefix) - 1] + $b['w'];
        }
        $total = $prefix[$nb];

        $sumShares = array_sum($shares);
        if ($sumShares <= 0) {
            $shares = array_fill(0, $k, 1);
            $sumShares = $k;
        }
        $positive = array_map(fn ($s) => $s > 0, $shares);

        // Moins de blocs que de morceaux : un bloc par morceau, dans l'ordre, les derniers morceaux restent vides.
        $positiveIndexes = array_keys(array_filter($positive));
        if ($nb <= count($positiveIndexes)) {
            $result = [];
            foreach ($blocks as $b => $block) {
                for ($a = $block['start']; $a <= $block['end']; $a++) {
                    $result[$a] = $positiveIndexes[$b];
                }
            }

            return $result;
        }

        $cuts = [];
        $prev = 0;
        $cum = 0.0;
        for ($i = 0; $i < $k - 1; $i++) {
            $cum += $shares[$i] / $sumShares * $total;

            $needAfter = 0;
            for ($j = $i + 1; $j < $k; $j++) {
                if ($positive[$j]) {
                    $needAfter++;
                }
            }
            $lo = $prev + ($positive[$i] ? 1 : 0);
            $hi = $nb - $needAfter;
            if ($hi < $prev) {
                $hi = $prev;
            }
            if ($lo > $hi) {
                $lo = $hi;
            }

            $best = $lo;
            $bestDiff = abs($prefix[$lo] - $cum);
            for ($c = $lo + 1; $c <= $hi; $c++) {
                $diff = abs($prefix[$c] - $cum);
                if ($diff < $bestDiff) {
                    $best = $c;
                    $bestDiff = $diff;
                } elseif ($prefix[$c] > $cum) {
                    break;
                }
            }
            $cuts[] = $best;
            $prev = $best;
        }

        // Affinage : on déplace une coupure d'un bloc tant que cela rapproche chaque morceau de sa part théorique.
        $targets = array_map(fn ($share) => $share / $sumShares * $total, $shares);
        $cost = function (array $c) use ($prefix, $targets, $nb, $k): float {
            $bounds = array_merge([0], $c, [$nb]);
            $sum = 0.0;
            for ($i = 0; $i < $k; $i++) {
                $sum += ($prefix[$bounds[$i + 1]] - $prefix[$bounds[$i]] - $targets[$i]) ** 2;
            }

            return $sum;
        };
        $current = $cost($cuts);
        for ($pass = 0; $pass < 200; $pass++) {
            $improved = false;
            for ($i = 0; $i < $k - 1; $i++) {
                if (! $positive[$i] || ! $positive[$i + 1]) {
                    continue;
                }
                foreach ([-1, 1] as $step) {
                    $candidate = $cuts[$i] + $step;
                    $left = ($i > 0 ? $cuts[$i - 1] : 0) + 1;
                    $right = ($i + 1 < $k - 1 ? $cuts[$i + 1] : $nb) - 1;
                    if ($candidate < $left || $candidate > $right) {
                        continue;
                    }
                    $trial = $cuts;
                    $trial[$i] = $candidate;
                    $value = $cost($trial);
                    if ($value < $current - 1e-9) {
                        $cuts = $trial;
                        $current = $value;
                        $improved = true;
                    }
                }
            }
            if (! $improved) {
                break;
            }
        }

        $chunkOfBlock = [];
        $start = 0;
        foreach (array_merge($cuts, [$nb]) as $chunk => $end) {
            for ($b = $start; $b < $end; $b++) {
                $chunkOfBlock[$b] = $chunk;
            }
            $start = $end;
        }

        $result = [];
        foreach ($blocks as $b => $block) {
            for ($a = $block['start']; $a <= $block['end']; $a++) {
                $result[$a] = $chunkOfBlock[$b] ?? ($k - 1);
            }
        }

        return $result;
    }

    /**
     * Répartit des blocs entiers (centres, CISCO, DREN) au plus juste, sans exiger qu'ils se suivent :
     * on place les plus gros blocs d'abord, chacun dans le morceau qui a le plus grand déficit par rapport à sa part.
     * C'est la méthode qui donne les écarts les plus faibles quand on ne peut pas couper un centre.
     *
     * @param  array<int,string>  $blockIds
     * @param  array<int,int|float>  $weights
     * @param  array<int,float|int>  $shares
     * @return array<int,int> numéro de morceau de chaque atome
     */
    public static function balanceBlocks(array $blockIds, array $weights, array $shares): array
    {
        $weights = array_values($weights);
        $blockIds = array_values($blockIds);
        $shares = array_values($shares);
        $n = count($weights);
        $k = count($shares);
        if ($n === 0) {
            return [];
        }
        if ($k <= 1) {
            return array_fill(0, $n, 0);
        }

        $blocks = [];
        foreach ($weights as $i => $w) {
            if ($i > 0 && $blockIds[$i] === $blockIds[$i - 1]) {
                $last = count($blocks) - 1;
                $blocks[$last]['end'] = $i;
                $blocks[$last]['w'] += $w;
            } else {
                $blocks[] = ['start' => $i, 'end' => $i, 'w' => $w];
            }
        }

        $total = array_sum(array_column($blocks, 'w'));
        $sumShares = array_sum($shares);
        if ($sumShares <= 0) {
            $shares = array_fill(0, $k, 1);
            $sumShares = $k;
        }
        $targets = array_map(fn ($share) => $share / $sumShares * $total, $shares);
        $load = array_fill(0, $k, 0.0);

        $order = array_keys($blocks);
        usort($order, fn ($a, $b) => ($blocks[$b]['w'] <=> $blocks[$a]['w']) ?: ($a <=> $b));

        $owner = [];
        foreach ($order as $b) {
            $best = null;
            $bestValue = null;
            for ($c = 0; $c < $k; $c++) {
                if ($targets[$c] <= 0) {
                    continue;
                }
                $value = $targets[$c] - $load[$c];
                if ($bestValue === null || $value > $bestValue + 1e-9) {
                    $best = $c;
                    $bestValue = $value;
                }
            }
            $best ??= 0;
            $owner[$b] = $best;
            $load[$best] += $blocks[$b]['w'];
        }

        $result = [];
        foreach ($blocks as $b => $block) {
            for ($a = $block['start']; $a <= $block['end']; $a++) {
                $result[$a] = $owner[$b];
            }
        }

        return $result;
    }
}

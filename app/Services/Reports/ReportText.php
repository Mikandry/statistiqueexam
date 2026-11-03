<?php

namespace App\Services\Reports;

use Illuminate\Support\Str;

/** Petits utilitaires de texte partagés par les services de rapport. */
final class ReportText
{
    /** Clé de comparaison : minuscules, sans accents, sans ponctuation, espaces simples. */
    public static function norm(?string $value): string
    {
        $ascii = Str::ascii(mb_strtolower(trim((string) $value)));
        $clean = preg_replace('/[^a-z0-9]+/', ' ', $ascii) ?? $ascii;

        return trim($clean);
    }

    /**
     * Normalisation historique (iconv) utilisée par l'ancien module pour calculer `centre_key`.
     * À conserver telle quelle : le rapport statistique existant compare ces empreintes.
     */
    public static function legacyNorm(string $value): string
    {
        $value = trim(mb_strtolower($value));
        $value = preg_replace('/\s+/', ' ', $value) ?? $value;
        $normalized = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);

        return $normalized !== false ? $normalized : $value;
    }

    public static function legacyCentreKey(string $type, string $dren, string $cisco, string $cc, string $ce): string
    {
        return hash('sha256', implode('|', [
            self::legacyNorm($type),
            self::legacyNorm($dren),
            self::legacyNorm($cisco),
            self::legacyNorm($cc),
            self::legacyNorm($ce),
        ]));
    }

    /** « 2025-2026 » → « 2024-2025 » ; « 2026 » → « 2025 ». */
    public static function previousYear(string $annee): ?string
    {
        $annee = trim($annee);
        if (preg_match('/^(\d{4})\s*-\s*(\d{4})$/', $annee, $m) === 1) {
            return ((int) $m[1] - 1).'-'.((int) $m[2] - 1);
        }
        if (preg_match('/^\d{4}$/', $annee) === 1) {
            return (string) ((int) $annee - 1);
        }

        return null;
    }

    /** Libellé de type de handicap homogène : « déficience  VISUELLE » → « Déficience visuelle ». */
    public static function handicapLabel(?string $raw): string
    {
        $clean = preg_replace('/\s+/', ' ', trim((string) $raw)) ?? trim((string) $raw);
        if ($clean === '') {
            return 'Non précisé';
        }

        return mb_strtoupper(mb_substr($clean, 0, 1)).mb_strtolower(mb_substr($clean, 1));
    }

    public static function int(mixed $value): ?int
    {
        if ($value === null) {
            return null;
        }
        $text = trim((string) $value);
        if ($text === '') {
            return null;
        }
        $text = str_replace(["\u{00A0}", "\u{202F}", ' '], '', $text);
        $text = str_replace(',', '.', $text);

        return is_numeric($text) ? max(0, (int) round((float) $text)) : null;
    }

    public static function fmt(int|float|null $value, int $decimals = 0): string
    {
        return $value === null ? '—' : number_format((float) $value, $decimals, ',', ' ');
    }

    public static function pct(?float $value, int $decimals = 1, bool $sign = false): string
    {
        if ($value === null) {
            return '—';
        }
        $text = number_format($value, $decimals, ',', ' ');

        return ($sign && $value > 0 ? '+' : '').$text.' %';
    }

    public static function delta(?int $value): string
    {
        if ($value === null) {
            return '—';
        }

        return ($value > 0 ? '+' : '').number_format($value, 0, ',', ' ');
    }

    /** Formate une valeur de tableau selon le format de colonne (text, int, dec1, pct, pctsign, delta). */
    public static function cell(mixed $value, string $fmt): string
    {
        if ($value === null || $value === '') {
            return $fmt === 'text' ? '' : '—';
        }

        return match ($fmt) {
            'auto' => is_int($value) ? self::fmt($value) : self::fmt((float) $value, 1),
            'int' => self::fmt((int) $value),
            'dec1' => self::fmt((float) $value, 1),
            'pct' => self::pct((float) $value),
            'pctsign' => self::pct((float) $value, 1, true),
            'delta' => is_float($value) && floor($value) !== $value
                ? (($value > 0 ? '+' : '').number_format($value, 1, ',', ' '))
                : self::delta((int) $value),
            default => (string) $value,
        };
    }
}

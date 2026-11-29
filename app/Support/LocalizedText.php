<?php

namespace App\Support;

/**
 * Free-form text stored as an English column plus a `<column>_fr` column (Arffornia_Website#100, ADR 0009).
 * Fallback: the requested locale, then English, then the other one. Blank counts as missing.
 */
final class LocalizedText
{
    public static function pick(?string $en, ?string $fr, string $locale): ?string
    {
        $en = self::filled($en);
        $fr = self::filled($fr);

        return $locale === 'fr' ? ($fr ?? $en) : ($en ?? $fr);
    }

    private static function filled(?string $text): ?string
    {
        return $text === null || trim($text) === '' ? null : $text;
    }
}

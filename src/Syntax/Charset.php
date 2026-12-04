<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Syntax;

final class Charset
{
    // Partners declare UNOC for both encodings, so the bytes decide, not UNB S001.
    public static function detect(string $bytes): string
    {
        return mb_check_encoding($bytes, 'UTF-8') && preg_match('/[\x80-\xFF]/', $bytes) === 1
            ? 'UTF-8'
            : 'ISO-8859-1';
    }

    public static function toUtf8(string $bytes): string
    {
        if (str_starts_with($bytes, "\xEF\xBB\xBF")) {
            $bytes = substr($bytes, 3);
        }

        return mb_check_encoding($bytes, 'UTF-8') ? $bytes : mb_convert_encoding($bytes, 'UTF-8', 'ISO-8859-1');
    }

    public static function fromUtf8(string $text, string $charset): string
    {
        if ($charset === 'UTF-8') {
            return $text;
        }

        $text = strtr($text, [
            '€' => 'EUR', '–' => '-', '—' => '-', '−' => '-', '…' => '...',
            '„' => '"', '“' => '"', '”' => '"', '‚' => "'", '‘' => "'", '’' => "'",
        ]);
        $previous = mb_substitute_character();
        mb_substitute_character(0x3F); // anything else Latin-1 cannot hold becomes "?"
        try {
            return mb_convert_encoding($text, 'ISO-8859-1', 'UTF-8');
        } finally {
            mb_substitute_character($previous);
        }
    }
}

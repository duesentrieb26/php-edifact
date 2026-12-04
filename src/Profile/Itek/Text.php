<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Profile\Itek;

final class Text
{
    // UNOC has neither character and writes them longer. Replaced here, before the limits are applied,
    // so that a full line does not grow past its limit on the wire.
    private const GROWING = ['€' => 'EUR', '…' => '...'];

    /**
     * Wraps at word boundaries; a word longer than $width is split hard; lines beyond $maxLines are dropped.
     *
     * @return list<string>
     */
    public static function wrap(string $text, int $width, int $maxLines): array
    {
        $lines = [];
        $line = '';
        foreach (preg_split('/\s+/u', trim(strtr($text, self::GROWING)), -1, PREG_SPLIT_NO_EMPTY) as $word) {
            if ($line !== '' && mb_strlen($line) + 1 + mb_strlen($word) <= $width) {
                $line .= ' ' . $word;
                continue;
            }
            if ($line !== '') {
                $lines[] = $line;
            }
            $pieces = mb_str_split($word, $width);
            $line = array_pop($pieces);
            array_push($lines, ...$pieces);
        }
        if ($line !== '') {
            $lines[] = $line;
        }

        return array_slice($lines, 0, $maxLines);
    }

    /**
     * Splits by position, e.g. chunks($t, 35, 5) gives characters 1-35 and 36-40; the rest is dropped.
     *
     * @return list<string>
     */
    public static function chunks(string $text, int ...$sizes): array
    {
        $chunks = [];
        $offset = 0;
        foreach ($sizes as $size) {
            $chunk = mb_substr($text, $offset, $size);
            if ($chunk === '') {
                break;
            }
            $chunks[] = $chunk;
            $offset += $size;
        }

        return $chunks;
    }

    /** Trims, turns line breaks and other whitespace runs into single spaces, and cuts to $max characters. */
    public static function cut(?string $text, int $max): string
    {
        return mb_substr(trim(preg_replace('/\s+/u', ' ', strtr($text ?? '', self::GROWING)) ?? ''), 0, $max);
    }

    /** Null, '' and whitespace all mean "not set". */
    public static function isSet(?string $value): bool
    {
        return trim($value ?? '') !== '';
    }

    /** '' on the wire is "not set" in a document; '0' is a value. */
    public static function opt(string $value): ?string
    {
        return $value === '' ? null : $value;
    }
}

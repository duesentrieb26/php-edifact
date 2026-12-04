<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Profile\Itek;

use Duesentrieb26\PhpEdifact\Exception\EdifactException;
use Duesentrieb26\PhpEdifact\Problems;

/** Decimal strings: '12.50' in documents, '12,50' on the wire. Digits are never added or removed. */
final class Num
{
    private const DECIMAL = '/^-?\d+(\.\d+)?\z/';

    public static function toEdi(string $label, string $decimal, Problems $problems): string
    {
        if (preg_match(self::DECIMAL, $decimal) !== 1) {
            $problems->add(sprintf('%s "%s" is not a decimal number like 12.50', $label, $decimal));

            return '';
        }

        return str_replace('.', ',', $decimal);
    }

    /**
     * Accepts both decimal marks: partners send a point even where the guide asks for a comma.
     *
     * @throws EdifactException when the value is not a plain number, e.g. '1.234,56'; guessing would change amounts
     */
    public static function fromEdi(string $raw): string
    {
        $decimal = str_replace(',', '.', trim($raw));
        if (preg_match(self::DECIMAL, $decimal) !== 1) {
            throw new EdifactException(sprintf('"%s" is not a number', $raw));
        }

        return $decimal;
    }
}

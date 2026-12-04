<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Tests\Syntax;

use Duesentrieb26\PhpEdifact\Syntax\Charset;
use PHPUnit\Framework\TestCase;

final class CharsetTest extends TestCase
{
    public function testDetectsAndConvertsLatin1(): void
    {
        $latin1 = "B\xFCrogeb\xE4ude";
        self::assertSame('ISO-8859-1', Charset::detect($latin1));
        self::assertSame('Bürogebäude', Charset::toUtf8($latin1));
    }

    public function testKeepsUtf8(): void
    {
        self::assertSame('UTF-8', Charset::detect('Bürogebäude'));
        self::assertSame('Bürogebäude', Charset::toUtf8('Bürogebäude'));
        self::assertSame('ISO-8859-1', Charset::detect('plain ascii'));
    }

    public function testReplacesWhatLatin1CannotHold(): void
    {
        self::assertSame('5 EUR - "ok" ?', Charset::fromUtf8('5 € – „ok“ 😀', 'ISO-8859-1'));
        self::assertSame('5 € – „ok“ 😀', Charset::fromUtf8('5 € – „ok“ 😀', 'UTF-8'));
        self::assertSame("B\xFCro", Charset::fromUtf8('Büro', 'ISO-8859-1'));
        self::assertSame('5 - 3', Charset::fromUtf8('5 − 3', 'ISO-8859-1'));   // minus sign U+2212
    }
}

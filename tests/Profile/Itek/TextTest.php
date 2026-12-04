<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Tests\Profile\Itek;

use Duesentrieb26\PhpEdifact\Profile\Itek\Text;
use PHPUnit\Framework\TestCase;

final class TextTest extends TestCase
{
    public function testWrapOnWordBoundaries(): void
    {
        self::assertSame(['Freier Text der', 'eine manuelle'], Text::wrap('Freier Text der eine manuelle Bearbeitung', 15, 2));
        self::assertSame(['äöüäö', 'üäöüä'], Text::wrap('äöüäöüäöüäöü', 5, 2));      // hard split, multibyte-safe
        self::assertSame([], Text::wrap('   ', 70, 5));
        self::assertSame(['kurz'], Text::wrap('  kurz  ', 70, 5));
    }

    public function testChunks(): void
    {
        self::assertSame(['Bitte die 5 St. Einschraubheizungen', ' und '], Text::chunks('Bitte die 5 St. Einschraubheizungen und mehr', 35, 5));
        self::assertSame(['kurz'], Text::chunks('kurz', 35, 5));
        self::assertSame([], Text::chunks('', 35, 5));
    }

    public function testCut(): void
    {
        self::assertSame('äöü', Text::cut(' äöüäöü ', 3));
        self::assertSame('', Text::cut(null, 3));
        self::assertSame('Zeile 1 Zeile 2', Text::cut("Zeile 1\r\nZeile 2", 35));   // no line breaks inside a segment
    }

    /** "€" and "…" go out as "EUR" and "...": the limits count what is written, or a full line would grow past them. */
    public function testCharactersThatGrowOnTheWireAreCountedAsWritten(): void
    {
        self::assertSame(['10 EUR', 'netto'], Text::wrap('10 € netto', 6, 5));
        self::assertSame('10 EUR...', Text::cut('10 €… und mehr', 9));
    }

    public function testIsSet(): void
    {
        self::assertFalse(Text::isSet(null));
        self::assertFalse(Text::isSet(''));
        self::assertFalse(Text::isSet('  '));
        self::assertTrue(Text::isSet('0'));
    }

    public function testOptTurnsAnEmptyValueIntoNull(): void
    {
        self::assertNull(Text::opt(''));
        self::assertSame('0', Text::opt('0'));
    }
}

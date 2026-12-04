<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Tests\Syntax;

use Duesentrieb26\PhpEdifact\Exception\SyntaxException;
use Duesentrieb26\PhpEdifact\Syntax\Charset;
use Duesentrieb26\PhpEdifact\Syntax\Segment;
use Duesentrieb26\PhpEdifact\Syntax\Tokenizer;
use PHPUnit\Framework\TestCase;

final class TokenizerTest extends TestCase
{
    private const FIXTURE = __DIR__ . '/../fixtures/itek35/orders-inbound.edi';

    public function testParsesRealInboundOrder(): void
    {
        [$d, $segments] = Tokenizer::parse(file_get_contents(self::FIXTURE));
        self::assertSame('.', $d->decimal);
        self::assertCount(26, $segments);                       // UNB..UNZ, UNA not counted
        self::assertSame('UNB', $segments[0]->tag);
        self::assertSame('YK8', $segments[2]->get(0));          // BGM
        self::assertSame('+49 (0123) 4567 - 205', $segments[8]->get(0));        // COM, "?+" released
        self::assertSame('lt. Werksangebot: 700505', $segments[17]->get(2, 3)); // IMD, "?:" released
        self::assertSame('', $segments[2]->get(5, 2));          // absent element/component
    }

    public function testDefaultsApplyWithoutUna(): void
    {
        [$d, $segments] = Tokenizer::parse("UNB+UNOC:3+A+B'UNZ+0+1'");
        self::assertSame(',', $d->decimal);
        self::assertCount(2, $segments);
    }

    /** A space as the fourth service character means "no release character" (ISO 9735). */
    public function testSpaceAsReleaseCharacterMeansNone(): void
    {
        [, $segments] = Tokenizer::parse("UNA:+.  'FTX+ZZZ+++ab cd?'");
        self::assertSame('ab cd?', $segments[0]->get(3));
    }

    public function testIgnoresBomAndLineBreaksBetweenSegments(): void
    {
        $text = Charset::toUtf8("\xEF\xBB\xBFUNA:+,? '\r\nUNB+UNOC:3+A+B'\r\nUNZ+0+1'\r\n");
        [, $segments] = Tokenizer::parse($text);
        self::assertSame(['UNB', 'UNZ'], array_map(fn (Segment $s) => $s->tag, $segments));
    }

    public function testFormatEscapesAndDropsTrailingEmpties(): void
    {
        $out = Tokenizer::format([
            Segment::of('NAD', 'ST', '', '', ["a+b:c'd?e", '', ''], '', ''),
        ]);
        self::assertSame("NAD+ST+++a?+b?:c?'d??e'", $out);
    }

    public function testFormatParseRoundTripOfFixture(): void
    {
        $text = file_get_contents(self::FIXTURE);
        [$d, $segments] = Tokenizer::parse($text);
        self::assertSame($text, $d->una() . Tokenizer::format($segments, $d));
    }

    public function testUnterminatedSegmentThrows(): void
    {
        $this->expectException(SyntaxException::class);
        Tokenizer::parse("UNB+UNOC:3+A+B'UNZ+0+1");
    }

    public function testEmptyInputThrows(): void
    {
        $this->expectException(SyntaxException::class);
        Tokenizer::parse("  \n");
    }
}

<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Tests;

use Duesentrieb26\PhpEdifact\Exception\ValidationException;
use Duesentrieb26\PhpEdifact\Problems;
use PHPUnit\Framework\TestCase;

final class ProblemsTest extends TestCase
{
    public function testNothingToReportDoesNotThrow(): void
    {
        $p = new Problems();
        self::assertSame('abc', $p->id('ref', ' abc ', 3));
        self::assertNull($p->id('ref', '  ', 3));
        self::assertNull($p->id('ref', null, 3));
        self::assertSame('äöü', $p->required('ref', 'äöü', 3));
        $p->throwIfAny();
    }

    /** Order numbers pasted from elsewhere carry the minus sign U+2212, which ISO-8859-1 lacks. */
    public function testTypographicMinusInAnIdentifierBecomesAHyphen(): void
    {
        $p = new Problems();
        self::assertSame('4500123-7', $p->id('order number', '4500123−7', 35));
        self::assertSame('1-2-3', $p->required('order number', '1−2−3', 35));
        $p->throwIfAny();
    }

    public function testIdentifiersMustBePrintableLatin1(): void
    {
        $p = new Problems();
        $p->id('order number', 'B–2026/Ł1', 35);     // would be rewritten to "B-2026/?1" on the wire
        $p->id('article number', "A\n1", 35);
        self::assertSame('GRÖ-12/ß', $p->id('article number', 'GRÖ-12/ß', 35));
        try {
            $p->throwIfAny();
            self::fail('expected ValidationException');
        } catch (ValidationException $e) {
            self::assertCount(2, $e->problems, $e->getMessage());
        }
    }

    public function testCollectsEverything(): void
    {
        $p = new Problems();
        $p->id('article number', 'abcd', 3);
        $p->required('order number', '', 35);
        $p->add('custom');
        try {
            $p->throwIfAny();
            self::fail('expected ValidationException');
        } catch (ValidationException $e) {
            self::assertCount(3, $e->problems);
            self::assertStringContainsString('article number', $e->problems[0]);
            self::assertStringContainsString('order number', $e->problems[1]);
            self::assertSame('custom', $e->problems[2]);
        }
    }
}

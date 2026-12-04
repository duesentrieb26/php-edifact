<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Tests\Profile\Itek;

use Duesentrieb26\PhpEdifact\Exception\EdifactException;
use Duesentrieb26\PhpEdifact\Exception\ValidationException;
use Duesentrieb26\PhpEdifact\Problems;
use Duesentrieb26\PhpEdifact\Profile\Itek\Num;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class NumTest extends TestCase
{
    public function testConvertsDecimalMarkOnly(): void
    {
        $p = new Problems();
        self::assertSame('12,50', Num::toEdi('price', '12.50', $p));
        self::assertSame('5', Num::toEdi('quantity', '5', $p));
        self::assertSame('-1,5', Num::toEdi('amount', '-1.5', $p));
        $p->throwIfAny();
        self::assertSame('12.50', Num::fromEdi('12,50'));
        self::assertSame('9.000', Num::fromEdi('9.000'));
    }

    #[TestWith(['12,50'])]
    #[TestWith(['1.234,56'])]
    #[TestWith(['1 000'])]
    #[TestWith([''])]
    #[TestWith(['abc'])]
    #[TestWith(["5\n"])]
    public function testRejectsWhatIsNotAPlainDecimal(string $value): void
    {
        $p = new Problems();
        self::assertSame('', Num::toEdi('price', $value, $p));
        try {
            $p->throwIfAny();
            self::fail('expected ValidationException');
        } catch (ValidationException $e) {
            self::assertStringContainsString('price', $e->problems[0]);
        }
    }

    #[TestWith(['1.234,56'])]
    #[TestWith(['abc'])]
    #[TestWith([''])]
    public function testReadingRejectsWhatIsNotANumber(string $raw): void
    {
        $this->expectException(EdifactException::class);
        Num::fromEdi($raw);
    }
}

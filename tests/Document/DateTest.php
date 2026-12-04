<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Tests\Document;

use Duesentrieb26\PhpEdifact\Document\Date;
use Duesentrieb26\PhpEdifact\Document\DatePrecision;
use PHPUnit\Framework\TestCase;

final class DateTest extends TestCase
{
    public function testDayDropsTheTime(): void
    {
        $date = Date::day(new \DateTimeImmutable('2026-11-25 13:45:10'));
        self::assertSame('2026-11-25 00:00:00', $date->value->format('Y-m-d H:i:s'));
        self::assertSame(DatePrecision::Day, $date->precision);
    }

    public function testMinuteDropsTheSeconds(): void
    {
        $date = Date::minute(new \DateTimeImmutable('2026-11-25 08:30:59'));
        self::assertSame('2026-11-25 08:30:00', $date->value->format('Y-m-d H:i:s'));
        self::assertSame(DatePrecision::Minute, $date->precision);
    }

    public function testWeekIsTheMondayOfThatIsoWeek(): void
    {
        $date = Date::week(2026, 48);
        self::assertSame('2026-11-23', $date->value->format('Y-m-d'));
        self::assertSame(DatePrecision::Week, $date->precision);
        self::assertEquals(Date::week(2026, 48), $date);
    }

    public function testYearIsTheFirstOfJanuary(): void
    {
        $date = Date::year(2024);
        self::assertSame('2024-01-01 00:00:00', $date->value->format('Y-m-d H:i:s'));
        self::assertSame(DatePrecision::Year, $date->precision);
    }
}

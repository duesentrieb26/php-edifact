<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Document;

/** A date as EDIFACT messages carry it: a day, a day with time, a calendar week (e.g. a delivery week) or a year. */
final readonly class Date
{
    private function __construct(public \DateTimeImmutable $value, public DatePrecision $precision)
    {
    }

    public static function day(\DateTimeImmutable $date): self
    {
        return new self($date->setTime(0, 0), DatePrecision::Day);
    }

    public static function minute(\DateTimeImmutable $date): self
    {
        return new self($date->setTime((int) $date->format('G'), (int) $date->format('i')), DatePrecision::Minute);
    }

    /** The value is the Monday of that ISO week. */
    public static function week(int $isoYear, int $isoWeek): self
    {
        return new self((new \DateTimeImmutable('midnight'))->setISODate($isoYear, $isoWeek), DatePrecision::Week);
    }

    /** The value is the first of January of that year (e.g. the year a product was built). */
    public static function year(int $year): self
    {
        return new self((new \DateTimeImmutable('midnight'))->setDate($year, 1, 1), DatePrecision::Year);
    }
}

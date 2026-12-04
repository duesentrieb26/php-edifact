<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Document;

/** One partial delivery of a confirmed line. */
final readonly class ScheduledDelivery
{
    public function __construct(public string $quantity, public string $unit, public DeliveryDate $date)
    {
    }
}

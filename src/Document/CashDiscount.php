<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Document;

final readonly class CashDiscount
{
    /**
     * @param ?Date   $until   last day the discount applies
     * @param string  $percent decimal string, e.g. '3.00'
     * @param ?string $days    number of days after the invoice date
     */
    public function __construct(public ?Date $until, public string $percent, public ?string $days = null)
    {
    }
}

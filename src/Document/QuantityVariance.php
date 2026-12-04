<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Document;

final readonly class QuantityVariance
{
    /**
     * @param string $quantity      difference between delivered and ordered quantity, decimal string
     * @param ?Date  $backorderDate when the rest follows; only with PartialBackorder
     */
    public function __construct(public string $quantity, public VarianceReason $reason, public ?Date $backorderDate = null)
    {
    }
}

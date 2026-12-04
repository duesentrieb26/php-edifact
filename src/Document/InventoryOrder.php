<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Document;

/** An open order of the wholesaler behind a quantity of the kind OpenOrders. */
final class InventoryOrder
{
    public function __construct(
        public string $number,
        public ?string $lineNumber = null,
        public ?Date $date = null,
    ) {
    }
}

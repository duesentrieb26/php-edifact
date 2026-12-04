<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Document;

/** Request to return goods (RETANN), sent by the wholesaler to the manufacturer. ITEK 4.2 only. */
final class ReturnRequest
{
    /**
     * @param ?Party                  $supplier      the manufacturer
     * @param ?Party                  $buyer         the wholesaler
     * @param ?Party                  $pickupAddress where the goods are, when not at the buyer's address:
     *                                               an id (a warehouse) or a full address (e.g. a building site)
     * @param list<ReturnRequestLine> $lines
     */
    public function __construct(
        public string $number,
        public Date $date,
        public ?Party $supplier = null,
        public ?Party $buyer = null,
        public ?Party $pickupAddress = null,
        public array $lines = [],
    ) {
    }
}

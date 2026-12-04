<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Document;

/** One thing the manufacturer wants done with a returned line. At most two of the three dates can be sent. */
final class ReturnAction
{
    /**
     * @param ?string $description up to 70 characters
     * @param ?Date   $returnFrom  start of the period in which the goods are to be sent back
     * @param ?Date   $returnUntil end of that period
     */
    public function __construct(
        public ReturnActionKind $kind,
        public ?string $description = null,
        public ?Date $pickupDate = null,
        public ?Date $returnFrom = null,
        public ?Date $returnUntil = null,
        public ?string $text = null,
    ) {
    }
}

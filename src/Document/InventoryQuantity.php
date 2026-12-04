<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Document;

/** One quantity of an inventory line. Which of the details it carries depends on its kind. */
final class InventoryQuantity
{
    /**
     * @param list<InventoryOrder>    $orders       OpenOrders only: up to 10
     * @param ?Date                   $periodFrom   GoodsReceived and Sold only: start of the reporting period;
     *                                              one of the two ends is needed
     * @param ?Date                   $periodTo     end of the reporting period
     * @param ?InventoryDirection     $direction    transfers only, mandatory; not derived from the kind
     * @param list<InventoryLocation> $locations    transfers only: 1 to 5
     * @param ?Date                   $movementDate transfers only, mandatory
     */
    public function __construct(
        public InventoryQuantityKind $kind,
        public string $quantity,
        public string $unit = 'PCE',
        public array $orders = [],
        public ?Date $periodFrom = null,
        public ?Date $periodTo = null,
        public ?InventoryDirection $direction = null,
        public array $locations = [],
        public ?Date $movementDate = null,
    ) {
    }
}

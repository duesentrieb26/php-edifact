<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Document;

/** Inventory report (INVRPT): stock and movements per article, wholesaler to manufacturer or back. ITEK 4.2 only. */
final class InventoryReport
{
    /**
     * @param list<string>        $buyerProcessNumbers order numbers the wholesaler reserves for orders the manufacturer
     *                                                 creates (RFF+ACE), up to 10
     * @param ?Party              $buyer               the wholesaler; mandatory, with its id
     * @param ?Party              $supplier            the manufacturer; mandatory, with its id
     * @param ?Party              $consignee           needs id, name and full address
     * @param list<InventoryLine> $lines
     */
    public function __construct(
        public string $number,
        public Date $date,
        public InventoryReportType $type = InventoryReportType::Report,
        public array $buyerProcessNumbers = [],
        public ?Party $buyer = null,
        public ?Party $supplier = null,
        public ?Party $consignee = null,
        public array $lines = [],
    ) {
    }
}

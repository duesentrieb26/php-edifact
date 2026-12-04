<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Document;

/** The values are the ITEK codes (BGM, DE 1001). */
enum InventoryReportType: string
{
    case Report = '35';
    case StockOnly = '33E';         // stock only, for articles outside the automatic replenishment
    case SupplierReport = '35E';    // from the manufacturer to the wholesaler
}

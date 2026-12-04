<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Document;

/** The values are the ITEK codes (QTY, DE 6063). */
enum InventoryQuantityKind: string
{
    case Backlog = '143';               // needs delivery at once
    case Stock = '145';                 // physical stock
    case Reserved = '216';
    case MonthlyDemand = '230';
    case ReturnToSupplier = '48I';
    case MinimumStock = '97';
    case MaximumStock = '98';
    case OpenOrders = '73';             // with the orders
    case GoodsReceived = '48';          // with the reporting period
    case Sold = '153';                  // with the reporting period
    case PlannedTransferOut = '47A';    // the four transfers: with direction, locations and movement date
    case PlannedTransferIn = '47Z';
    case TransferOut = '48A';
    case TransferIn = '48Z';
}

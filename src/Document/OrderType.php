<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Document;

/** Kind of purchase order. The values are the ITEK codes (BGM, DE 1001). */
enum OrderType: string
{
    case Stock = '120';
    case DropShipment = '126';
    case CustomerOrder = '220';
    case CallOff = '221';
    case PartialCallOff = '226';
    case Commission = '227';
    case Exhibition = '228';
    case SupplierInitiated = '22E';          // ITEK 4.2 only
    case OpenOrders = '248';
    case Collective = '447';
    case ExceptionStock = 'YA8';
    case ExceptionPickup = 'YAB';            // ITEK 4.2 only
    case ExceptionCommission = 'YK8';
    case ExceptionCollective = 'YS8';
    case QuickPick = 'YSR';                  // ITEK 4.2 only
    case SpecialDropShipment = 'YST';        // ITEK 4.2 only
}

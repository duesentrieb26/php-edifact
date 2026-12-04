<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Document;

/** What the adjustment of a paid document refers to. The values are the ITEK codes (RFF, DE 1153). */
enum AdjustmentReferenceType: string
{
    case Order = 'ON';
    case PriceList = 'PL';
    case OrderResponse = 'POR';
    case OrderChange = 'PP';
}

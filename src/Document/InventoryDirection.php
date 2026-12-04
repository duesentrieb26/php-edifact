<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Document;

/** The direction of a stock movement. The values are the ITEK codes (INV, DE 4501). */
enum InventoryDirection: string
{
    case Out = '1';
    case In = '2';
}

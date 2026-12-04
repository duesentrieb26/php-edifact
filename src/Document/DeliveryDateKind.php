<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Document;

/** The values are the ITEK codes (DE 2005). */
enum DeliveryDateKind: string
{
    case Requested = '2';
    case Fixed = '17';
    case Latest = '63';
    case Earliest = '64';
    case Despatch = '133';   // goods leave the supplier; used in confirmations, not in orders
}

<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Document;

/** What is to happen with the goods of a return. The values are the ITEK codes (CDI, DE 7007). */
enum ReturnActionKind: string
{
    case ReturnByWholesaler = '12E';        // the wholesaler may send the goods back
    case DisposeByWholesaler = '14E';       // the wholesaler may dispose of the goods
    case PickupBySupplier = '20I';          // the supplier collects the goods
    case FieldServiceContact = '21I';       // the supplier's field service gets in touch
}

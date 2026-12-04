<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Document;

/** Which date of the product a return line carries. The values are the ITEK codes (DTM, DE 2005). */
enum ProductDateKind: string
{
    case Expiry = '36';
    case CalibrationYear = '703';
    case ConstructionYear = '94';
}

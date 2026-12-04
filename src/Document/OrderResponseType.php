<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Document;

/** The values are the ITEK codes (BGM, DE 1001). */
enum OrderResponseType: string
{
    case Confirmation = '231';
    case ConfirmationOfSupplierOrder = '22E';   // confirms an order the supplier created itself
}

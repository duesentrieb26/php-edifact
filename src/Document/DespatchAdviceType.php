<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Document;

/** The values are the ITEK codes (BGM, DE 1001). */
enum DespatchAdviceType: string
{
    case DeliveryNote = '270';              // delivery note data only
    case DespatchAdvice = '351';            // despatch advice including delivery note data
    case AdviceForSupplierOrder = '22E';    // advice for an order the supplier created itself
}

<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Document;

/** The values are the ITEK codes (BGM, DE 1001). */
enum InvoiceType: string
{
    case Invoice = '380';
    case CreditNote = '381';
    case ServiceCreditNote = '31e';     // by agreement between the partners
    case ServiceInvoice = '32e';        // by agreement between the partners
    case Bonus = '33i';                 // ITEK 3.5 only
}

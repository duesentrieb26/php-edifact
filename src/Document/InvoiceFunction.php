<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Document;

/** The function of an Invoice and of a RemittanceAdvice. The values are the ITEK codes (BGM, DE 1225). */
enum InvoiceFunction: string
{
    case Original = '9';
    case Cancellation = '1';    // an invoice needs the number of the cancelled invoice
    case Copy = '31';
}

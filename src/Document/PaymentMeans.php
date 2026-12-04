<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Document;

/** The values are the ITEK codes (PAI, DE 4461). */
enum PaymentMeans: string
{
    case Cheque = '20';
    case BankDraft = '21';
    case DirectDebit = '31';
    case BankTransfer = '42';
    case BillOfExchange = '70';
}

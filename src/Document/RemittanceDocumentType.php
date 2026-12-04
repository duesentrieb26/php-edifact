<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Document;

/** What kind of document a remittance advice pays. The values are the ITEK codes (DOC, DE 1001). */
enum RemittanceDocumentType: string
{
    case Invoice = '380';
    case CreditNote = '381';
    case DebitNote = '383';
    case ProformaInvoice = '325';       // payment on account; central settlement only
    case ValueCreditNote = '83';        // credit for an unjustified debit note or deduction
    case ServiceCreditNote = '31e';
    case ServiceInvoice = '32e';
    case Bonus = '33i';
    case Returns = 'IQ1';
    case CancellationInvoice = 'IQ2';
    case InvoiceCorrection = 'IQ3';
    case FeeReductionNote = 'IQ4';
}

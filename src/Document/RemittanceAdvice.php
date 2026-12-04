<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Document;

/** Remittance advice (REMADV): which documents a payment settles. ITEK 4.2 only. */
final class RemittanceAdvice
{
    /**
     * @param ?string              $number      the guide does not require one
     * @param ?Date                $periodFrom  first day of the billing period; mandatory when writing
     * @param ?Date                $periodTo    last day of the billing period; mandatory when writing
     * @param ?BankAccount         $payerBank   the bank that pays (FII+PB)
     * @param ?BankAccount         $payeeBank   the bank that receives (FII+RB)
     * @param ?Party               $payee       of a party only id and contact are carried
     * @param ?Party               $buyer       central settlement only
     * @param ?Party               $supplier    central settlement only
     * @param ?string              $currency    mandatory when writing
     * @param ?string              $totalAmount mandatory when writing; the lib does not add up the lines
     * @param list<RemittanceLine> $lines       one per paid document
     */
    public function __construct(
        public ?string $number,
        public Date $date,
        public ?Date $periodFrom = null,
        public ?Date $periodTo = null,
        public InvoiceFunction $function = InvoiceFunction::Original,
        public ?BankAccount $payerBank = null,
        public ?BankAccount $payeeBank = null,
        public ?PaymentMeans $paymentMeans = null,
        public ?Party $payee = null,
        public ?Party $payer = null,
        public ?Party $buyer = null,
        public ?Party $supplier = null,
        public ?string $currency = null,
        public ?string $totalAmount = null,
        public array $lines = [],
    ) {
    }
}

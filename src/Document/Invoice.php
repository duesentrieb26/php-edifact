<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Document;

/**
 * An invoice or credit note (INVOIC), independent of the profile it is sent in.
 *
 * Amounts are not calculated: the ERP supplies line amounts, totals and taxes as it printed them.
 */
final class Invoice
{
    /**
     * @param ?Date                 $deliveryDate               actual delivery (service) date
     * @param ?Date                 $messageDate                ITEK 4.2 only
     * @param ?string               $text                       invoice text
     * @param ?string               $legalText                  standard text required by law
     * @param ?string               $feeReductionNote           reference to agreed reductions of the charge (Entgeltminderungen)
     * @param ?string               $taxExemptionNote           note on invoices without VAT
     * @param ?string               $referencedInvoiceNumber    the invoice a cancellation refers to
     * @param ?string               $supplierRegistrationNumber e.g. the WEEE registration number
     * @param ?Party                $centralPayer               central settlement agent (Zentralregulierer)
     * @param ?Party                $invoicee                   who receives the invoice
     * @param ?Party                $despatchFrom               where the goods were shipped from
     * @param ?Date                 $valueDate                  new date the payment terms start from
     * @param list<CashDiscount>    $cashDiscounts
     * @param ?string               $netDays                    days until the net amount is due
     * @param list<InvoiceLine>     $lines
     * @param ?string               $lineTotal                  sum of the line amounts
     * @param ?string               $goodsValue                 value of the goods
     * @param ?string               $taxableAmount              amount subject to VAT
     * @param ?string               $payableAmount              invoice amount
     * @param list<TaxLine>         $taxes
     * @param list<AllowanceCharge> $charges                    freight, packaging, ... on the whole invoice; give the code (e.g. DL)
     * @param ?string               $taxAmount                  VAT of the whole invoice, all rates together; ITEK 4.2 only
     * @param ?string               $cashDiscountableAmount     amount the cash discount is taken from; ITEK 4.2 only
     */
    public function __construct(
        public string $number,
        public Date $date,
        public InvoiceType $type = InvoiceType::Invoice,
        public InvoiceFunction $function = InvoiceFunction::Original,
        public ?Date $deliveryDate = null,
        public ?Date $messageDate = null,
        public ?string $text = null,
        public ?string $legalText = null,
        public ?string $feeReductionNote = null,
        public ?string $taxExemptionNote = null,
        public ?string $referencedInvoiceNumber = null,
        public ?Date $referencedInvoiceDate = null,
        public ?Party $supplier = null,
        public ?string $supplierRegistrationNumber = null,
        public ?Party $buyer = null,
        public ?Party $centralPayer = null,
        public ?Party $shipTo = null,
        public ?Party $invoicee = null,
        public ?Party $despatchFrom = null,
        public ?string $currency = null,
        public ?Date $valueDate = null,
        public array $cashDiscounts = [],
        public ?string $netDays = null,
        public ?Date $netDueDate = null,
        public array $lines = [],
        public ?string $lineTotal = null,
        public ?string $goodsValue = null,
        public ?string $taxableAmount = null,
        public ?string $payableAmount = null,
        public array $taxes = [],
        public array $charges = [],
        public ?string $taxAmount = null,
        public ?string $cashDiscountableAmount = null,
    ) {
    }
}

<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Document;

/** One paid document of a remittance advice. At least one of the four amounts is needed. */
final class RemittanceLine
{
    /**
     * @param string       $number                    the supplier's number, passed on unchanged
     * @param ?string      $invoiceAmount             MOA+77
     * @param ?string      $cashDiscount              MOA+52
     * @param ?string      $commission                MOA+265, central settlement only
     * @param ?string      $remittedAmount            MOA+143
     * @param list<string> $buyerIds                  additional ids of the buyer for this document, up to 5
     * @param ?string      $adjustmentReason          AJT code of the guide: 1, 16, 16E, 17, 19, 20, 3, 32, 4, 5, 57, 9, ZZZ;
     *                                                the other adjustment fields need it
     * @param ?string      $adjustedAmount            MOA+5
     * @param ?string      $adjustmentReferenceNumber what the adjustment refers to, e.g. an order
     * @param list<string> $adjustmentTexts           up to 10, each 5 x 70 characters
     */
    public function __construct(
        public RemittanceDocumentType $type,
        public string $number,
        public ?Date $date = null,
        public ?string $invoiceAmount = null,
        public ?string $cashDiscount = null,
        public ?string $commission = null,
        public ?string $remittedAmount = null,
        public array $buyerIds = [],
        public ?string $adjustmentReason = null,
        public ?string $adjustedAmount = null,
        public AdjustmentReferenceType $adjustmentReferenceType = AdjustmentReferenceType::Order,
        public ?string $adjustmentReferenceNumber = null,
        public array $adjustmentTexts = [],
    ) {
    }
}

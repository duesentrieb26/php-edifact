<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Document;

final class InvoiceLine
{
    /**
     * @param string                $quantity         invoiced quantity, decimal string
     * @param bool                  $notBonusEligible the line does not count towards the bonus
     * @param ?string               $gtin             GTIN/EAN of the article, in addition to the article number
     * @param ?string               $specification    article text; mandatory in ITEK 4.2
     * @param list<string>          $texts            additional text lines, up to 40 characters each
     * @param ?Date                 $deliveryDate     actual delivery date; the invoice's is used when unset
     * @param ?string               $note             invoice text for this line
     * @param bool                  $noCashDiscount   ITEK 4.2 only
     * @param ?string               $lineAmount       line total including allowances and charges; mandatory in ITEK 4.2
     * @param list<Price>           $prices           at most two (net and gross)
     * @param ?string               $taxRate          ITEK 4.2 only
     * @param ?string               $taxAmount        ITEK 4.2 only
     * @param list<AllowanceCharge> $allowances
     * @param ?string               $netMultiplier    net multiplier with all allowances and charges included
     * @param ?string               $discountAmount   money value of the multiplier (gross minus net)
     */
    public function __construct(
        public string $number,
        public string $quantity,
        public string $unit = 'PCE',
        public ?string $articleNumber = null,
        public ArticleNumberType $articleNumberType = ArticleNumberType::Manufacturer,
        public bool $notBonusEligible = false,
        public ?string $gtin = null,
        public ?string $specification = null,
        public array $texts = [],
        public ?Date $deliveryDate = null,
        public ?string $note = null,
        public bool $noCashDiscount = false,
        public ?string $lineAmount = null,
        public array $prices = [],
        public ?string $orderNumber = null,
        public ?string $orderLineNumber = null,
        public ?Date $orderDate = null,
        public ?string $deliveryNoteNumber = null,
        public ?string $deliveryNoteLineNumber = null,
        public ?Date $deliveryNoteDate = null,
        public ?string $taxRate = null,
        public string $taxCategory = 'S',
        public ?string $taxAmount = null,
        public array $allowances = [],
        public ?string $netMultiplier = null,
        public ?string $discountAmount = null,
    ) {
    }
}

<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Document;

final class DespatchLine
{
    /**
     * @param string            $quantity               delivered quantity, decimal string
     * @param list<string>      $batchNumbers
     * @param list<string>      $serialNumbers
     * @param ?string           $specification          describes the article when there is no article number
     * @param list<string>      $texts                  additional text lines, up to 40 characters each
     * @param ?string           $orderNumber            the buyer's order number
     * @param ?string           $orderLineNumber        the line in the buyer's order
     * @param ?Date             $orderDate              ITEK 4.2 only
     * @param ?Date             $deliveryNoteDate       ITEK 4.2 only
     * @param ?Date             $deliveryDate           ITEK 3.5 only
     * @param ?QuantityVariance $variance               over- or partial delivery
     */
    public function __construct(
        public string $number,
        public string $quantity,
        public string $unit = 'PCE',
        public ?string $articleNumber = null,
        public ArticleNumberType $articleNumberType = ArticleNumberType::Manufacturer,
        public array $batchNumbers = [],
        public array $serialNumbers = [],
        public ?string $specification = null,
        public array $texts = [],
        public ?string $orderNumber = null,
        public ?string $orderLineNumber = null,
        public ?Date $orderDate = null,
        public ?string $deliveryNoteNumber = null,
        public ?string $deliveryNoteLineNumber = null,
        public ?Date $deliveryNoteDate = null,
        public ?Date $deliveryDate = null,
        public ?QuantityVariance $variance = null,
    ) {
    }
}

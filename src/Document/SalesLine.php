<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Document;

/** One article (or article set, or product group) of a sales location. */
final class SalesLine
{
    /**
     * @param ?string           $articleNumber      mandatory when writing
     * @param ArticleNumberType $articleNumberType  Manufacturer, Gtin, Buyer or ProductGroup
     * @param ?string           $buyerArticleNumber the wholesaler's article number
     * @param list<string>      $batchNumbers
     * @param list<string>      $serialNumbers
     * @param ?string           $revenue            decimal string
     * @param ?string           $salesVolume        decimal string
     * @param list<Sale>        $sales              up to 999
     */
    public function __construct(
        public string $number,
        public ?string $articleNumber = null,
        public ArticleNumberType $articleNumberType = ArticleNumberType::Manufacturer,
        public ?string $buyerArticleNumber = null,
        public ?string $gtin = null,
        public array $batchNumbers = [],
        public array $serialNumbers = [],
        public ?string $productGroup = null,
        public ?string $revenue = null,
        public ?string $salesVolume = null,
        public array $sales = [],
    ) {
    }
}

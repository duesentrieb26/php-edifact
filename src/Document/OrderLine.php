<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Document;

final class OrderLine
{
    /**
     * @param string                $quantity              decimal string, e.g. '5' or '2.5'
     * @param string                $unit                  unit code, e.g. 'PCE', 'MTR'
     * @param ?string               $variantArticleNumber  generated number of a variant article
     * @param ?string               $specification         describes the article when there is no article number
     * @param list<string>          $texts                 additional text lines, up to 40 characters each
     * @param ?string               $generatedText         generated text of a variant article
     * @param array<string, string> $features              feature id => value, for variant articles
     * @param list<DeliveryDate>    $deliveryDates
     * @param ?string               $supplierLineNumber    the supplier's line number in a call-off order
     * @param ?string               $callOffOrderNumber    ITEK 3.5 only
     * @param ?string               $quoteNumber           ITEK 4.2 only
     * @param ?string               $supplierProcessNumber ITEK 4.2 only
     * @param ?string               $supplierProcessLine   ITEK 4.2 only, line within $supplierProcessNumber
     * @param list<AllowanceCharge> $allowances
     */
    public function __construct(
        public string $number,
        public string $quantity,
        public string $unit = 'PCE',
        public ?string $articleNumber = null,
        public ArticleNumberType $articleNumberType = ArticleNumberType::Manufacturer,
        public ?string $variantArticleNumber = null,
        public ?string $specification = null,
        public array $texts = [],
        public ?string $generatedText = null,
        public array $features = [],
        public array $deliveryDates = [],
        public ?Price $price = null,
        public ?string $supplierLineNumber = null,
        public ?string $callOffOrderNumber = null,
        public ?string $quoteNumber = null,
        public ?string $supplierProcessNumber = null,
        public ?string $supplierProcessLine = null,
        public array $allowances = [],
    ) {
    }
}

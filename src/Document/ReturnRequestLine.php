<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Document;

final class ReturnRequestLine
{
    /**
     * @param string                            $quantity           quantity to be returned, decimal string
     * @param list<string>                      $batchNumbers
     * @param list<string>                      $serialNumbers
     * @param list<array{0: string, 1: string}> $serialNumberRanges first and last serial number of a sequence
     * @param ?string                           $specification      describes the article, up to 2 x 40 characters
     * @param ?Date                             $productDate        a day or a year; needs $productDateKind
     * @param ?string                           $reason             why the goods come back, as a code of the guide: 12I quality
     *                                                              complaint, 13I transport damage, 14I wrong quantity, 15I delivered
     *                                                              too late, 17I ordered by mistake, 23I recall, 27I no longer needed,
     *                                                              31I wrong place, 41I wrong article, 61I sample, 62I loan device,
     *                                                              63I VMI return or no longer usable. A string, not an enum, because
     *                                                              the guide's list contradicts itself.
     * @param ?string                           $reasonText         up to 70 characters
     */
    public function __construct(
        public string $number,
        public string $quantity,
        public string $unit = 'PCE',
        public ?string $articleNumber = null,
        public ArticleNumberType $articleNumberType = ArticleNumberType::Manufacturer,
        public array $batchNumbers = [],
        public array $serialNumbers = [],
        public array $serialNumberRanges = [],
        public ?string $specification = null,
        public ?Date $productDate = null,
        public ?ProductDateKind $productDateKind = null,
        public ?string $text = null,
        public ?string $reason = null,
        public ?string $reasonText = null,
        public ?string $deliveryNoteNumber = null,
        public ?string $deliveryNoteLineNumber = null,
        public ?Date $deliveryNoteDate = null,
        public ?string $invoiceNumber = null,
        public ?string $invoiceLineNumber = null,
        public ?Date $invoiceDate = null,
    ) {
    }
}

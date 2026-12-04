<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Document;

/** One article of an inventory report with its quantities. */
final class InventoryLine
{
    /**
     * @param ?string                 $articleNumber       mandatory when writing
     * @param ?string                 $buyerArticleNumber  the wholesaler's article number; the three below need it
     * @param ?string                 $storageLocation     the wholesaler's warehouse, by agreement
     * @param ?string                 $storageBin          the wholesaler's bin, by agreement
     * @param ?string                 $referenceNumber     a project or an order; comes with $referenceLineNumber, or not at all
     * @param list<InventoryQuantity> $quantities
     */
    public function __construct(
        public string $number,
        public InventoryArticleKind $articleKind,
        public ?string $articleNumber = null,
        public ArticleNumberType $articleNumberType = ArticleNumberType::Manufacturer,
        public ?string $buyerArticleNumber = null,
        public ?string $storageLocation = null,
        public ?string $storageBin = null,
        public ?string $gtin = null,
        public InventoryReferenceType $referenceType = InventoryReferenceType::Order,
        public ?string $referenceNumber = null,
        public ?string $referenceLineNumber = null,
        public array $quantities = [],
    ) {
    }
}

<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Document;

/** A warehouse a transfer comes from or goes to. Id and name are both needed. */
final class InventoryLocation
{
    /**
     * @param ?string $id   up to 25 characters
     * @param ?string $name text, cut to 70 characters
     */
    public function __construct(
        public ?string $id = null,
        public ?string $name = null,
        public PartyIdType $idType = PartyIdType::Gln,
    ) {
    }
}

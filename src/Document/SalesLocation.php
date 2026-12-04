<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Document;

/** A place the wholesaler sold at, with what was sold there. The id is mandatory when writing. */
final class SalesLocation
{
    /**
     * @param ?string         $id    up to 35 characters
     * @param ?string         $name  text, cut to 256 characters
     * @param list<SalesLine> $lines
     */
    public function __construct(
        public ?string $id = null,
        public ?string $name = null,
        public PartyIdType $idType = PartyIdType::Gln,
        public array $lines = [],
    ) {
    }
}

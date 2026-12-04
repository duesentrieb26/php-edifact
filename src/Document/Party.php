<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Document;

/** A trading partner or address. Either an id, or name and address, or both. */
final class Party
{
    /**
     * @param list<string> $names        up to three name lines
     * @param ?string      $additionalId the sender's own number at this partner; carried by DESADV and, for the carrier, by RETINS
     * @param ?string      $vatId        VAT identification number; carried by INVOIC only
     * @param ?string      $taxNumber    tax number (Steuernummer); carried by INVOIC only
     */
    public function __construct(
        public ?string $id = null,
        public PartyIdType $idType = PartyIdType::Gln,
        public array $names = [],
        public ?string $street = null,
        public ?string $city = null,
        public ?string $postcode = null,
        public ?string $country = null,
        public ?Contact $contact = null,
        public ?string $additionalId = null,
        public ?string $vatId = null,
        public ?string $taxNumber = null,
    ) {
    }
}

<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Document;

/**
 * One level of the packaging hierarchy of a despatch advice: a pallet, a carton, or simply "the shipment".
 *
 * A level can hold lines, further packages, or both. Without any packaging information it is just a
 * container for lines.
 */
final class Package
{
    /**
     * @param ?string            $quantity     number of packages on this level
     * @param ?string            $type         packaging code from the guide, e.g. PN pallet, CT carton
     * @param bool               $returnable   empty packaging that has to be returned
     * @param list<Measurement>  $measurements at most five
     * @param ?string            $identifier   SSCC (NVE) or the supplier's package number
     * @param list<DespatchLine> $lines
     * @param list<Package>      $packages     packages inside this one
     */
    public function __construct(
        public ?string $quantity = null,
        public ?string $type = null,
        public bool $returnable = false,
        public array $measurements = [],
        public ?string $identifier = null,
        public PackageIdType $identifierType = PackageIdType::Sscc,
        public array $lines = [],
        public array $packages = [],
    ) {
    }
}

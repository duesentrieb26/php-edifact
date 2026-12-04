<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Document;

/** How a package is identified. The values are the ITEK codes (GIN, DE 7405). */
enum PackageIdType: string
{
    case Sscc = 'BJ';       // serial shipping container code (NVE) as on the barcode label
    case Supplier = 'ML';   // the supplier's own package number

    /** The marking code (PCI, DE 4233) that goes with this kind of identifier. */
    public function marking(): string
    {
        return $this === self::Sscc ? '33E' : '12';
    }
}

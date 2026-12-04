<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Document;

/**
 * An allowance (default) or charge, as a percentage, a money value, or both. Decimal strings, e.g. '10.00'.
 *
 * $code is the special-service code (DE 7161); leave it null for a plain rate or money value.
 */
final class AllowanceCharge
{
    public function __construct(
        public bool $isCharge = false,
        public ?string $percent = null,
        public ?string $amount = null,
        public ?string $code = null,
        public ?string $description = null,
    ) {
    }
}

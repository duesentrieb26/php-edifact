<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Document;

/** VAT for one rate in the invoice summary. */
final readonly class TaxLine
{
    /**
     * @param string  $rate          percentage, e.g. '19.00'
     * @param ?string $amount        tax amount
     * @param ?string $taxableAmount amount the rate applies to; ITEK 4.2 only
     * @param string  $category      S standard, E exempt, B reverse charge; ITEK 4.2 only
     */
    public function __construct(
        public string $rate,
        public ?string $amount = null,
        public ?string $taxableAmount = null,
        public string $category = 'S',
    ) {
    }
}

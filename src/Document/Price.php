<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Document;

final class Price
{
    /**
     * @param string  $amount decimal string, e.g. '12.50'
     * @param string  $basis  number of units the price applies to, e.g. '1' or '100'
     * @param ?string $unit   unit code of the price; null means the unit of the line
     */
    public function __construct(
        public string $amount,
        public PriceType $type = PriceType::Gross,
        public string $basis = '1',
        public ?string $unit = null,
    ) {
    }
}

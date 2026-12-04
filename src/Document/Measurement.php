<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Document;

/** A measure of a package, e.g. gross weight: new Measurement('BW', '12.5', 'KGM'). */
final readonly class Measurement
{
    /**
     * @param string $dimension code from the guide: BW weight, HT height, LN length, WD width, ABJ volume, ...
     * @param string $value     decimal string
     * @param string $unit      unit code, e.g. KGM, CMT, MTQ
     */
    public function __construct(public string $dimension, public string $value, public string $unit)
    {
    }
}

<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Document;

/** The values are the ITEK codes (DE 5125). */
enum PriceType: string
{
    case Gross = 'GRP';
    case Net = 'NTP';
}

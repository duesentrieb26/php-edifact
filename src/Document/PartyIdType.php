<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Document;

/** Who issued a party id. The values are the ITEK codes (DE 3055). */
enum PartyIdType: string
{
    case Gln = '9';
    case Bilateral = 'ZZZ';
}

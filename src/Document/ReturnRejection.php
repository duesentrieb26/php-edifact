<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Document;

/** Why the manufacturer refuses a return. The values are the ITEK codes (CDI, DE 7007). */
enum ReturnRejection: string
{
    case Rejected = '17E';
    case Excluded = '22I';      // the goods are excluded from returns
}

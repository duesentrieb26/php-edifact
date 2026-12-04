<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Document;

/** Why the delivered quantity differs from the ordered one. The values are the ITEK codes (QVR, DE 4221). */
enum VarianceReason: string
{
    case OverDelivery = 'AC';
    case PartialBackorder = 'BP';    // partial delivery, the rest follows
    case PartialComplete = 'CP';     // partial delivery regarded as complete, nothing follows
}

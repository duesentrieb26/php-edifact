<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Document;

/** The values are the ITEK codes (header IMD, DE 7009). */
enum DeliveryMode: string
{
    case Express = 'EL';
    case Complete = 'VL';
    case ExpressComplete = 'EV';
}

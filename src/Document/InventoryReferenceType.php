<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Document;

/** What an inventory line refers to. The values are the ITEK codes (RFF, DE 1153). */
enum InventoryReferenceType: string
{
    case Project = 'CO';
    case Order = 'VN';
}

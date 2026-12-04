<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Document;

/** How the wholesaler keeps an article. The values are the ITEK codes (LIN, DE 1229). */
enum InventoryArticleKind: string
{
    case Project = 'A';         // Objektartikel
    case Commission = 'K';      // Kommissionsartikel
    case Stock = 'L';           // Lagerartikel
}

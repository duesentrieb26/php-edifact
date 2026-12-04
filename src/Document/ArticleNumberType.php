<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Document;

/** The values are the ITEK codes (LIN, DE 7143). */
enum ArticleNumberType: string
{
    case Manufacturer = 'MF';
    case Gtin = 'EN';
    case Base = 'BA';                        // ORDERS of ITEK 4.2 only
    case Buyer = 'BP';                       // the wholesaler's article number; SLSRPT only
    case ProductGroup = 'SG';                // SLSRPT only
}

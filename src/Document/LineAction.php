<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Document;

/** What the supplier did with an ordered line. The values are the ITEK codes (LIN, DE 1229). */
enum LineAction: string
{
    case ArticleNumberChanged = '3';
    case QuantityChanged = '6';
    case WrongArticleNumber = '7';              // not processed by the supplier
    case NotAvailable = '10';
    case PartialDelivery = '23';                // the partial deliveries are in the line's schedule
    case DeliveryDateUnconfirmed = 'ZZZ';
}

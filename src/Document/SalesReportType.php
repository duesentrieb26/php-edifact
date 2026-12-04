<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Document;

/** Kind of sales report. The values are the ITEK codes (BGM, DE 1001). */
enum SalesReportType: string
{
    case Report = '73E';
    case ArticleSets = '73A';
}

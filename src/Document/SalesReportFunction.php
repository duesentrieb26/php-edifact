<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Document;

/** Function of a sales report. The values are the ITEK codes (BGM, DE 1225). */
enum SalesReportFunction: string
{
    case Original = '9';
    case Addition = '2';
    case Replacement = '5';
}

<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Document;

enum DatePrecision
{
    case Day;
    case Minute;
    case Week;
    case Year;
}

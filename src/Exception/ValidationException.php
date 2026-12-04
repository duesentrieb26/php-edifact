<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Exception;

final class ValidationException extends EdifactException
{
    /** @param list<string> $problems */
    public function __construct(public readonly array $problems)
    {
        parent::__construct(implode('; ', $problems));
    }
}

<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Document;

final readonly class DeliveryDate
{
    public function __construct(public Date $date, public DeliveryDateKind $kind = DeliveryDateKind::Requested)
    {
    }
}

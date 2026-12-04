<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Document;

final class Contact
{
    public function __construct(
        public ?string $name = null,
        public ?string $email = null,
        public ?string $phone = null,
        public ?string $fax = null,
        public ?string $web = null,
    ) {
    }
}

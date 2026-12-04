<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact;

use Duesentrieb26\PhpEdifact\Syntax\Segment;

/** One message of a read interchange: either a document or the reason it could not be read. */
final readonly class Message
{
    /**
     * @param string        $profile  application code from UNH, '' when absent
     * @param list<Segment> $segments the raw body without UNH/UNT, always present
     */
    public function __construct(
        public string $type,
        public string $profile,
        public string $reference,
        public ?object $document,
        public ?\Throwable $error,
        public array $segments,
    ) {
    }
}

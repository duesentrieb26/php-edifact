<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact;

/** The interchange header (UNB). */
final readonly class Envelope
{
    /**
     * @param ?\DateTimeImmutable $createdAt null means "now" when writing
     * @param string              $charset   'ISO-8859-1' or 'UTF-8'; UNB always declares UNOC
     */
    public function __construct(
        public string $sender,
        public string $recipient,
        public string $reference,
        public ?string $senderQualifier = null,
        public ?string $recipientQualifier = null,
        public ?\DateTimeImmutable $createdAt = null,
        public bool $test = false,
        public string $charset = 'ISO-8859-1',
    ) {
    }
}

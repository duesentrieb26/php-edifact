<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact;

final readonly class Interchange
{
    /**
     * @param list<Message> $messages
     * @param list<string>  $warnings what is wrong with the envelope although the messages could be read
     */
    public function __construct(public Envelope $envelope, public array $messages, public array $warnings = [])
    {
    }
}

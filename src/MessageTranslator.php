<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact;

use Duesentrieb26\PhpEdifact\Exception\ValidationException;
use Duesentrieb26\PhpEdifact\Syntax\Segment;

/** Translates one message type of one profile between a document object and its segments, both ways. */
interface MessageTranslator
{
    /** UNH message type, e.g. 'ORDERS'. */
    public function messageType(): string;

    /** Version, release and agency as written to UNH, e.g. 'D:96B:UN'. */
    public function version(): string;

    /** @return class-string the document class this translator reads and writes */
    public function documentClass(): string;

    /**
     * @return list<Segment> the message body without UNH/UNT
     *
     * @throws ValidationException listing everything the profile does not accept
     */
    public function toSegments(object $document): array;

    /** @param list<Segment> $segments the message body without UNH/UNT */
    public function fromSegments(array $segments): object;
}

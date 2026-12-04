<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Tests\Support;

use Duesentrieb26\PhpEdifact\MessageTranslator;
use Duesentrieb26\PhpEdifact\Syntax\Segment;

/** Minimal translator for a made-up message type, to test the core without ITEK knowledge. */
final class NoteTranslator implements MessageTranslator
{
    public function messageType(): string
    {
        return 'TESTMS';
    }

    public function version(): string
    {
        return 'D:96B:UN';
    }

    public function documentClass(): string
    {
        return Note::class;
    }

    public function toSegments(object $document): array
    {
        \assert($document instanceof Note);

        return [Segment::of('FTX', 'ZZZ', '', '', $document->text)];
    }

    public function fromSegments(array $segments): object
    {
        $text = $segments[0]->get(3);
        if ($text === 'boom') {
            throw new \RuntimeException('boom');
        }

        return new Note($text);
    }
}

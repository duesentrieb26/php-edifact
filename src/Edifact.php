<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact;

use Duesentrieb26\PhpEdifact\Exception\SyntaxException;
use Duesentrieb26\PhpEdifact\Exception\UnsupportedMessageException;
use Duesentrieb26\PhpEdifact\Exception\ValidationException;
use Duesentrieb26\PhpEdifact\Syntax\Charset;
use Duesentrieb26\PhpEdifact\Syntax\Delimiters;
use Duesentrieb26\PhpEdifact\Syntax\Segment;
use Duesentrieb26\PhpEdifact\Syntax\Tokenizer;

/** Entry point: writes documents as an EDIFACT interchange and reads one back into documents. */
final class Edifact
{
    /** @var list<Profile> */
    private array $profiles;

    /** @param list<Profile>|null $profiles profiles recognised when reading; null means ITEK 3.5 and ITEK 4.2 */
    public function __construct(?array $profiles = null)
    {
        $this->profiles = $profiles ?? [Profile::itek35(), Profile::itek42()];
    }

    /**
     * @param list<object> $documents
     *
     * @return string bytes in the envelope's charset
     *
     * @throws ValidationException         when a document does not satisfy the profile
     * @throws UnsupportedMessageException when the profile has no translator for a document
     */
    public function write(array $documents, Profile $profile, Envelope $envelope): string
    {
        $problems = new Problems();
        $createdAt = $envelope->createdAt ?? new \DateTimeImmutable();
        $unb = [
            ['UNOC', '3'],
            [
                $problems->required('interchange sender', $envelope->sender, 35),
                $problems->id('interchange sender qualifier', $envelope->senderQualifier, 4) ?? '',
            ],
            [
                $problems->required('interchange recipient', $envelope->recipient, 35),
                $problems->id('interchange recipient qualifier', $envelope->recipientQualifier, 4) ?? '',
            ],
            [$createdAt->format('ymd'), $createdAt->format('Hi')],
            $problems->required('interchange reference', $envelope->reference, 14),
        ];
        if (!in_array($envelope->charset, ['ISO-8859-1', 'UTF-8'], true)) {
            $problems->add(sprintf('charset "%s" is not supported; use ISO-8859-1 or UTF-8', $envelope->charset));
        }
        if ($documents === []) {
            $problems->add('an interchange needs at least one document');
        }
        $problems->throwIfAny();
        if ($envelope->test) {
            array_push($unb, '', '', '', '', '', '1'); // test indicator is the 11th element
        }
        $segments = [Segment::of('UNB', ...$unb)];

        foreach (array_values($documents) as $index => $document) {
            $translator = $profile->translatorFor($document) ?? throw new UnsupportedMessageException(
                sprintf('Profile %s cannot write %s', $profile->code, $document::class),
            );
            $body = $translator->toSegments($document);
            $reference = (string) ($index + 1);
            $segments[] = Segment::of(
                'UNH',
                $reference,
                [$translator->messageType(), ...explode(':', $translator->version()), $profile->code],
            );
            array_push($segments, ...$body);
            $segments[] = Segment::of('UNT', (string) (count($body) + 2), $reference);
        }
        $segments[] = Segment::of('UNZ', (string) count($documents), $envelope->reference);

        // Transcode the values first and escape afterwards: the replacements for characters the charset
        // cannot hold include "'" and "?", which are delimiters and must not reach the output unescaped.
        $segments = array_map(
            static fn (Segment $segment): Segment => new Segment($segment->tag, array_map(
                static fn (array $components): array => array_map(
                    static fn (string $value): string => Charset::fromUtf8($value, $envelope->charset),
                    $components,
                ),
                $segment->elements,
            )),
            $segments,
        );
        $delimiters = new Delimiters();

        return $delimiters->una() . Tokenizer::format($segments, $delimiters);
    }

    /**
     * A message that cannot be read does not stop the others: it comes back with `document` null and `error` set.
     * A wrong count or reference in UNT or UNZ does not stop the reading either: it is reported in
     * `Interchange::$warnings`.
     *
     * @param ?Profile $fallback used when UNH carries no application code or one no profile accepts
     *
     * @throws SyntaxException when the interchange as a whole is broken
     */
    public function read(string $bytes, ?Profile $fallback = null): Interchange
    {
        [, $segments] = Tokenizer::parse(Charset::toUtf8($bytes));

        $unb = array_shift($segments);
        if ($unb->tag !== 'UNB') {
            throw new SyntaxException('Interchange does not start with UNB');
        }
        $createdAt = \DateTimeImmutable::createFromFormat('!ymdHi', $unb->get(3) . $unb->get(3, 1));
        $envelope = new Envelope(
            sender: $unb->get(1),
            recipient: $unb->get(2),
            reference: $unb->get(4),
            senderQualifier: $unb->get(1, 1) ?: null,
            recipientQualifier: $unb->get(2, 1) ?: null,
            createdAt: $createdAt ?: null,
            test: $unb->get(10) === '1',
            charset: Charset::detect($bytes),
        );

        // Wrong control counts are not fatal: UNH and UNT delimit the messages, and partners have sent
        // real orders with UNT+0 and UNZ+0.
        $warnings = [];
        $messages = [];
        $unh = null;
        $body = [];
        $unz = null;
        foreach ($segments as $segment) {
            if ($unz !== null) {
                throw new SyntaxException(sprintf('Unexpected %s after UNZ; one interchange per call', $segment->tag));
            }
            if ($unh === null) {
                match ($segment->tag) {
                    'UNH' => $unh = $segment,
                    'UNZ' => $unz = $segment,
                    default => throw new SyntaxException(sprintf('Unexpected %s outside a message', $segment->tag)),
                };
            } elseif ($segment->tag === 'UNT') {
                if ((int) $segment->get(0) !== count($body) + 2) {
                    $warnings[] = sprintf('Message %s: UNT announces %s segments, found %d', $unh->get(0), $segment->get(0), count($body) + 2);
                }
                if ($segment->get(1) !== $unh->get(0)) {
                    $warnings[] = sprintf('Message %s: UNT repeats the reference as "%s"', $unh->get(0), $segment->get(1));
                }
                $messages[] = $this->readMessage($unh, $body, $fallback);
                $unh = null;
                $body = [];
            } elseif (in_array($segment->tag, ['UNH', 'UNZ', 'UNB'], true)) {
                throw new SyntaxException(sprintf('Message %s has no UNT', $unh->get(0)));
            } else {
                $body[] = $segment;
            }
        }
        if ($unz === null) {
            throw new SyntaxException('Interchange has no UNZ');
        }
        if ((int) $unz->get(0) !== count($messages)) {
            $warnings[] = sprintf('UNZ announces %s messages, found %d', $unz->get(0), count($messages));
        }

        if ($unz->get(1) !== $unb->get(4)) {
            $warnings[] = sprintf('UNZ repeats the interchange reference "%s" as "%s"', $unb->get(4), $unz->get(1));
        }

        return new Interchange($envelope, $messages, $warnings);
    }

    /** @param list<Segment> $body */
    private function readMessage(Segment $unh, array $body, ?Profile $fallback): Message
    {
        $type = $unh->get(1);
        $code = $unh->get(1, 4);
        $document = null;
        $error = null;
        try {
            $profile = $fallback;
            foreach ($this->profiles as $candidate) {
                if ($candidate->accepts($code)) {
                    $profile = $candidate;
                    break;
                }
            }
            if ($profile === null) {
                throw new UnsupportedMessageException(sprintf("No profile for application code '%s'", $code));
            }
            $translator = $profile->translator($type) ?? throw new UnsupportedMessageException(
                sprintf('Profile %s cannot read %s', $profile->code, $type),
            );
            $document = $translator->fromSegments($body);
        } catch (\Throwable $e) {
            $error = $e;
        }

        return new Message($type, $code, $unh->get(0), $document, $error, $body);
    }
}

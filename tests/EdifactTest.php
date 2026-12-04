<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Tests;

use Duesentrieb26\PhpEdifact\Edifact;
use Duesentrieb26\PhpEdifact\Envelope;
use Duesentrieb26\PhpEdifact\Exception\SyntaxException;
use Duesentrieb26\PhpEdifact\Exception\UnsupportedMessageException;
use Duesentrieb26\PhpEdifact\Exception\ValidationException;
use Duesentrieb26\PhpEdifact\Profile;
use Duesentrieb26\PhpEdifact\Tests\Support\Note;
use Duesentrieb26\PhpEdifact\Tests\Support\NoteTranslator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class EdifactTest extends TestCase
{
    private function profile(): Profile
    {
        return new Profile('TEST01', [new NoteTranslator()]);
    }

    private function envelope(): Envelope
    {
        return new Envelope('S', 'R', 'REF1', createdAt: new \DateTimeImmutable('2026-11-30 10:15'));
    }

    public function testWritesInterchange(): void
    {
        $out = (new Edifact([$this->profile()]))->write([new Note('hello'), new Note('büro')], $this->profile(), $this->envelope());
        self::assertSame(
            "UNA:+,? 'UNB+UNOC:3+S+R+261130:1015+REF1'"
            . "UNH+1+TESTMS:D:96B:UN:TEST01'FTX+ZZZ+++hello'UNT+3+1'"
            . "UNH+2+TESTMS:D:96B:UN:TEST01'FTX+ZZZ+++b\xFCro'UNT+3+2'"
            . "UNZ+2+REF1'",
            $out,
        );
    }

    public function testWritesQualifiersTestFlagAndUtf8(): void
    {
        $env = new Envelope('S', 'R', 'REF1', '14', '14', new \DateTimeImmutable('2026-11-30 10:15'), true, 'UTF-8');
        $out = (new Edifact([$this->profile()]))->write([new Note('büro')], $this->profile(), $env);
        self::assertStringContainsString("UNB+UNOC:3+S:14+R:14+261130:1015+REF1++++++1'", $out);
        self::assertStringContainsString('büro', $out);
    }

    public function testCharactersReplacedForLatin1CannotBreakOutOfTheirSegment(): void
    {
        // "’" becomes "'" (the segment terminator) and the emoji becomes "?" (the release character):
        // both must be escaped after the replacement, or the text would end or corrupt the segment.
        $edifact = new Edifact([$this->profile()]);
        $out = $edifact->write([new Note("Müller’s 😀'UNZ+9")], $this->profile(), $this->envelope());
        self::assertStringContainsString("FTX+ZZZ+++M\xFCller?'s ???'UNZ?+9'UNT+3+1'", $out);
        self::assertEquals(new Note("Müller's ?'UNZ+9"), $edifact->read($out)->messages[0]->document);
    }

    public function testEnvelopeIsValidatedWhenWriting(): void
    {
        $edifact = new Edifact([$this->profile()]);
        try {
            $edifact->write([new Note('x')], $this->profile(), new Envelope('', ' ', ''));
            self::fail('expected ValidationException');
        } catch (ValidationException $e) {
            self::assertCount(3, $e->problems, $e->getMessage());   // sender, recipient, reference missing
        }
        try {
            $edifact->write([new Note('x')], $this->profile(), new Envelope(str_repeat('1', 36), 'R', str_repeat('9', 15), 'TOOLONG', charset: 'utf-8'));
            self::fail('expected ValidationException');
        } catch (ValidationException $e) {
            self::assertCount(4, $e->problems, $e->getMessage());   // sender and reference too long, qualifier too long, unknown charset
        }
    }

    public function testReadsWhatItWrote(): void
    {
        $edifact = new Edifact([$this->profile()]);
        $ic = $edifact->read($edifact->write([new Note('büro')], $this->profile(), $this->envelope()));
        self::assertSame('S', $ic->envelope->sender);
        self::assertSame('REF1', $ic->envelope->reference);
        self::assertEquals(new \DateTimeImmutable('2026-11-30 10:15'), $ic->envelope->createdAt);
        self::assertFalse($ic->envelope->test);
        self::assertCount(1, $ic->messages);
        self::assertEquals(new Note('büro'), $ic->messages[0]->document);
        self::assertSame('TEST01', $ic->messages[0]->profile);
        self::assertSame('TESTMS', $ic->messages[0]->type);
        self::assertNull($ic->messages[0]->error);
        self::assertSame('FTX', $ic->messages[0]->segments[0]->tag);
    }

    public function testOneBadMessageDoesNotLoseTheOthers(): void
    {
        $text = "UNB+UNOC:3+S+R+261130:1015+REF1'"
            . "UNH+1+TESTMS:D:96B:UN:TEST01'FTX+ZZZ+++ok'UNT+3+1'"
            . "UNH+2+TESTMS:D:96B:UN:OTHER9'FTX+ZZZ+++x'UNT+3+2'"       // unknown profile
            . "UNH+3+ORDERS:D:96B:UN:TEST01'BGM+120+1'UNT+3+3'"         // no translator for type
            . "UNH+4+TESTMS:D:96B:UN:TEST01'FTX+ZZZ+++boom'UNT+3+4'"    // translator throws
            . "UNZ+4+REF1'";
        $m = (new Edifact([$this->profile()]))->read($text)->messages;
        self::assertEquals(new Note('ok'), $m[0]->document);
        self::assertInstanceOf(UnsupportedMessageException::class, $m[1]->error);
        self::assertInstanceOf(UnsupportedMessageException::class, $m[2]->error);
        self::assertSame('boom', $m[3]->error->getMessage());
        self::assertNull($m[1]->document);
        self::assertSame('FTX', $m[1]->segments[0]->tag);              // raw segments kept
    }

    public function testFallbackProfileIsUsedWhenCodeIsMissingOrUnknown(): void
    {
        $text = "UNB+UNOC:3+S+R+261130:1015+REF1'UNH+1+TESTMS:D:96B:UN'FTX+ZZZ+++a'UNT+3+1'"
            . "UNH+2+TESTMS:D:96B:UN:ITEK33'FTX+ZZZ+++b'UNT+3+2'UNZ+2+REF1'";
        $m = (new Edifact([]))->read($text, $this->profile())->messages;
        self::assertEquals(new Note('a'), $m[0]->document);
        self::assertEquals(new Note('b'), $m[1]->document);
        self::assertSame('ITEK33', $m[1]->profile);
    }

    public function testAliasIsAcceptedOnRead(): void
    {
        $profile = new Profile('TEST01', [new NoteTranslator()], ['TEST00']);
        $text = "UNB+UNOC:3+S+R+261130:1015+REF1'UNH+1+TESTMS:D:96B:UN:TEST00'FTX+ZZZ+++a'UNT+3+1'UNZ+1+REF1'";
        self::assertEquals(new Note('a'), (new Edifact([$profile]))->read($text)->messages[0]->document);
    }

    /** Partners have sent real orders with UNT+0 and UNZ+0; UNH and UNT delimit the messages, so they are still read. */
    public function testWrongControlCountsAreWarningsAndTheMessagesAreRead(): void
    {
        $edifact = new Edifact([$this->profile()]);
        $ic = $edifact->read("UNB+UNOC:3+S+R+261130:1015+REF1'UNH+7+TESTMS:D:96B:UN:TEST01'FTX+ZZZ+++a'UNT+0+7'UNZ+0+REF1'");
        self::assertEquals(new Note('a'), $ic->messages[0]->document);
        self::assertNull($ic->messages[0]->error);
        self::assertSame(
            ['Message 7: UNT announces 0 segments, found 3', 'UNZ announces 0 messages, found 1'],
            $ic->warnings,
        );

        $ok = $edifact->read("UNB+UNOC:3+S+R+261130:1015+REF1'UNH+1+TESTMS:D:96B:UN:TEST01'FTX+ZZZ+++a'UNT+3+1'UNZ+1+REF1'");
        self::assertSame([], $ok->warnings);
    }

    public function testControlReferencesThatDoNotMatchAreWarnings(): void
    {
        $ic = (new Edifact([$this->profile()]))->read(
            "UNB+UNOC:3+S+R+261130:1015+REF1'UNH+7+TESTMS:D:96B:UN:TEST01'FTX+ZZZ+++a'UNT+3+8'UNZ+1+REF2'",
        );
        self::assertEquals(new Note('a'), $ic->messages[0]->document);
        self::assertSame(
            ['Message 7: UNT repeats the reference as "8"', 'UNZ repeats the interchange reference "REF1" as "REF2"'],
            $ic->warnings,
        );
    }

    public function testAnInterchangeWithoutDocumentsIsNotWritten(): void
    {
        try {
            (new Edifact())->write([], $this->profile(), $this->envelope());
            self::fail('expected ValidationException');
        } catch (ValidationException $e) {
            self::assertSame(['an interchange needs at least one document'], $e->problems);
        }
    }

    /** @return iterable<string, array{string}> */
    public static function brokenFiles(): iterable
    {
        yield 'no UNB' => ["UNH+1+TESTMS:D:96B:UN:TEST01'FTX+ZZZ+++a'UNT+3+1'"];
        yield 'no UNZ' => ["UNB+UNOC:3+S+R+261130:1015+REF1'UNH+1+TESTMS:D:96B:UN:TEST01'FTX+ZZZ+++a'UNT+3+1'"];
        yield 'UNH without UNT' => ["UNB+UNOC:3+S+R+261130:1015+REF1'UNH+1+TESTMS:D:96B:UN:TEST01'FTX+ZZZ+++a'UNZ+1+REF1'"];
        yield 'two interchanges' => [
            "UNB+UNOC:3+S+R+261130:1015+REF1'UNZ+0+REF1'UNB+UNOC:3+S+R+261130:1015+REF2'UNZ+0+REF2'",
        ];
    }

    #[DataProvider('brokenFiles')]
    public function testBrokenFileThrows(string $text): void
    {
        $this->expectException(SyntaxException::class);
        (new Edifact([$this->profile()]))->read($text);
    }

    public function testWritingADocumentTheProfileCannotTranslateThrows(): void
    {
        $this->expectException(UnsupportedMessageException::class);
        (new Edifact())->write([new \stdClass()], $this->profile(), $this->envelope());
    }
}

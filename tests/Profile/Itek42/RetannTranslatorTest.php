<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Tests\Profile\Itek42;

use Duesentrieb26\PhpEdifact\Document\Date;
use Duesentrieb26\PhpEdifact\Document\Party;
use Duesentrieb26\PhpEdifact\Document\ProductDateKind;
use Duesentrieb26\PhpEdifact\Document\ReturnRequest;
use Duesentrieb26\PhpEdifact\Document\ReturnRequestLine;
use Duesentrieb26\PhpEdifact\Edifact;
use Duesentrieb26\PhpEdifact\Envelope;
use Duesentrieb26\PhpEdifact\Exception\UnsupportedMessageException;
use Duesentrieb26\PhpEdifact\Exception\ValidationException;
use Duesentrieb26\PhpEdifact\Message;
use Duesentrieb26\PhpEdifact\Profile;
use PHPUnit\Framework\TestCase;

final class RetannTranslatorTest extends TestCase
{
    private static function day(string $date): Date
    {
        return Date::day(new \DateTimeImmutable($date));
    }

    private static function body(string $text): string
    {
        $from = strpos($text, 'BGM+');

        return substr($text, $from, strpos($text, "UNS+S'") + 6 - $from);
    }

    private function request(): ReturnRequest
    {
        return new ReturnRequest('RA1', self::day('2026-12-01'),
            supplier: new Party('1'), buyer: new Party('2'),
            pickupAddress: new Party(names: ['Baustelle Nord'], street: 'Weg 1', city: 'Hof', postcode: '95028', country: 'DE'),
            lines: [new ReturnRequestLine('1', '2', articleNumber: '900112',
                batchNumbers: ['C1'], serialNumbers: ['S1'], serialNumberRanges: [['S10', 'S19']],
                specification: 'Ventil DN 15', productDate: Date::year(2024), productDateKind: ProductDateKind::ConstructionYear,
                text: 'Karton offen', reason: '13I', reasonText: 'Transportschaden',
                deliveryNoteNumber: 'LS1', deliveryNoteLineNumber: '3', deliveryNoteDate: self::day('2026-11-20'),
                invoiceNumber: 'R1', invoiceDate: self::day('2026-11-21'))],
        );
    }

    public function testWritesAllFields(): void
    {
        $out = (new Edifact())->write([$this->request()], Profile::itek42(), new Envelope('S', 'R', '1'));
        self::assertStringContainsString("UNH+1+RETANN:D:07B:UN:ITEK42'", $out);
        self::assertSame(
            "BGM+70E+RA1+9'DTM+137:20261201:102'NAD+SU+1::9'NAD+WS+2::9'NAD+SF+++Baustelle Nord+Weg 1+Hof++95028+DE'"
            . "LIN+1++900112:MF'PIA+1+C1:NB+S1:SN+S10:SNe+S19:SNl'IMD+++SP:::Ventil DN 15'DTM+94:2024:602'FTX+AAI+++Karton offen'"
            . "QTY+61:2:PCE'CDI+3E+13I:::Transportschaden'RFF+AAJ:LS1:3'DTM+171:20261120:102'RFF+AFL:R1'DTM+171:20261121:102'UNS+S'",
            self::body($out),
        );
    }

    public function testWrittenRequestReadsBackEqual(): void
    {
        $edifact = new Edifact();
        $read = $edifact->read($edifact->write([$this->request()], Profile::itek42(), new Envelope('S', 'R', '1')));
        self::assertNull($read->messages[0]->error);
        self::assertEquals($this->request(), $read->messages[0]->document);
    }

    public function testReadsGuideExampleAndSurvivesRoundTrip(): void
    {
        $edifact = new Edifact();
        $first = $edifact->read(file_get_contents(__DIR__ . '/../../fixtures/itek42/retann-guide.edi'));
        $m = $first->messages[0];
        self::assertNull($m->error);
        self::assertSame('RETANN', $m->type);
        $r = $m->document;
        self::assertInstanceOf(ReturnRequest::class, $r);
        self::assertSame('1', $r->number);
        self::assertEquals(self::day('2014-10-15'), $r->date);
        self::assertSame('4012400000000', $r->supplier->id);
        self::assertSame('Max Mustermann', $r->buyer->contact->name);
        self::assertSame('Musterstadt', $r->pickupAddress->city);
        $l = $r->lines[0];
        self::assertSame(['1', '1', 'CMK', '1'], [$l->number, $l->quantity, $l->unit, $l->articleNumber]);
        self::assertSame(['12345', '12345', '12345', '12345', '12345'], $l->batchNumbers);
        self::assertSame('Freitext Freitext Freitext Freitext', $l->specification);
        self::assertEquals(self::day('2014-10-01'), $l->productDate);          // the guide's example gives a day for the year built
        self::assertSame(ProductDateKind::ConstructionYear, $l->productDateKind);
        self::assertSame('Freitext Freitext Freitext Freitext Freitext', $l->text);
        self::assertSame(['17I', 'Artikelstatusbeschreibung'], [$l->reason, $l->reasonText]);
        self::assertSame(['1', '1'], [$l->deliveryNoteNumber, $l->deliveryNoteLineNumber]);
        self::assertEquals(self::day('2014-10-14'), $l->deliveryNoteDate);
        self::assertNull($l->invoiceNumber);

        $again = $edifact->read($edifact->write([$r], Profile::itek42(), $first->envelope));
        self::assertNull($again->messages[0]->error);
        self::assertEquals($r, $again->messages[0]->document);
    }

    public function testRulesOfItek42(): void
    {
        $line = new ReturnRequestLine('1', '1', articleNumber: 'A1', reason: '17I');
        $cases = [
            // number, supplier, buyer missing, no line
            4 => new ReturnRequest('', self::day('2026-12-01')),
            // supplier and buyer without id; pickup address with a name only
            3 => new ReturnRequest('RA1', self::day('2026-12-01'), supplier: new Party(names: ['Werk']), buyer: new Party(names: ['Handel']),
                pickupAddress: new Party(names: ['Baustelle']), lines: [$line]),
            // line number not numeric, no article number, no quantity, no reason, product date without kind, delivery note date without number
            6 => new ReturnRequest('RA1', self::day('2026-12-01'), supplier: new Party('1'), buyer: new Party('2'), lines: [
                new ReturnRequestLine('A1', '', productDate: Date::year(2024), deliveryNoteDate: self::day('2026-11-20')),
            ]),
            // 46 serial numbers, reason code longer than 3
            2 => new ReturnRequest('RA1', self::day('2026-12-01'), supplier: new Party('1'), buyer: new Party('2'), lines: [
                new ReturnRequestLine('1', '1', articleNumber: 'A1', reason: '17IX', serialNumbers: array_map(strval(...), range(1, 46))),
            ]),
        ];
        foreach ($cases as $expected => $request) {
            try {
                (new Edifact())->write([$request], Profile::itek42(), new Envelope('S', 'R', '1'));
                self::fail("expected $expected problems");
            } catch (ValidationException $e) {
                self::assertCount($expected, $e->problems, $e->getMessage());
            }
        }
    }

    public function testPickupAddressAsGlnOnlyIsValid(): void
    {
        $request = $this->request();
        $request->pickupAddress = new Party('3');
        $out = (new Edifact())->write([$request], Profile::itek42(), new Envelope('S', 'R', '1'));
        self::assertStringContainsString("NAD+SF+3::9'LIN", $out);
    }

    public function testReadsLeniently(): void
    {
        $head = "UNB+UNOC:3+S+R+261201:0800+1'UNH+1+RETANN:D:07B:UN:ITEK42'BGM+70E+RA1+9'DTM+137:20261201:102'NAD+SU+1::9'NAD+WS+2::9'";
        $read = static fn (string $lines, int $count): Message
            => (new Edifact())->read($head . $lines . "UNS+S'UNT+$count+1'UNZ+1+1'")->messages[0];

        // reason code outside the guide's list, DTM+171 without a reference before it, unknown segment
        $m = $read("LIN+1++A1:MF'DTM+171:20261120:102'MEA+AAE+G+KGM:1'QTY+61:1:PCE'CDI+3E+60I'", 12);
        self::assertNull($m->error);
        self::assertSame('60I', $m->document->lines[0]->reason);
        self::assertNull($m->document->lines[0]->deliveryNoteDate);

        // no CDI at all
        $m = $read("LIN+1++A1:MF'QTY+61:1:PCE'", 9);
        self::assertNull($m->error);
        self::assertNull($m->document->lines[0]->reason);

        // not guessed: line without quantity, unknown article number type, wrong document code
        self::assertNotNull($read("LIN+1++A1:MF'CDI+3E+17I'", 9)->error);
        self::assertNotNull($read("LIN+1++A1:XX'QTY+61:1:PCE'", 9)->error);
        self::assertNotNull((new Edifact())->read(str_replace('BGM+70E', 'BGM+71E', $head) . "LIN+1++A1:MF'QTY+61:1:PCE'UNS+S'UNT+9+1'UNZ+1+1'")->messages[0]->error);
    }

    public function testRepeatedSegmentsKeepTheFirst(): void
    {
        $head = "UNB+UNOC:3+S+R+261201:0800+1'UNH+1+RETANN:D:07B:UN:ITEK42'BGM+70E+RA1+9'DTM+137:20261201:102'NAD+SU+1::9'NAD+WS+2::9'";
        $read = static fn (string $lines, int $count): Message
            => (new Edifact())->read($head . $lines . "UNS+S'UNT+$count+1'UNZ+1+1'")->messages[0];

        // the guide: the first CDI is the reason, a further one may say "in original packaging" (60I)
        $l = $read("LIN+1++A1:MF'QTY+61:1:PCE'CDI+3E+17I:::Falsch bestellt'CDI+3E+60I'", 11)->document->lines[0];
        self::assertSame(['17I', 'Falsch bestellt'], [$l->reason, $l->reasonText]);

        // a second delivery note must not take over the first one's date; of two dates the first counts
        $l = $read("LIN+1++A1:MF'QTY+61:1:PCE'RFF+AAJ:LS1:3'DTM+171:20261120:102'DTM+171:20261125:102'RFF+AAJ:LS2'DTM+171:20261126:102'", 14)->document->lines[0];
        self::assertSame(['LS1', '3'], [$l->deliveryNoteNumber, $l->deliveryNoteLineNumber]);
        self::assertEquals(self::day('2026-11-20'), $l->deliveryNoteDate);
    }

    public function testItek35HasNoRetann(): void
    {
        $this->expectException(UnsupportedMessageException::class);
        (new Edifact())->write([$this->request()], Profile::itek35(), new Envelope('S', 'R', '1'));
    }

    /** @return list<string> */
    private static function problems(ReturnRequest $document): array
    {
        try {
            (new Edifact())->write([$document], Profile::itek42(), new Envelope('S', 'R', '1'));

            return [];
        } catch (ValidationException $e) {
            return $e->problems;
        }
    }

    public function testDatesHaveThePrecisionOfTheGuide(): void
    {
        $request = $this->request();
        $request->date = Date::minute(new \DateTimeImmutable('2026-12-01 08:30'));
        $request->lines[0]->productDate = Date::week(2024, 40);
        $request->lines[0]->deliveryNoteDate = Date::year(2026);
        $request->lines[0]->invoiceDate = Date::minute(new \DateTimeImmutable('2026-11-21 09:15'));     // a minute is fine here
        self::assertSame([
            'document date must be a day (Date::day)',
            'line 1: the product date is a day or a year',
            'line 1: delivery note date must be a day or a minute (Date::day, Date::minute)',
        ], self::problems($request));
    }

    public function testTheLineOfAReferenceIsNumeric(): void
    {
        $request = $this->request();
        $request->lines[0]->deliveryNoteLineNumber = '3a';
        $request->lines[0]->invoiceLineNumber = '12';
        self::assertSame(['line 1: delivery note line must be numeric'], self::problems($request));
        $request->lines[0]->deliveryNoteLineNumber = ' 3 ';     // written without the blanks, like every identifier
        self::assertSame([], self::problems($request));
    }

    public function testAPickupAddressWithoutIdAndNameIsOneProblem(): void
    {
        $request = $this->request();
        $request->pickupAddress = new Party(street: 'Weg 1', city: 'Hof');
        self::assertSame(['party SF needs an id or a name'], self::problems($request));
    }

    public function testOnlyTheSummarySeparatorEndsTheLines(): void
    {
        $m = (new Edifact())->read("UNB+UNOC:3+S+R+261201:0800+1'UNH+1+RETANN:D:07B:UN:ITEK42'BGM+70E+RA1+9'DTM+137:20261201:102'"
            . "UNS+D'LIN+1++A1:MF'QTY+61:1:PCE'UNS+S'UNT+8+1'UNZ+1+1'")->messages[0];
        self::assertNull($m->error);
        self::assertCount(1, $m->document->lines);
    }

    public function testTheFirstFilledHeaderSegmentWinsAndABareUnsEndsTheLines(): void
    {
        $body = "BGM+70E+RA1+9'BGM+70E+RA2+9'DTM+137:20261201:102'DTM+137:20261202:102'"
            // an empty NAD is no party; one with only a contact is kept
            . "NAD+WS+::92'NAD+WS+2::9'NAD+WS+8::9'NAD+WS+::92'NAD+SU'CTA+IC+:Max'NAD+SU+1::9'"
            . "LIN+1++A1:MF'QTY+61:1:PCE'UNS'LIN+2++A2:MF'QTY+61:1:PCE'";
        $m = (new Edifact())->read("UNB+UNOC:3+S+R+261201:0800+1'UNH+1+RETANN:D:07B:UN:ITEK42'" . $body
            . sprintf("UNT+%d+1'UNZ+1+1'", substr_count($body, "'") + 2))->messages[0];
        self::assertNull($m->error);
        $r = $m->document;
        self::assertSame(['RA1', '20261201', '2'], [$r->number, $r->date->value->format('Ymd'), $r->buyer->id]);
        self::assertSame([null, 'Max'], [$r->supplier->id, $r->supplier->contact->name]);
        self::assertCount(1, $r->lines);
    }
}

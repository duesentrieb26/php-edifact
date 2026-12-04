<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Tests\Profile\Itek42;

use Duesentrieb26\PhpEdifact\Document\Date;
use Duesentrieb26\PhpEdifact\Document\Party;
use Duesentrieb26\PhpEdifact\Document\ReturnAction;
use Duesentrieb26\PhpEdifact\Document\ReturnActionKind;
use Duesentrieb26\PhpEdifact\Document\ReturnInstruction;
use Duesentrieb26\PhpEdifact\Document\ReturnInstructionLine;
use Duesentrieb26\PhpEdifact\Document\ReturnRejection;
use Duesentrieb26\PhpEdifact\Edifact;
use Duesentrieb26\PhpEdifact\Envelope;
use Duesentrieb26\PhpEdifact\Exception\ValidationException;
use Duesentrieb26\PhpEdifact\Message;
use Duesentrieb26\PhpEdifact\Profile;
use PHPUnit\Framework\TestCase;

final class RetinsTranslatorTest extends TestCase
{
    private static function day(string $date): Date
    {
        return Date::day(new \DateTimeImmutable($date));
    }

    /** RETINS has no UNS: the body ends before UNT. */
    private static function body(string $text): string
    {
        $from = strpos($text, 'BGM+');

        return substr($text, $from, strpos($text, 'UNT+') - $from);
    }

    private function instruction(): ReturnInstruction
    {
        return new ReturnInstruction('RI1', self::day('2026-12-02'), text: 'Kopftext', legalText: 'Es gelten unsere AGB',
            supplier: new Party('1'), buyer: new Party('2'), pickupAddress: new Party('3'),
            carrier: new Party('4', additionalId: 'K77'),
            returnAddress: new Party(names: ['Werk 2'], street: 'Ring 5', city: 'Hof', postcode: '95028', country: 'DE'),
            lines: [
                new ReturnInstructionLine('1', '2', articleNumber: '900112', serialNumbers: ['S1'], specification: 'Ventil DN 15',
                    requestNumber: 'RA1', requestLineNumber: '1', requestDate: self::day('2026-12-01'),
                    actions: [
                        new ReturnAction(ReturnActionKind::PickupBySupplier, 'Abholung', pickupDate: self::day('2026-12-10'), text: 'Bitte bereitstellen'),
                        new ReturnAction(ReturnActionKind::ReturnByWholesaler, returnFrom: self::day('2026-12-08'), returnUntil: self::day('2026-12-12')),
                    ]),
                new ReturnInstructionLine('2', '1', articleNumber: '900113',
                    requestNumber: 'RA1', requestLineNumber: '2', requestDate: self::day('2026-12-01'),
                    rejection: ReturnRejection::Excluded, rejectionReason: 'Sonderanfertigung', rejectionText: 'Keine Ruecknahme'),
            ],
        );
    }

    public function testWritesAllFields(): void
    {
        $out = (new Edifact())->write([$this->instruction()], Profile::itek42(), new Envelope('S', 'R', '1'));
        self::assertStringContainsString("UNH+1+RETINS:D:07B:UN:ITEK42'", $out);
        self::assertStringNotContainsString('UNS', $out);
        self::assertSame(
            "BGM+71E+RI1+9'DTM+137:20261202:102'FTX+ORI+++Kopftext'FTX+OSI+++Es gelten unsere AGB'"
            . "NAD+SU+1::9'NAD+WS+2::9'NAD+SF+3::9'NAD+CA+4::9'RFF+API:K77'NAD+ST+++Werk 2+Ring 5+Hof++95028+DE'"
            . "LIN+1++900112:MF'PIA+1+S1:SN'IMD+++SP:::Ventil DN 15'QTY+61:2:PCE'RFF+70E:RA1:1'DTM+171:20261201:102'"
            . "CDI+3E+20I:::Abholung'DTM+200:20261210:102'FTX+AAI+++Bitte bereitstellen'CDI+3E+12E'DTM+64:20261208:102'DTM+63:20261212:102'"
            . "LIN+2++900113:MF'QTY+61:1:PCE'RFF+70E:RA1:2'DTM+171:20261201:102'CDI+3E+22I:::Sonderanfertigung'FTX+NAI+++Keine Ruecknahme'",
            self::body($out),
        );
    }

    public function testWrittenInstructionReadsBackEqual(): void
    {
        $edifact = new Edifact();
        $read = $edifact->read($edifact->write([$this->instruction()], Profile::itek42(), new Envelope('S', 'R', '1')));
        self::assertNull($read->messages[0]->error);
        self::assertEquals($this->instruction(), $read->messages[0]->document);
    }

    public function testReadsGuideExampleAndSurvivesRoundTrip(): void
    {
        $edifact = new Edifact();
        $first = $edifact->read(file_get_contents(__DIR__ . '/../../fixtures/itek42/retins-guide.edi'));
        $m = $first->messages[0];
        self::assertNull($m->error);
        $r = $m->document;
        self::assertInstanceOf(ReturnInstruction::class, $r);
        self::assertSame('1', $r->number);
        self::assertEquals(self::day('2021-12-31'), $r->date);
        self::assertSame('Hier steht der ORI Text als freier Text Hier kann ein beliebiger Text stehen', $r->text);
        self::assertSame('Hier steht ein Text aufgrund von gesetzlichen Anforderungen', $r->legalText);
        self::assertSame('12345', $r->carrier->additionalId);
        self::assertNull($r->supplier->additionalId);
        self::assertSame('Musterstr. 16', $r->returnAddress->street);
        self::assertNotNull($r->pickupAddress);
        $l = $r->lines[0];
        self::assertSame(['1', '1', 'CMK', '1'], [$l->number, $l->quantity, $l->unit, $l->articleNumber]);
        self::assertCount(5, $l->batchNumbers);
        self::assertSame(['1', '1'], [$l->requestNumber, $l->requestLineNumber]);
        self::assertEquals(Date::minute(new \DateTimeImmutable('2021-12-30 08:00')), $l->requestDate);
        self::assertSame(ReturnRejection::Rejected, $l->rejection);
        self::assertSame('Beschreibung des Artikelstatus', $l->rejectionReason);
        self::assertSame('Freitext Freitext Freitext Freitext Freitext', $l->rejectionText);
        self::assertEquals([new ReturnAction(ReturnActionKind::ReturnByWholesaler, 'Beschreibung des Artikelstatus',
            pickupDate: self::day('2014-10-16'), text: 'Freitext Freitext Freitext Freitext Freitext')], $l->actions);

        $again = $edifact->read($edifact->write([$r], Profile::itek42(), $first->envelope));
        self::assertNull($again->messages[0]->error);
        self::assertEquals($r, $again->messages[0]->document);
    }

    public function testInstructionWithoutNumber(): void
    {
        $instruction = $this->instruction();
        $instruction->number = null;
        $edifact = new Edifact();
        $out = $edifact->write([$instruction], Profile::itek42(), new Envelope('S', 'R', '1'));
        self::assertStringContainsString("BGM+71E++9'", $out);
        self::assertNull($edifact->read($out)->messages[0]->document->number);
    }

    public function testRulesOfItek42(): void
    {
        $day = self::day('2026-12-01');
        $line = new ReturnInstructionLine('1', '1', articleNumber: 'A1', requestNumber: 'RA1', requestLineNumber: '1', requestDate: $day);
        $six = array_fill(0, 6, new ReturnAction(ReturnActionKind::DisposeByWholesaler));
        $cases = [
            // supplier, buyer missing, no line
            [3, new ReturnInstruction('RI1', $day)],
            // return address with an id only
            [1, new ReturnInstruction('RI1', $day, supplier: new Party('1'), buyer: new Party('2'), returnAddress: new Party('5'), lines: [$line])],
            // line number not numeric, no article number, no quantity, request number, request line and request date missing
            [6, new ReturnInstruction('RI1', $day, supplier: new Party('1'), buyer: new Party('2'), lines: [new ReturnInstructionLine('A1', '')])],
            // rejection text without a rejection, 6 actions
            [2, new ReturnInstruction('RI1', $day, supplier: new Party('1'), buyer: new Party('2'), lines: [
                new ReturnInstructionLine('1', '1', articleNumber: 'A1', requestNumber: 'RA1', requestLineNumber: '1', requestDate: $day,
                    rejectionText: 'Nein', actions: $six),
            ])],
            // an action with all three dates
            [1, new ReturnInstruction('RI1', $day, supplier: new Party('1'), buyer: new Party('2'), lines: [
                new ReturnInstructionLine('1', '1', articleNumber: 'A1', requestNumber: 'RA1', requestLineNumber: '1', requestDate: $day,
                    actions: [new ReturnAction(ReturnActionKind::PickupBySupplier, pickupDate: $day, returnFrom: $day, returnUntil: $day)]),
            ])],
        ];
        foreach ($cases as [$expected, $instruction]) {
            try {
                (new Edifact())->write([$instruction], Profile::itek42(), new Envelope('S', 'R', '1'));
                self::fail("expected $expected problems");
            } catch (ValidationException $e) {
                self::assertCount($expected, $e->problems, $e->getMessage());
            }
        }
    }

    public function testReadsLeniently(): void
    {
        $head = "UNB+UNOC:3+S+R+261201:0800+1'UNH+1+RETINS:D:07B:UN:ITEK42'BGM+71E+RI1+9'DTM+137:20261202:102'NAD+SU+1::9'NAD+WS+2::9'";
        $read = static fn (string $lines, int $count): Message
            => (new Edifact())->read($head . $lines . "UNT+$count+1'UNZ+1+1'")->messages[0];

        // nine request dates are allowed by the guide: the first one counts; a date before any reference is skipped
        $m = $read("LIN+1++A1:MF'DTM+171:20261101:102'QTY+61:1:PCE'RFF+70E:RA1:1'DTM+171:20261201:102'DTM+171:20261202:102'CDI+3E+14E'", 13);
        self::assertNull($m->error);
        self::assertEquals(self::day('2026-12-01'), $m->document->lines[0]->requestDate);
        self::assertEquals([new ReturnAction(ReturnActionKind::DisposeByWholesaler)], $m->document->lines[0]->actions);

        // not guessed: a CDI code that is neither a rejection nor an action
        self::assertNotNull($read("LIN+1++A1:MF'QTY+61:1:PCE'RFF+70E:RA1:1'CDI+3E+99X'", 10)->error);

        // not guessed either: the guide's own example is day-month-year, but 203 is CCYYMMDDHHMM, also in the guide's text
        self::assertSame('DTM "311220000000" in format "203" is not a valid date',
            $read("LIN+1++A1:MF'QTY+61:1:PCE'RFF+70E:RA1:1'DTM+171:311220000000:203'CDI+3E+14E'", 11)->error->getMessage());
    }

    /** @return list<string> */
    private static function problems(ReturnInstruction $document): array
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
        $instruction = $this->instruction();
        $instruction->date = Date::year(2026);
        $instruction->lines[0]->requestDate = Date::week(2026, 49);
        $instruction->lines[0]->actions[0]->pickupDate = Date::year(2026);
        $instruction->lines[0]->actions[1]->returnFrom = Date::minute(new \DateTimeImmutable('2026-12-08 07:00'));    // a minute is fine here
        self::assertSame([
            'document date must be a day (Date::day)',
            'line 1: return request date must be a day or a minute (Date::day, Date::minute)',
            'line 1: pickup date must be a day or a minute (Date::day, Date::minute)',
        ], self::problems($instruction));
    }

    public function testTheLineOfTheRequestIsNumeric(): void
    {
        $instruction = $this->instruction();
        $instruction->lines[0]->requestLineNumber = 'x1';
        self::assertSame(['line 1: return request line must be numeric'], self::problems($instruction));
        $instruction->lines[0]->requestLineNumber = ' 1 ';      // written without the blanks, like every identifier
        self::assertSame([], self::problems($instruction));
    }

    public function testACarrierNeedsMoreThanItsAdditionalId(): void
    {
        $instruction = $this->instruction();
        $instruction->carrier = new Party(additionalId: 'K77');
        self::assertSame(['the carrier needs an id or a name: its additional id cannot stand alone'], self::problems($instruction));
    }

    public function testTheRequestDateFollowsTheRequestDirectly(): void
    {
        $m = (new Edifact())->read("UNB+UNOC:3+S+R+261201:0800+1'UNH+1+RETINS:D:07B:UN:ITEK42'BGM+71E+RI1+9'DTM+137:20261202:102'NAD+SU+1::9'NAD+WS+2::9'"
            . "LIN+1++A1:MF'QTY+61:1:PCE'RFF+70E:RA1:1'CDI+3E+14E'DTM+171:20261201:102'UNT+11+1'UNZ+1+1'")->messages[0];
        self::assertNull($m->error);
        self::assertSame('RA1', $m->document->lines[0]->requestNumber);
        self::assertNull($m->document->lines[0]->requestDate);
    }

    public function testTheFirstFilledSegmentWins(): void
    {
        $body = "BGM+71E+RI1+9'BGM+71E+RI2+9'DTM+137:20261202:102'DTM+137:20261203:102'NAD+SU+1::9'NAD+WS+::92'NAD+WS+2::9'NAD+WS+8::9'NAD+WS+::92'"
            // a request without a number has no date; behind the first request another DTM may stand before its date
            . "LIN+1++A1:MF'QTY+61:1:PCE'RFF+70E'DTM+171:20261130:102'RFF+70E:RA1:1'DTM+200:20261210:102'DTM+171:20261201:102'RFF+70E:RA2:2'DTM+171:20261205:102'";
        $m = (new Edifact())->read("UNB+UNOC:3+S+R+261201:0800+1'UNH+1+RETINS:D:07B:UN:ITEK42'" . $body
            . sprintf("UNT+%d+1'UNZ+1+1'", substr_count($body, "'") + 2))->messages[0];
        self::assertNull($m->error);
        $i = $m->document;
        self::assertSame(['RI1', '20261202', '2'], [$i->number, $i->date->value->format('Ymd'), $i->buyer->id]);
        $line = $i->lines[0];
        self::assertSame(['RA1', '1', '20261201'], [$line->requestNumber, $line->requestLineNumber, $line->requestDate?->value->format('Ymd')]);
    }
}

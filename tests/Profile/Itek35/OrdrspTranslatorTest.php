<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Tests\Profile\Itek35;

use Duesentrieb26\PhpEdifact\Document\AllowanceCharge;
use Duesentrieb26\PhpEdifact\Document\Date;
use Duesentrieb26\PhpEdifact\Document\DeliveryDate;
use Duesentrieb26\PhpEdifact\Document\DeliveryDateKind;
use Duesentrieb26\PhpEdifact\Document\DeliveryMode;
use Duesentrieb26\PhpEdifact\Document\LineAction;
use Duesentrieb26\PhpEdifact\Document\OrderResponse;
use Duesentrieb26\PhpEdifact\Document\OrderResponseLine;
use Duesentrieb26\PhpEdifact\Document\OrderResponseType;
use Duesentrieb26\PhpEdifact\Document\Party;
use Duesentrieb26\PhpEdifact\Document\Price;
use Duesentrieb26\PhpEdifact\Document\PriceType;
use Duesentrieb26\PhpEdifact\Document\ScheduledDelivery;
use Duesentrieb26\PhpEdifact\Edifact;
use Duesentrieb26\PhpEdifact\Envelope;
use Duesentrieb26\PhpEdifact\Exception\ValidationException;
use Duesentrieb26\PhpEdifact\Profile;
use Duesentrieb26\PhpEdifact\Syntax\Charset;
use PHPUnit\Framework\TestCase;

final class OrdrspTranslatorTest extends TestCase
{
    private function fixture(string $name): string
    {
        return file_get_contents(__DIR__ . '/../../fixtures/itek35/' . $name);
    }

    private static function day(string $date): Date
    {
        return Date::day(new \DateTimeImmutable($date));
    }

    /** The message body from BGM up to and including UNS. */
    private static function body(string $text): string
    {
        $from = strpos($text, 'BGM+');

        return substr($text, $from, strpos($text, "UNS+S'") + 6 - $from);
    }

    public function testReadsRealOutboundConfirmation(): void
    {
        $ic = (new Edifact())->read($this->fixture('ordrsp-outbound.edi'));
        self::assertNull($ic->envelope->senderQualifier);
        self::assertSame('I6B0684EA72ED8', $ic->envelope->reference);
        $m = $ic->messages[0];
        self::assertNull($m->error);
        self::assertSame('M6B0684EA6C386', $m->reference);
        $r = $m->document;
        self::assertInstanceOf(OrderResponse::class, $r);
        self::assertSame('700202', $r->number);
        self::assertSame(OrderResponseType::Confirmation, $r->type);
        self::assertFalse($r->isChange);
        self::assertEquals(self::day('2026-11-25'), $r->date);
        self::assertEquals([new DeliveryDate(Date::week(2026, 48))], $r->deliveryDates);
        self::assertSame('100.A10B-87654321-002', $r->orderNumber);
        self::assertSame('700303', $r->branchNumber);
        self::assertSame('4012345100006', $r->supplier->id);
        self::assertSame('Erika Muster', $r->supplier->contact->name);
        self::assertSame('+49 (0123) 456 - 199', $r->buyer->contact->phone);
        self::assertSame('4012345300000', $r->shipTo->id);
        self::assertCount(1, $r->lines);
        $l = $r->lines[0];
        self::assertSame('100', $l->number);
        self::assertSame('900112', $l->articleNumber);
        self::assertSame('1', $l->quantity);
        self::assertEquals([new DeliveryDate(Date::week(2026, 48))], $l->deliveryDates);
        self::assertSame('100.A10B-87654321-002', $l->orderNumber);   // the line's own RFF+VN, not the header's
        self::assertSame('100', $l->orderLineNumber);
    }

    public function testRealOutboundConfirmationIsWrittenExactlyAsTheForkDid(): void
    {
        $edifact = new Edifact();
        $text = $this->fixture('ordrsp-outbound.edi');
        $ic = $edifact->read($text);
        $out = $edifact->write([$ic->messages[0]->document], Profile::itek35(), $ic->envelope);
        self::assertSame(self::body($text), self::body(Charset::toUtf8($out)));
    }

    public function testReadsGuideExample(): void
    {
        $m = (new Edifact())->read($this->fixture('ordrsp-guide.edi'))->messages[0];
        self::assertNull($m->error);
        $r = $m->document;
        self::assertSame(OrderResponseType::ConfirmationOfSupplierOrder, $r->type);
        self::assertTrue($r->isChange);
        self::assertSame(DeliveryMode::ExpressComplete, $r->deliveryMode);
        self::assertSame('456123', $r->supplierProcessNumber);
        self::assertNull($r->orderNumber);
        self::assertSame(['Firma Muster', 'Werk 1'], $r->supplier->names);
        self::assertSame('789456123', $r->supplierRegistrationNumber);
        self::assertSame('Frau Muster', $r->supplier->contact->name);
        self::assertSame('EUR', $r->currency);
        self::assertEquals([new AllowanceCharge(percent: '2.25')], $r->allowances);
        self::assertCount(2, $r->lines);

        [$first, $second] = $r->lines;
        self::assertNull($first->action);
        self::assertSame('9.000', $first->quantity);
        self::assertEquals([new DeliveryDate(self::day('2005-04-15'))], $first->deliveryDates);
        self::assertEquals([new Price('12.00', PriceType::Gross, '1', 'PCE')], $first->prices);
        self::assertSame('6711928301', $first->orderNumber);
        self::assertEquals([new AllowanceCharge(amount: '0.50')], $first->allowances);
        self::assertEquals([                                                // partial deliveries stay out of quantity and dates
            new ScheduledDelivery('2500', 'PCE', new DeliveryDate(self::day('2005-04-10'))),
            new ScheduledDelivery('6500', 'PCE', new DeliveryDate(self::day('2005-04-30'))),
        ], $first->schedule);

        self::assertSame(LineAction::WrongArticleNumber, $second->action);
        self::assertSame(['Text für Artikel 2'], $second->texts);
        self::assertSame('0.75', $second->netMultiplier);
        self::assertSame([], $second->allowances);                          // the multiplier is not an allowance
        self::assertSame([], $second->schedule);
    }

    public function testGuideExampleSurvivesWriteAndReadAgain(): void
    {
        $edifact = new Edifact();
        $first = $edifact->read($this->fixture('ordrsp-guide.edi'));
        $again = $edifact->read($edifact->write([$first->messages[0]->document], Profile::itek35(), $first->envelope));
        self::assertNull($again->messages[0]->error);
        self::assertEquals($first->messages[0]->document, $again->messages[0]->document);
    }

    public function testWritesEveryFieldInTheOrderOfTheFork(): void
    {
        $response = new OrderResponse('AB1', self::day('2026-12-01'), isChange: true, orderNumber: 'B1',
            deliveryDates: [new DeliveryDate(Date::week(2026, 51))], deliveryMode: DeliveryMode::Complete,
            text: 'Kopftext', carrierNote: 'Avis', supplierProcessNumber: 'V1', projectNumber: 'O1', projectName: 'Objekt',
            branchNumber: '020', callOffOrderNumber: 'AB9', collectiveOrderNumber: 'S1',
            supplier: new Party('1'), supplierRegistrationNumber: 'HRB 1', buyer: new Party('2'), shipTo: new Party('3'),
            currency: 'EUR', transportMode: '3', deliveryTerms: 'DDP',
            allowances: [new AllowanceCharge(true, amount: '9.90', code: 'DL')],
            lines: [new OrderResponseLine('10', '5', articleNumber: '900112', action: LineAction::QuantityChanged,
                texts: ['Hinweis'],
                deliveryDates: [new DeliveryDate(self::day('2026-12-08'), DeliveryDateKind::Despatch), new DeliveryDate(Date::week(2026, 51))],
                prices: [new Price('10.00', PriceType::Net), new Price('12.50')],
                orderDate: self::day('2026-11-25'), orderLineNumber: '100', netMultiplier: '0.75',
                allowances: [new AllowanceCharge(percent: '3.00', code: 'ZZZ', description: 'Sonderrabatt')],
                schedule: [
                    new ScheduledDelivery('2', 'PCE', new DeliveryDate(self::day('2026-12-08'))),
                    new ScheduledDelivery('3', 'PCE', new DeliveryDate(Date::week(2026, 51))),
                ])],
        );
        $edifact = new Edifact();
        $out = $edifact->write([$response], Profile::itek35(), new Envelope('S', 'R', '1'));
        self::assertSame(
            "BGM+231+AB1+4'DTM+4:20261201:102'DTM+2:202651:616'IMD+++VL::89'RFF+VN:B1'FTX+ORI+++Kopftext'FTX+DIN+++Avis'"
            . "RFF+ACD:S1'RFF+AAS:020'RFF+AEP:O1'RFF+AFO:Objekt'RFF+ACE:V1'RFF+CO:AB9'"
            . "NAD+SU+1::9'RFF+XA:HRB 1'NAD+WS+2::9'NAD+ST+3::9'CUX+2:EUR'TOD+6++DDP'ALC+C++++DL'MOA+8:9,90'TDT+13++3'"
            . "LIN+10+6+900112:MF'IMD+++ZU:::Hinweis'QTY+12:5:PCE'DTM+133:20261208:102'DTM+2:202651:616'"
            . "PRI+NTP:10,00:::1:PCE'PRI+GRP:12,50:::1:PCE'RFF+VN:B1'DTM+4:20261125:102'RFF+LI:100'"
            . "ALC+A++++SF'PCD+1:0,75'ALC+A++++ZZZ:::Sonderrabatt'PCD+3:3,00'"
            . "SCC+22'QTY+11:2:PCE'DTM+2:20261208:102'QTY+11:3:PCE'DTM+2:202651:616'UNS+S'",
            self::body($out),
        );

        // codes the library cannot derive (DL, ZZZ with a description) and the multiplier survive a round trip
        $again = $edifact->read($out)->messages[0]->document;
        self::assertEquals($response->allowances, $again->allowances);
        self::assertEquals($response->lines[0]->allowances, $again->lines[0]->allowances);
        self::assertSame('0.75', $again->lines[0]->netMultiplier);
        self::assertSame('B1', $again->orderNumber);
        self::assertSame('B1', $again->lines[0]->orderNumber);
    }

    public function testZeroQuantityWithUnknownDeliveryDate(): void
    {
        $response = new OrderResponse('AB1', self::day('2026-12-01'), orderNumber: 'B1', lines: [
            new OrderResponseLine('10', '0', articleNumber: '900112', action: LineAction::NotAvailable, deliveryDateUnknown: true),
        ]);
        $edifact = new Edifact();
        $out = $edifact->write([$response], Profile::itek35(), new Envelope('S', 'R', '1'));
        self::assertStringContainsString("LIN+10+10+900112:MF'QTY+12:0:PCE'DTM+999'RFF+VN:B1'UNS+S'", $out);
        $line = $edifact->read($out)->messages[0]->document->lines[0];
        self::assertSame('0', $line->quantity);
        self::assertTrue($line->deliveryDateUnknown);
        self::assertSame([], $line->deliveryDates);
        self::assertSame(LineAction::NotAvailable, $line->action);
    }

    public function testUnknownDeliveryDateInTheHeaderFollowsTheDocumentDate(): void
    {
        // Guide p. 12: DTM qualifier 999 "Lieferdatum kann noch nicht angegeben werden" in the header, too.
        $response = new OrderResponse('AB1', self::day('2026-12-01'), deliveryDateUnknown: true, orderNumber: 'B1', lines: [
            new OrderResponseLine('10', '1', articleNumber: '900112', deliveryDateUnknown: true),
        ]);
        $edifact = new Edifact();
        $out = $edifact->write([$response], Profile::itek35(), new Envelope('S', 'R', '1'));
        self::assertStringContainsString("BGM+231+AB1'DTM+4:20261201:102'DTM+999'RFF+VN:B1'", $out);
        $again = $edifact->read($out)->messages[0]->document;
        self::assertTrue($again->deliveryDateUnknown);
        self::assertSame([], $again->deliveryDates);

        $response->deliveryDateUnknown = false;
        self::assertFalse($edifact->read($edifact->write([$response], Profile::itek35(), new Envelope('S', 'R', '1')))->messages[0]->document->deliveryDateUnknown);
    }

    public function testCollectsProblems(): void
    {
        $prices = [new Price('1.00'), new Price('2.00'), new Price('3.00')];
        $schedule = array_fill(0, 11, new ScheduledDelivery('1', 'PCE', new DeliveryDate(self::day('2026-12-08'))));
        $cases = [
            2 => new OrderResponse('', self::day('2026-12-01')),                                    // number missing, no line
            3 => new OrderResponse('AB1', self::day('2026-12-01'), lines: [                         // no article/specification, 3 prices, 11 partial deliveries
                new OrderResponseLine('10', '1', prices: $prices, schedule: $schedule),
            ]),
        ];
        foreach ($cases as $expected => $response) {
            try {
                (new Edifact())->write([$response], Profile::itek35(), new Envelope('S', 'R', '1'));
                self::fail('expected ValidationException');
            } catch (ValidationException $e) {
                self::assertCount($expected, $e->problems, $e->getMessage());
            }
        }
    }

    public function testUnknownLineActionBecomesMessageError(): void
    {
        $text = "UNB+UNOC:3+S+R+261130:1015+1'UNH+1+ORDRSP:D:96B:UN:ITEK35'BGM+231+AB1'DTM+4:20261201:102'"
            . "LIN+1+99+A1:MF'QTY+12:1:PCE'UNS+S'UNT+7+1'UNZ+1+1'";
        $m = (new Edifact())->read($text)->messages[0];
        self::assertNull($m->document);
        self::assertStringContainsString('99', $m->error->getMessage());
    }

    public function testLineTextsAreSplitAtWordsLikeTheForkAndReadBack(): void
    {
        $response = new OrderResponse('AB1', self::day('2026-12-01'), orderNumber: 'B1', lines: [
            new OrderResponseLine('1', '1', articleNumber: 'A1', specification: 'Flansch Hz. 180/8 Flansch',
                texts: ['incl. Regelung und Begrenzer 3/4/6 KW']),
        ]);
        $edifact = new Edifact();
        $out = $edifact->write([$response], Profile::itek35(), new Envelope('S', 'R', '1'));
        self::assertStringContainsString("IMD+++SP:::Flansch Hz. 180/8 Flansch'IMD+++ZU:::incl. Regelung und Begrenzer 3/4/6:KW'", $out);
        $line = $edifact->read($out)->messages[0]->document->lines[0];
        self::assertSame(['incl. Regelung und Begrenzer 3/4/6 KW'], $line->texts);
        self::assertSame('Flansch Hz. 180/8 Flansch', $line->specification);
    }

    public function testNetPriceIsWrittenBeforeGrossPriceLikeTheFork(): void
    {
        $response = new OrderResponse('AB1', self::day('2026-12-01'), orderNumber: 'B1', lines: [
            new OrderResponseLine('1', '1', articleNumber: 'A1', prices: [new Price('100.00'), new Price('80.00', PriceType::Net)]),
        ]);
        $out = (new Edifact())->write([$response], Profile::itek35(), new Envelope('S', 'R', '1'));
        self::assertStringContainsString("PRI+NTP:80,00:::1:PCE'PRI+GRP:100,00:::1:PCE'", $out);
    }

    public function testEmptyLineOrderNumberFallsBackToTheHeader(): void
    {
        $response = new OrderResponse('AB1', self::day('2026-12-01'), orderNumber: 'PO1', lines: [
            new OrderResponseLine('1', '1', articleNumber: 'A1', orderNumber: ''),
        ]);
        $envelope = new Envelope('S', 'R', '1');
        self::assertStringContainsString("QTY+12:1:PCE'RFF+VN:PO1'", (new Edifact())->write([$response], Profile::itek35(), $envelope));
        $response->orderDate = self::day('2026-11-30');
        self::assertStringContainsString("QTY+12:1:PCE'RFF+ON:PO1'", (new Edifact())->write([$response], Profile::itek42(), $envelope));
    }

    public function testReaderTakesOnlyTheQualifiersItKnows(): void
    {
        $read = static fn (string $lines) => (new Edifact())->read(
            "UNB+UNOC:3+S+R+261130:1015+1'UNH+1+ORDRSP:D:96B:UN:ITEK35'BGM+231+AB1'DTM+4:20261201:102'"
            . $lines . "UNS+S'UNT+" . (substr_count($lines, "'") + 5) . "+1'UNZ+1+1'",
        )->messages[0]->document->lines[0];

        self::assertSame('5', $read("LIN+1++A1:MF'QTY+12:5:PCE'QTY+21:10:PCE'")->quantity);      // ordered quantity is not the confirmed one

        $line = $read("LIN+1++A1:MF'QTY+12:4:PCE'SCC+22'QTY+11:4:PCE'DTM+133:20261129:102'DTM+2:20261201:102'");
        self::assertEquals([new ScheduledDelivery('4', 'PCE', new DeliveryDate(self::day('2026-11-29'), DeliveryDateKind::Despatch))], $line->schedule);
        self::assertSame([], $line->deliveryDates);                                              // dates after SCC belong to the schedule

        self::assertSame([], $read("LIN+1++A1:MF'QTY+12:4:PCE'SCC+22'QTY+11:4:PCE'DTM+10:20261201:102'")->schedule);   // unknown date qualifier: not guessed
    }

    public function testReferencedLineNumberIsValidated(): void
    {
        $response = new OrderResponse('AB1', self::day('2026-12-01'), orderNumber: 'B1', orderDate: self::day('2026-11-30'), lines: [
            new OrderResponseLine('1', '1', articleNumber: 'A1', orderLineNumber: "1234567\n8"),
        ]);
        $this->expectException(ValidationException::class);
        (new Edifact())->write([$response], Profile::itek42(), new Envelope('S', 'R', '1'));
    }

    public function testRegistrationNumberIsTheSuppliersOnlyAfterTheSupplier(): void
    {
        $read = static fn (string $type, string $body) => (new Edifact())->read(
            "UNB+UNOC:3+S+R+261130:1015+1'UNH+1+$type:D:96B:UN:ITEK35'" . $body . "UNT+" . (substr_count($body, "'") + 2) . "+1'UNZ+1+1'",
        )->messages[0]->document;
        $head = "BGM+231+AB1'DTM+4:20261201:102'";
        $line = "LIN+1++A1:MF'QTY+12:1:PCE'UNS+S'";
        self::assertSame('REG', $read('ORDRSP', $head . "NAD+SU+1::9'RFF+XA:REG'NAD+WS+2::9'" . $line)->supplierRegistrationNumber);
        self::assertNull($read('ORDRSP', $head . "NAD+SU+1::9'NAD+WS+2::9'RFF+XA:WSREG'" . $line)->supplierRegistrationNumber);
    }
}

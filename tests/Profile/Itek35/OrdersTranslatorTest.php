<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Tests\Profile\Itek35;

use Duesentrieb26\PhpEdifact\Document\AllowanceCharge;
use Duesentrieb26\PhpEdifact\Document\ArticleNumberType;
use Duesentrieb26\PhpEdifact\Document\Contact;
use Duesentrieb26\PhpEdifact\Document\Date;
use Duesentrieb26\PhpEdifact\Document\DeliveryDate;
use Duesentrieb26\PhpEdifact\Document\DeliveryMode;
use Duesentrieb26\PhpEdifact\Document\Order;
use Duesentrieb26\PhpEdifact\Document\OrderLine;
use Duesentrieb26\PhpEdifact\Document\OrderType;
use Duesentrieb26\PhpEdifact\Document\Party;
use Duesentrieb26\PhpEdifact\Document\Price;
use Duesentrieb26\PhpEdifact\Document\PriceType;
use Duesentrieb26\PhpEdifact\Edifact;
use Duesentrieb26\PhpEdifact\Envelope;
use Duesentrieb26\PhpEdifact\Exception\ValidationException;
use Duesentrieb26\PhpEdifact\Profile;
use Duesentrieb26\PhpEdifact\Syntax\Charset;
use PHPUnit\Framework\TestCase;

final class OrdersTranslatorTest extends TestCase
{
    private function fixture(string $name): string
    {
        return file_get_contents(__DIR__ . '/../../fixtures/itek35/' . $name);
    }

    /** The only difference a round trip may show is the order of consecutive COM segments. */
    private function normalize(string $text): string
    {
        $out = [];
        $coms = [];
        foreach (explode("'", $text) as $segment) {
            if (str_starts_with($segment, 'COM+')) {
                $coms[] = $segment;
                continue;
            }
            sort($coms);
            array_push($out, ...$coms);
            $coms = [];
            $out[] = $segment;
        }

        return implode("'", $out);
    }

    public function testReadsRealInboundOrder(): void
    {
        $ic = (new Edifact())->read($this->fixture('orders-inbound.edi'));
        self::assertSame('4012345200003', $ic->envelope->sender);
        self::assertSame('14', $ic->envelope->senderQualifier);
        $m = $ic->messages[0];
        self::assertNull($m->error);
        self::assertSame('ITEK35', $m->profile);
        $o = $m->document;
        self::assertInstanceOf(Order::class, $o);
        self::assertSame('010.100S-12345678-001', $o->number);
        self::assertSame(OrderType::ExceptionCommission, $o->type);
        self::assertEquals(Date::day(new \DateTimeImmutable('2026-11-25')), $o->date);
        self::assertSame('020', $o->branchNumber);
        self::assertSame('4012345100006', $o->supplier->id);
        self::assertSame('Muster, Max', $o->buyer->contact->name);
        self::assertSame('+49 (0123) 4567 - 205', $o->buyer->contact->phone);
        self::assertSame('max.muster@example.com', $o->buyer->contact->email);
        self::assertNull($o->shipTo->id);
        self::assertSame(['Neubau Bürogebäude Beispiel', 'z.Vfg. Fa. Muster, Musterstadt', 'Hr.Test Tel. 0123-4567890'], $o->shipTo->names);
        self::assertSame('Musterweg 55a', $o->shipTo->street);
        self::assertSame('12345', $o->shipTo->postcode);
        self::assertSame('Test', $o->shipTo->contact->name);
        self::assertSame('EUR', $o->currency);
        self::assertSame('3', $o->transportMode);
        self::assertSame('ZZZ', $o->deliveryTerms);
        self::assertCount(1, $o->lines);
        $l = $o->lines[0];
        self::assertSame('7000', $l->number);
        self::assertSame('900109', $l->articleNumber);
        self::assertSame(ArticleNumberType::Manufacturer, $l->articleNumberType);
        self::assertSame('5', $l->quantity);
        self::assertSame('PCE', $l->unit);
        self::assertSame('lt. Werksangebot: 700505', $l->texts[0]);
        self::assertCount(5, $l->texts);
    }

    public function testRealInboundOrderRoundTripsExactly(): void
    {
        $edifact = new Edifact();
        $text = $this->fixture('orders-inbound.edi');
        $ic = $edifact->read($text);
        $out = $edifact->write([$ic->messages[0]->document], Profile::itek35(), $ic->envelope);
        self::assertSame($this->normalize(strstr($text, 'UNH+')), $this->normalize(strstr(Charset::toUtf8($out), 'UNH+')));
    }

    public function testReadsGuideExample(): void
    {
        $o = (new Edifact())->read($this->fixture('orders-guide.edi'))->messages[0]->document;
        self::assertSame(OrderType::Stock, $o->type);
        self::assertSame(DeliveryMode::Express, $o->deliveryMode);
        self::assertSame('Freier Text der eine manuelle Bearbeitung notwendig macht', $o->text);
        self::assertSame('456123', $o->supplierProcessNumber);
        self::assertSame(['Firma', 'Muster'], $o->supplier->names);
        self::assertSame('Frau Muster', $o->supplier->contact->name);
        self::assertSame('21', $o->transportMode);
        self::assertSame('CAF', $o->deliveryTerms);
        self::assertEquals([new AllowanceCharge(amount: '10.50')], $o->allowances);
        $l = $o->lines[0];
        self::assertSame('9.000', $l->quantity);
        self::assertSame('CMK', $l->unit);
        self::assertSame(['Zusatztext zur Position'], $l->texts);    // a first component shorter than 35 was split by words
        self::assertEquals([new DeliveryDate(Date::day(new \DateTimeImmutable('2005-04-15')))], $l->deliveryDates);
        self::assertEquals(new Price('12.00', PriceType::Gross, '1', 'PCE'), $l->price);
        self::assertSame('ARB4711034', $l->callOffOrderNumber);
        self::assertEquals([new AllowanceCharge(percent: '10.00')], $l->allowances);
    }

    public function testGuideExampleSurvivesWriteAndReadAgain(): void
    {
        $edifact = new Edifact();
        $first = $edifact->read($this->fixture('orders-guide.edi'));
        $again = $edifact->read($edifact->write([$first->messages[0]->document], Profile::itek35(), $first->envelope));
        self::assertEquals($first->messages[0]->document, $again->messages[0]->document);
    }

    public function testWritesNumbersWithCommaAndWrapsTexts(): void
    {
        $order = new Order('4711', OrderType::Stock, Date::day(new \DateTimeImmutable('2026-12-01')), lines: [
            new OrderLine('10', '2.5', 'MTR', '900109', texts: ['Bitte die 5 St. Einschraubheizungen und mehr dazu'],
                price: new Price('12.50')),
        ]);
        $out = (new Edifact())->write([$order], Profile::itek35(), new Envelope('S', 'R', '1'));
        self::assertStringContainsString("BGM+120+4711'DTM+4:20261201:102'LIN+10++900109:MF'", $out);
        self::assertStringContainsString("IMD+++ZU::89:Bitte die 5 St. Einschraubheizungen: und'IMD+++ZU::89:mehr dazu'", $out);
        self::assertStringContainsString("QTY+12:2,5:MTR'PRI+GRP:12,50:::1:MTR'UNS+S'", $out);
    }

    public function testEmptyStringsProduceNoSegments(): void
    {
        $order = new Order('4711', OrderType::Stock, Date::day(new \DateTimeImmutable('2026-12-01')),
            text: '', branchNumber: '  ', projectName: '', currency: '',
            supplier: new Party('4012345100006', contact: new Contact('', '', '')),
            lines: [new OrderLine('10', '1', articleNumber: '900109', texts: ['', ' '], variantArticleNumber: '')]);
        $out = (new Edifact())->write([$order], Profile::itek35(), new Envelope('S', 'R', '1'));
        self::assertStringContainsString(
            "BGM+120+4711'DTM+4:20261201:102'NAD+SU+4012345100006::9'LIN+10++900109:MF'QTY+12:1:PCE'UNS+S'UNT+8+1'",
            $out,
        );
    }

    public function testCollectsAllProblemsWhenWriting(): void
    {
        $order = new Order('', OrderType::QuickPick, Date::day(new \DateTimeImmutable('2026-12-01')), lines: [
            new OrderLine('10', '1,5'),                                         // no article, no specification, bad number
            new OrderLine('11', '1', articleNumber: str_repeat('9', 36)),
        ]);
        try {
            (new Edifact())->write([$order], Profile::itek35(), new Envelope('S', 'R', '1'));
            self::fail('expected ValidationException');
        } catch (ValidationException $e) {
            // number missing, type not in ITEK35, line 10 quantity, line 10 article/specification, line 11 article too long
            self::assertCount(5, $e->problems, $e->getMessage());
        }
    }

    public function testSkipsUnknownSegmentsWhenReading(): void
    {
        $text = "UNB+UNOC:3+S+R+261130:1015+1'UNH+1+ORDERS:D:96B:UN:ITEK35'BGM+120+4711'DTM+4:20261201:102'"
            . "PAI+::42'LOC+11+X'RFF+ZZZ:1'LIN+10++900109:MF'QTY+12:1:PCE'XYZ+1'UNS+S'MOA+86:1'UNT+12+1'UNZ+1+1'";
        $m = (new Edifact())->read($text)->messages[0];
        self::assertNull($m->error);
        self::assertSame('4711', $m->document->number);
        self::assertCount(1, $m->document->lines);
        self::assertCount(10, $m->segments);                                   // raw segments are all kept
    }

    public function testAlreadyTransmittedFlagIsReadAndWritten(): void
    {
        $head = "UNB+UNOC:3+S+R+261130:1015+1'UNH+1+ORDERS:D:96B:UN:ITEK35'BGM+120+4711'DTM+4:20261201:102'";
        $tail = "LIN+10++900109:MF'QTY+12:1:PCE'UNS+S'UNT+8+1'UNZ+1+1'";
        $edifact = new Edifact();

        $withReference = $edifact->read($head . "RFF+ZZZ:FAX-17'" . $tail)->messages[0]->document;
        self::assertTrue($withReference->alreadyTransmitted);
        self::assertSame('FAX-17', $withReference->alreadyTransmittedReference);

        $flagOnly = $edifact->read($head . "RFF+ZZZ'" . $tail)->messages[0]->document;
        self::assertTrue($flagOnly->alreadyTransmitted);
        self::assertNull($flagOnly->alreadyTransmittedReference);

        self::assertFalse($edifact->read($head . "RFF+AAS:020'" . $tail)->messages[0]->document->alreadyTransmitted);

        $envelope = new Envelope('S', 'R', '1');
        self::assertStringContainsString("DTM+4:20261201:102'RFF+ZZZ:FAX-17'LIN+10", $edifact->write([$withReference], Profile::itek35(), $envelope));
        self::assertStringContainsString("DTM+4:20261201:102'RFF+ZZZ'LIN+10", $edifact->write([$flagOnly], Profile::itek35(), $envelope));
    }

    public function testUnknownOrderTypeBecomesMessageError(): void
    {
        $text = "UNB+UNOC:3+S+R+261130:1015+1'UNH+1+ORDERS:D:96B:UN:ITEK35'BGM+999+4711'DTM+4:20261201:102'UNS+S'UNT+5+1'UNZ+1+1'";
        $m = (new Edifact())->read($text)->messages[0];
        self::assertNull($m->document);
        self::assertStringContainsString('999', $m->error->getMessage());
    }

    public function testWritesEveryHeaderAndLineFieldInGuideOrder(): void
    {
        $order = new Order('4711', OrderType::CallOff, Date::day(new \DateTimeImmutable('2026-12-01')),
            deliveryDates: [new DeliveryDate(Date::week(2026, 51), \Duesentrieb26\PhpEdifact\Document\DeliveryDateKind::Fixed)],
            deliveryMode: DeliveryMode::Complete, text: 'Kopftext', carrierNote: 'Avis',
            supplierProcessNumber: 'V1', projectNumber: 'O1', projectName: 'Objekt mit einem Namen, der länger als dreißig ist',
            branchNumber: '020', callOffOrderNumber: 'AB1', collectiveOrderNumber: 'S1',
            supplier: new Party('1'), buyer: new Party('2'), shipTo: new Party('3'),
            currency: 'EUR', transportMode: '3', deliveryTerms: 'DDP',
            allowances: [new AllowanceCharge(percent: '2.00')],
            lines: [new OrderLine('10', '1', specification: 'Sonderteil nach Zeichnung', variantArticleNumber: 'V_1',
                generatedText: 'Generierter Text Generierter Text Generi', features: ['FARBE' => 'RAL9016'],
                deliveryDates: [new DeliveryDate(Date::day(new \DateTimeImmutable('2026-12-08')))],
                price: new Price('1.00', PriceType::Net, '100', 'MTR'),
                supplierLineNumber: '100', callOffOrderNumber: 'AB1',
                allowances: [new AllowanceCharge(true, amount: '5.00')])],
        );
        $out = (new Edifact())->write([$order], Profile::itek35(), new Envelope('S', 'R', '1'));
        self::assertStringContainsString(
            "BGM+221+4711'DTM+4:20261201:102'DTM+17:202651:616'IMD+++VL::89'FTX+ORI+++Kopftext'FTX+DIN+++Avis'"
            . "RFF+ACE:V1'RFF+AEP:O1'RFF+AFO:Objekt mit einem Namen, der lä'RFF+AFP:nger als dreißig ist'"
            . "RFF+AAS:020'RFF+CO:AB1'RFF+ACD:S1'NAD+SU+1::9'NAD+WS+2::9'NAD+ST+3::9'CUX+2:EUR'TDT+13++3'TOD+6++DDP'"
            . "ALC+A++++RAA'PCD+3:2,00'"
            . "LIN+10'PIA+1+V_1:GA::89'IMD+++SP::89:Sonderteil nach Zeichnung'"
            . "IMD+++GAT::89:Generierter Text Generierter Text G:eneri'IMD+++M::89:FARBE:RAL9016'"
            . "QTY+12:1:PCE'DTM+2:20261208:102'PRI+NTP:1,00:::100:MTR'RFF+CO:AB1'RFF+LI:100'ALC+C++++FI'MOA+8:5,00'UNS+S'",
            Charset::toUtf8($out),
        );
    }

    public function testReaderDoesNotGuessUnknownCodes(): void
    {
        $read = static fn (string $body) => (new Edifact())->read(
            "UNB+UNOC:3+S+R+261130:1015+1'UNH+1+ORDERS:D:96B:UN:ITEK35'BGM+120+4711'DTM+4:20261201:102'"
            . $body . "UNS+S'UNT+" . (substr_count($body, "'") + 5) . "+1'UNZ+1+1'",
        )->messages[0];

        self::assertStringContainsString('XX', $read("LIN+1++K-100:XX'QTY+12:1:PCE'")->error->getMessage());
        // BP is a code of the sales report: it is read here too, though ORDERS does not write it
        self::assertSame(\Duesentrieb26\PhpEdifact\Document\ArticleNumberType::Buyer, $read("LIN+1++K-100:BP'QTY+12:1:PCE'")->document->lines[0]->articleNumberType);
        self::assertStringContainsString('1.234,56', $read("LIN+1++X:MF'QTY+12:1.234,56:PCE'")->error->getMessage());
        self::assertStringContainsString('quantity', $read("LIN+1++X:MF'")->error->getMessage());

        $ok = $read("NAD+WS+4711::91'LIN+1++X:MF'QTY+12:1:PCE'PRI+AAA:10.00'");
        self::assertNull($ok->error);
        self::assertSame(\Duesentrieb26\PhpEdifact\Document\PartyIdType::Bilateral, $ok->document->buyer->idType);
        self::assertNull($ok->document->lines[0]->price);      // unknown price qualifier: skipped, not read as gross
    }

    public function testVariantOnlyLineIsWrittenAndEmptyFeatureSkipped(): void
    {
        $order = new Order('4711', OrderType::Stock, Date::day(new \DateTimeImmutable('2026-12-01')), lines: [
            new OrderLine('9', '9', variantArticleNumber: '4711_A123', features: ['' => '', 'Farbe' => 'rot']),
        ]);
        $out = (new Edifact())->write([$order], Profile::itek35(), new Envelope('S', 'R', '1'));
        self::assertStringContainsString("LIN+9'PIA+1+4711_A123:GA::89'IMD+++M::89:Farbe:rot'QTY+12:9:PCE'", $out);
    }

    public function testOrderWithoutLinesAndOverlongFeatureIdAreProblems(): void
    {
        $day = Date::day(new \DateTimeImmutable('2026-12-01'));
        foreach ([
            new Order('4711', OrderType::Stock, $day),
            new Order('4711', OrderType::Stock, $day, lines: [new OrderLine('1', '1', articleNumber: 'A1', features: [str_repeat('K', 36) => 'v'])]),
        ] as $order) {
            try {
                (new Edifact())->write([$order], Profile::itek35(), new Envelope('S', 'R', '1'));
                self::fail('expected ValidationException');
            } catch (ValidationException $e) {
                self::assertCount(1, $e->problems, $e->getMessage());
            }
        }
    }

    public function testProjectNameIsTextNotAnIdentifier(): void
    {
        $order = new Order('4711', OrderType::Stock, Date::day(new \DateTimeImmutable('2026-12-01')),
            projectName: 'Neubau – Halle €', lines: [new OrderLine('1', '1', articleNumber: 'A1')]);
        $out = (new Edifact())->write([$order], Profile::itek35(), new Envelope('S', 'R', '1'));
        self::assertStringContainsString("RFF+AFO:Neubau - Halle EUR'", $out);
    }

    /** Guide: SG18 and SG39 (ALC) occur at most twice, IMD at most 99 times per line. */
    public function testRepetitionLimitsOfTheGuide(): void
    {
        $allowances = [new AllowanceCharge(percent: '1'), new AllowanceCharge(percent: '2'), new AllowanceCharge(percent: '3')];
        $features = [];
        for ($i = 1; $i <= 80; $i++) {
            $features["F$i"] = 'x';
        }
        $order = new Order('4711', OrderType::Stock, Date::day(new \DateTimeImmutable('2026-12-01')), allowances: $allowances, lines: [
            new OrderLine('1', '1', articleNumber: 'A1', features: $features, allowances: $allowances),
        ]);
        try {
            (new Edifact())->write([$order], Profile::itek35(), new Envelope('S', 'R', '1'));
            self::fail('expected ValidationException');
        } catch (ValidationException $e) {
            self::assertSame([
                'ITEK 3.5 allows at most 2 allowances/charges for the order',
                'line 1: ITEK 3.5 allows at most 79 features',
                'line 1: ITEK 3.5 allows at most 2 allowances/charges',
            ], $e->problems);
        }
    }
}

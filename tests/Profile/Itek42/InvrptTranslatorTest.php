<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Tests\Profile\Itek42;

use Duesentrieb26\PhpEdifact\Document\ArticleNumberType;
use Duesentrieb26\PhpEdifact\Document\Date;
use Duesentrieb26\PhpEdifact\Document\InventoryArticleKind;
use Duesentrieb26\PhpEdifact\Document\InventoryDirection;
use Duesentrieb26\PhpEdifact\Document\InventoryLine;
use Duesentrieb26\PhpEdifact\Document\InventoryLocation;
use Duesentrieb26\PhpEdifact\Document\InventoryOrder;
use Duesentrieb26\PhpEdifact\Document\InventoryQuantity;
use Duesentrieb26\PhpEdifact\Document\InventoryQuantityKind;
use Duesentrieb26\PhpEdifact\Document\InventoryReferenceType;
use Duesentrieb26\PhpEdifact\Document\InventoryReport;
use Duesentrieb26\PhpEdifact\Document\InventoryReportType;
use Duesentrieb26\PhpEdifact\Document\Party;
use Duesentrieb26\PhpEdifact\Document\PartyIdType;
use Duesentrieb26\PhpEdifact\Edifact;
use Duesentrieb26\PhpEdifact\Envelope;
use Duesentrieb26\PhpEdifact\Exception\EdifactException;
use Duesentrieb26\PhpEdifact\Exception\UnsupportedMessageException;
use Duesentrieb26\PhpEdifact\Exception\ValidationException;
use Duesentrieb26\PhpEdifact\Message;
use Duesentrieb26\PhpEdifact\Profile;
use PHPUnit\Framework\TestCase;

final class InvrptTranslatorTest extends TestCase
{
    private static function day(string $date): Date
    {
        return Date::day(new \DateTimeImmutable($date));
    }

    /** INVRPT has no UNS: the body ends before UNT. */
    private static function body(string $text): string
    {
        $from = strpos($text, 'BGM+');

        return substr($text, $from, strpos($text, 'UNT+') - $from);
    }

    private static function write(InventoryReport $report): string
    {
        return (new Edifact())->write([$report], Profile::itek42(), new Envelope('S', 'R', '1'));
    }

    /** Reads one INVRPT with the given segments between UNH and UNT. */
    private static function read(string $body): Message
    {
        return (new Edifact())->read("UNB+UNOC:3+S+R+261204:0800+1'UNH+1+INVRPT:D:96B:UN:ITEK42'" . $body
            . sprintf("UNT+%d+1'UNZ+1+1'", substr_count($body, "'") + 2))->messages[0];
    }

    private function report(): InventoryReport
    {
        return new InventoryReport('LB1', self::day('2026-12-04'), InventoryReportType::StockOnly,
            buyerProcessNumbers: ['V1', 'V2'],
            buyer: new Party('2'), supplier: new Party('1'),
            consignee: new Party('3', names: ['Lager Hof'], street: 'Ring 5', city: 'Hof', postcode: '95028', country: 'DE'),
            lines: [
                new InventoryLine('1', InventoryArticleKind::Stock, articleNumber: '900112',
                    buyerArticleNumber: 'GH-77', storageLocation: 'L01', storageBin: 'P-4-2', gtin: '4012400000031',
                    quantities: [
                        new InventoryQuantity(InventoryQuantityKind::Stock, '12.5', 'MTR'),
                        new InventoryQuantity(InventoryQuantityKind::MinimumStock, '5'),
                        new InventoryQuantity(InventoryQuantityKind::OpenOrders, '10', orders: [
                            new InventoryOrder('B1', '3', self::day('2026-11-20')), new InventoryOrder('B2')]),
                        new InventoryQuantity(InventoryQuantityKind::Sold, '4', periodFrom: self::day('2026-11-01'), periodTo: self::day('2026-11-30')),
                        new InventoryQuantity(InventoryQuantityKind::TransferOut, '2', direction: InventoryDirection::Out,
                            locations: [new InventoryLocation('4012400000048', 'Lager Nord'), new InventoryLocation('L7', 'Lager Sued', PartyIdType::Bilateral)],
                            movementDate: self::day('2026-12-01')),
                    ]),
                new InventoryLine('2', InventoryArticleKind::Project, articleNumber: '4012400000055', articleNumberType: ArticleNumberType::Gtin,
                    referenceType: InventoryReferenceType::Project, referenceNumber: 'OBJ-9', referenceLineNumber: '2'),
            ],
        );
    }

    public function testWritesAllFields(): void
    {
        $out = self::write($this->report());
        self::assertStringContainsString("UNH+1+INVRPT:D:96B:UN:ITEK42'", $out);
        self::assertStringNotContainsString('UNS', $out);
        self::assertSame(
            "BGM+33E+LB1'DTM+137:20261204:102'RFF+ACE:V1'RFF+ACE:V2'"
            . "NAD+WS+2::9'NAD+SU+1::9'NAD+DP+3::9++Lager Hof+Ring 5+Hof++95028+DE'"
            . "LIN+1+L+900112:MF'PIA+1+GH-77:BP+L01:XLO+P-4-2:XLP+4012400000031:EN'"
            . "QTY+145:12,5:MTR'QTY+97:5:PCE'"
            . "QTY+73:10:PCE'RFF+ON:B1:3'DTM+137:20261120:102'RFF+ON:B2'"
            . "QTY+153:4:PCE'DTM+90:20261101:102'DTM+91:20261130:102'"
            . "QTY+48A:2:PCE'INV+1'LOC+249+4012400000048::14:Lager Nord'LOC+249+L7::ZZZ:Lager Sued'DTM+50:20261201:102'"
            . "LIN+2+A+4012400000055:EN'RFF+CO:OBJ-9:2'",
            self::body($out),
        );
    }

    public function testWrittenReportReadsBackEqual(): void
    {
        $read = (new Edifact())->read(self::write($this->report()));
        self::assertNull($read->messages[0]->error);
        self::assertEquals($this->report(), $read->messages[0]->document);
    }

    public function testReadsGuideExampleAndSurvivesRoundTrip(): void
    {
        $edifact = new Edifact();
        $first = $edifact->read(file_get_contents(__DIR__ . '/../../fixtures/itek42/invrpt-guide.edi'));
        $m = $first->messages[0];
        self::assertNull($m->error);
        self::assertSame([], $first->warnings);
        $r = $m->document;
        self::assertInstanceOf(InventoryReport::class, $r);
        self::assertSame(InventoryReportType::Report, $r->type);
        self::assertSame(['9121', ['0123/456789']], [$r->number, $r->buyerProcessNumbers]);
        self::assertEquals(self::day('2015-04-23'), $r->date);
        self::assertSame(['4012400000000', '4012400000017', '4012400000024'], [$r->buyer->id, $r->supplier->id, $r->consignee->id]);
        self::assertSame(['Firma Fix', 'Fertig'], $r->supplier->names);
        self::assertSame('max_mustermann@muster.de', $r->buyer->contact->email);
        self::assertEquals([new InventoryLine('1', InventoryArticleKind::Stock, articleNumber: '333942',
            buyerArticleNumber: '123456', storageLocation: '1723-15-16', storageBin: '1002', gtin: '4012400000031',
            referenceType: InventoryReferenceType::Project, referenceNumber: '4711', referenceLineNumber: '1',
            quantities: [
                new InventoryQuantity(InventoryQuantityKind::MaximumStock, '5'),
                new InventoryQuantity(InventoryQuantityKind::OpenOrders, '10', orders: [new InventoryOrder('ABC123', '1', self::day('2015-04-03'))]),
                // the guide's example gives the start of the reporting period only
                new InventoryQuantity(InventoryQuantityKind::GoodsReceived, '10', periodFrom: self::day('2015-04-20')),
                // and an incoming transfer (48Z) with the direction "out" (INV+1)
                new InventoryQuantity(InventoryQuantityKind::TransferIn, '10', direction: InventoryDirection::Out,
                    locations: [new InventoryLocation('4012400000048', 'Ort')], movementDate: self::day('2015-04-23')),
            ])], $r->lines);

        $again = $edifact->read($edifact->write([$r], Profile::itek42(), $first->envelope));
        self::assertNull($again->messages[0]->error);
        self::assertEquals($r, $again->messages[0]->document);
    }

    public function testRulesOfItek42(): void
    {
        $day = self::day('2026-12-04');
        $report = static fn (mixed ...$with): InventoryReport
            => new InventoryReport('LB1', $day, ...$with + ['buyer' => new Party('2'), 'supplier' => new Party('1')]);
        $line = static fn (mixed ...$with): InventoryLine
            => new InventoryLine('1', InventoryArticleKind::Stock, ...$with + ['articleNumber' => 'A1']);
        $quantities = static fn (InventoryQuantity ...$quantities): InventoryReport => $report(lines: [$line(quantities: $quantities)]);
        $out = InventoryDirection::Out;
        $cases = [
            // number, buyer and supplier missing
            [3, new InventoryReport('', $day)],
            // buyer without id, consignee with id only, 11 process numbers
            [3, $report(buyer: new Party(names: ['Handel']), consignee: new Party('3'), buyerProcessNumbers: array_fill(0, 11, 'V'))],
            // line number not numeric, no article number
            [2, $report(lines: [new InventoryLine('A1', InventoryArticleKind::Stock)])],
            // base article number, storage location without the wholesaler's article number, reference without its line
            [3, $report(lines: [$line(articleNumberType: ArticleNumberType::Base, storageLocation: 'L01', referenceNumber: 'B7')])],
            // not a decimal number, and a movement date on a stock quantity
            [2, $quantities(new InventoryQuantity(InventoryQuantityKind::Stock, '1.234,56', movementDate: $day))],
            // 11 open orders
            [1, $quantities(new InventoryQuantity(InventoryQuantityKind::OpenOrders, '1', orders: array_fill(0, 11, new InventoryOrder('B1'))))],
            // an open order without number
            [1, $quantities(new InventoryQuantity(InventoryQuantityKind::OpenOrders, '1', orders: [new InventoryOrder('')]))],
            // goods received without any end of the reporting period
            [1, $quantities(new InventoryQuantity(InventoryQuantityKind::GoodsReceived, '1'))],
            // transfer without direction, location and movement date
            [3, $quantities(new InventoryQuantity(InventoryQuantityKind::TransferIn, '1'))],
            // 6 locations
            [1, $quantities(new InventoryQuantity(InventoryQuantityKind::TransferOut, '1', direction: $out,
                locations: array_fill(0, 6, new InventoryLocation('L1', 'Lager')), movementDate: $day))],
            // a location without id and name, and one with an id of 26 characters
            [3, $quantities(new InventoryQuantity(InventoryQuantityKind::TransferOut, '1', direction: $out,
                locations: [new InventoryLocation(), new InventoryLocation(str_repeat('9', 26), 'Lager')], movementDate: $day))],
            // 1000 quantities of one group in a line
            [1, $quantities(...array_fill(0, 1000, new InventoryQuantity(InventoryQuantityKind::Stock, '1')))],
            // more lines than SG9 can repeat
            [1, $report(lines: array_fill(0, 10000, $line()))],
        ];
        foreach ($cases as $i => [$expected, $document]) {
            try {
                self::write($document);
                self::fail("case $i: expected $expected problems");
            } catch (ValidationException $e) {
                self::assertCount($expected, $e->problems, "case $i: " . $e->getMessage());
            }
        }
    }

    private const HEAD = "BGM+35+LB1'DTM+137:20261204:102'NAD+WS+2::9'NAD+SU+1::9'";

    public function testReadsLeniently(): void
    {
        // a report without lines, and a line without quantities
        $m = self::read(self::HEAD);
        self::assertNull($m->error);
        self::assertSame([], $m->document->lines);
        self::assertEquals([new InventoryLine('1', InventoryArticleKind::Stock, articleNumber: 'A1')], self::read(self::HEAD . "LIN+1+L+A1'ZZZ+1'")->document->lines);

        // a quantity kind the guide does not know is skipped together with what belongs to it; a missing unit is PCE
        $m = self::read(self::HEAD . "LIN+1+L+A1:MF'QTY+145:7:PCE'QTY+999:3:PCE'DTM+50:20261201:102'LOC+249+X::ZZZ:Ort'INV+1'QTY+97:1'");
        self::assertNull($m->error);
        self::assertEquals([
            new InventoryQuantity(InventoryQuantityKind::Stock, '7'),
            new InventoryQuantity(InventoryQuantityKind::MinimumStock, '1'),
        ], $m->document->lines[0]->quantities);

        // stock per warehouse, the parts of the PIA in another order, GLN marked with 9 as in a NAD: nothing is lost
        $m = self::read(self::HEAD . "LIN+1+L+A1:MF'PIA+1+L01:XLO+G1:BP+X:ZZ'QTY+145:7:PCE'LOC+249+4012400000048::9:Lager Nord'LOC+7+X'");
        self::assertNull($m->error);
        self::assertEquals([new InventoryLine('1', InventoryArticleKind::Stock, articleNumber: 'A1', buyerArticleNumber: 'G1', storageLocation: 'L01',
            quantities: [new InventoryQuantity(InventoryQuantityKind::Stock, '7', locations: [new InventoryLocation('4012400000048', 'Lager Nord')])])],
            $m->document->lines);
    }

    public function testDoesNotGuess(): void
    {
        $bodies = [
            "BGM+351+LB1'DTM+137:20261204:102'",                        // not an inventory report
            "BGM+35+LB1'",                                              // no document date
            self::HEAD . "LIN+1++A1:MF'",                               // no article kind
            self::HEAD . "LIN+1+X+A1:MF'",                              // unknown article kind
            self::HEAD . "LIN+1+L+A1:XX'",                              // unknown article number type
            self::HEAD . "LIN+1+L+A1:MF'QTY+145:1.234,56:PCE'",         // not a plain number
            self::HEAD . "LIN+1+L+A1:MF'QTY+48A:1:PCE'INV+3'",          // unknown direction
        ];
        foreach ($bodies as $body) {
            $error = self::read($body)->error;
            // the translator itself refused it: not the facade for want of a translator, and not a PHP error
            self::assertInstanceOf(EdifactException::class, $error, $body);
            self::assertNotInstanceOf(UnsupportedMessageException::class, $error, $body);
        }
    }

    public function testSegmentsAreReadInTheirSection(): void
    {
        $m = self::read("BGM+35+LB1'DTM+137:20261204:102'RFF+ACE:V1'RFF+ON:X9'NAD+WS+2::9'NAD+SU+1::9'"
            // inside a line: an order and a period before any quantity belong to nothing, header segments are not the report's
            . "LIN+1+L+A1:MF'RFF+ON:B0'DTM+137:20200101:102'DTM+90:20261101:102'INV+2'RFF+ACE:V2'NAD+DP+9::9'RFF+VN:B7:2'"
            // a date belongs to the order right before it only
            . "QTY+73:5:PCE'RFF+ON:B1:1'DTM+137:20261120:102'RFF+ON'DTM+137:20261122:102'"
            . "QTY+145:1:PCE'DTM+137:20261123:102'");
        self::assertNull($m->error);
        $r = $m->document;
        self::assertSame(['V1'], $r->buyerProcessNumbers);
        self::assertEquals(self::day('2026-12-04'), $r->date);
        self::assertNull($r->consignee);
        self::assertEquals([new InventoryLine('1', InventoryArticleKind::Stock, articleNumber: 'A1', referenceNumber: 'B7', referenceLineNumber: '2',
            quantities: [
                new InventoryQuantity(InventoryQuantityKind::OpenOrders, '5', orders: [new InventoryOrder('B1', '1', self::day('2026-11-20'))]),
                new InventoryQuantity(InventoryQuantityKind::Stock, '1'),
            ])], $r->lines);
    }

    public function testRepeatedSegmentsKeepTheFirst(): void
    {
        $m = self::read("BGM+35+LB1'DTM+137:20261204:102'DTM+137:20261205:102'NAD+WS+2::9'NAD+WS+8::9'NAD+SU+1::9'"
            . "LIN+1+L+A1:MF'PIA+1+G1:BP'PIA+1+G2:BP'RFF+VN:B7:2'RFF+CO:O1:1'"
            . "QTY+73:5:PCE'RFF+ON:B1'DTM+137:20261120:102'DTM+137:20261121:102'"
            . "QTY+48A:1:PCE'INV+1'INV+2'DTM+50:20261201:102'DTM+50:20261202:102'"
            . "QTY+153:1:PCE'DTM+90:20261101:102'DTM+90:20261102:102'");
        self::assertNull($m->error);
        $r = $m->document;
        self::assertEquals(self::day('2026-12-04'), $r->date);
        self::assertSame('2', $r->buyer->id);
        self::assertEquals([new InventoryLine('1', InventoryArticleKind::Stock, articleNumber: 'A1', buyerArticleNumber: 'G1',
            referenceNumber: 'B7', referenceLineNumber: '2',
            quantities: [
                new InventoryQuantity(InventoryQuantityKind::OpenOrders, '5', orders: [new InventoryOrder('B1', date: self::day('2026-11-20'))]),
                new InventoryQuantity(InventoryQuantityKind::TransferOut, '1', direction: InventoryDirection::Out, movementDate: self::day('2026-12-01')),
                new InventoryQuantity(InventoryQuantityKind::Sold, '1', periodFrom: self::day('2026-11-01')),
            ])], $r->lines);
    }

    public function testTheHeadOfALineEndsAtItsFirstQuantity(): void
    {
        // a reference or a PIA behind a quantity is not the line's, whatever the kind of that quantity;
        // an order sent with the line's qualifier (VN) is not turned into the line's reference
        $m = self::read(self::HEAD . "LIN+1+L+A1:MF'QTY+145:7:PCE'QTY+999:3:PCE'RFF+VN:B7:2'PIA+1+G9:BP'"
            . "LIN+2+L+A2:MF'QTY+73:5:PCE'RFF+VN:S1:1'DTM+137:20261120:102'");
        self::assertNull($m->error);
        self::assertEquals([
            new InventoryLine('1', InventoryArticleKind::Stock, articleNumber: 'A1', quantities: [new InventoryQuantity(InventoryQuantityKind::Stock, '7')]),
            new InventoryLine('2', InventoryArticleKind::Stock, articleNumber: 'A2', quantities: [new InventoryQuantity(InventoryQuantityKind::OpenOrders, '5')]),
        ], $m->document->lines);
    }

    public function testNothingLeaksFromOneSectionIntoTheNext(): void
    {
        // a date inside a line is never the date of the report
        self::assertNotNull(self::read("BGM+35+LB1'NAD+WS+2::9'NAD+SU+1::9'LIN+1+L+A1:MF'DTM+137:20261204:102'")->error);

        $m = self::read(self::HEAD
            // a contact behind a line is not the last party's
            . "LIN+1+L+A1:MF'CTA++:Late'"
            // an order ends at the next RFF, at the next QTY ...
            . "QTY+73:1:PCE'RFF+ON:B1'RFF+ON'DTM+137:20261122:102'"
            . "QTY+73:1:PCE'RFF+ON:B2'QTY+145:1:PCE'DTM+137:20261123:102'"
            // ... and at the next LIN, where the quantity ends too
            . "QTY+73:1:PCE'RFF+ON:B3'"
            . "LIN+2+L+A2:MF'DTM+137:20261101:102'INV+1'LOC+249+X::14:Ort'DTM+50:20261101:102'");
        self::assertNull($m->error);
        self::assertNull($m->document->supplier->contact);
        $orders = static fn (string $number): InventoryQuantity => new InventoryQuantity(InventoryQuantityKind::OpenOrders, '1', orders: [new InventoryOrder($number)]);
        self::assertEquals([
            new InventoryLine('1', InventoryArticleKind::Stock, articleNumber: 'A1',
                quantities: [$orders('B1'), $orders('B2'), new InventoryQuantity(InventoryQuantityKind::Stock, '1'), $orders('B3')]),
            new InventoryLine('2', InventoryArticleKind::Stock, articleNumber: 'A2'),
        ], $m->document->lines);
    }

    public function testDatesAreDaysAndAPeriodDoesNotEndBeforeItStarts(): void
    {
        $report = $this->report();
        $report->date = Date::year(2026);
        $quantities = $report->lines[0]->quantities;
        $quantities[2]->orders[0]->date = Date::week(2026, 47);
        $quantities[3]->periodFrom = Date::minute(new \DateTimeImmutable('2026-12-01 08:00'));      // behind the end too, but one problem is enough
        $quantities[4]->movementDate = Date::year(2026);
        try {
            self::write($report);
            self::fail('expected 4 problems');
        } catch (ValidationException $e) {
            self::assertSame([
                'document date must be a day (Date::day)',
                'line 1: quantity 73: order date must be a day (Date::day)',
                'line 1: quantity 153: start of the reporting period must be a day (Date::day)',
                'line 1: quantity 48A: movement date must be a day (Date::day)',
            ], $e->problems);
        }
    }

    public function testAnEmptyNadDoesNotShadowAFilledOne(): void
    {
        $m = self::read("BGM+35+LB1'DTM+137:20261204:102'NAD+WS+::92'NAD+WS+2::9'NAD+WS+8::9'NAD+SU+1::9'");
        self::assertNull($m->error);
        self::assertSame('2', $m->document->buyer->id);
    }

    public function testAPeriodOfOneDayIsFineAndItsEndIsADay(): void
    {
        $report = $this->report();
        $sold = $report->lines[0]->quantities[3];
        // the same day in two time zones: as instants the end lies before the start
        $sold->periodFrom = Date::day(new \DateTimeImmutable('2026-11-30 23:00', new \DateTimeZone('America/Los_Angeles')));
        $sold->periodTo = Date::day(new \DateTimeImmutable('2026-11-30 01:00', new \DateTimeZone('Pacific/Auckland')));
        self::assertStringContainsString("DTM+90:20261130:102'DTM+91:20261130:102'", self::write($report));

        $sold->periodTo = self::day('2026-11-29');
        try {
            self::write($report);
            self::fail('expected 1 problem');
        } catch (ValidationException $e) {
            self::assertSame(['line 1: quantity 153: the reporting period ends before it starts'], $e->problems);
        }

        $sold->periodTo = Date::minute(new \DateTimeImmutable('2026-12-31 08:00'));
        try {
            self::write($report);
            self::fail('expected 1 problem');
        } catch (ValidationException $e) {
            self::assertSame(['line 1: quantity 153: end of the reporting period must be a day (Date::day)'], $e->problems);
        }
    }
}

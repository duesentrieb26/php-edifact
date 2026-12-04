<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Tests\Profile\Itek42;

use Duesentrieb26\PhpEdifact\Document\ArticleNumberType;
use Duesentrieb26\PhpEdifact\Document\Contact;
use Duesentrieb26\PhpEdifact\Document\Date;
use Duesentrieb26\PhpEdifact\Document\Party;
use Duesentrieb26\PhpEdifact\Document\PartyIdType;
use Duesentrieb26\PhpEdifact\Document\Sale;
use Duesentrieb26\PhpEdifact\Document\SalesLine;
use Duesentrieb26\PhpEdifact\Document\SalesLocation;
use Duesentrieb26\PhpEdifact\Document\SalesReport;
use Duesentrieb26\PhpEdifact\Document\SalesReportFunction;
use Duesentrieb26\PhpEdifact\Document\SalesReportType;
use Duesentrieb26\PhpEdifact\Edifact;
use Duesentrieb26\PhpEdifact\Envelope;
use Duesentrieb26\PhpEdifact\Exception\EdifactException;
use Duesentrieb26\PhpEdifact\Exception\UnsupportedMessageException;
use Duesentrieb26\PhpEdifact\Exception\ValidationException;
use Duesentrieb26\PhpEdifact\Message;
use Duesentrieb26\PhpEdifact\Profile;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

final class SlsrptTranslatorTest extends TestCase
{
    private static function day(string $date): Date
    {
        return Date::day(new \DateTimeImmutable($date));
    }

    /** From BGM to before UNT: with UNS and the totals. */
    private static function body(string $text): string
    {
        $from = strpos($text, 'BGM+');

        return substr($text, $from, strpos($text, 'UNT+') - $from);
    }

    private static function write(SalesReport $report): string
    {
        return (new Edifact())->write([$report], Profile::itek42(), new Envelope('S', 'R', '1'));
    }

    /** Reads one SLSRPT with the given segments between UNH and UNT. */
    private static function read(string $body): Message
    {
        return (new Edifact())->read("UNB+UNOC:3+S+R+261204:0800+1'UNH+1+SLSRPT:D:07B:UN:ITEK42'" . $body
            . sprintf("UNT+%d+1'UNZ+1+1'", substr_count($body, "'") + 2))->messages[0];
    }

    private function report(): SalesReport
    {
        return new SalesReport('VB1', self::day('2026-12-04'), 'Verkaeufe November', SalesReportType::ArticleSets, SalesReportFunction::Replacement,
            periodFrom: self::day('2026-11-01'), periodTo: self::day('2026-11-30'),
            supplier: new Party('1'), buyer: new Party('2'),
            locations: [
                new SalesLocation('4012400000048', 'Filiale Nord', lines: [
                    new SalesLine('1', articleNumber: '900112', buyerArticleNumber: 'GH-77', gtin: '4012400000031',
                        batchNumbers: ['C1'], serialNumbers: ['S1', 'S2', 'S3', 'S4', 'S5'],
                        productGroup: 'WG-12', revenue: '1234.5', salesVolume: '7',
                        sales: [
                            new Sale('5', 'MTR',
                                customer: new Party('4012400000055', names: ['Bad und Heizung'], street: 'Ring 5', city: 'Hof', postcode: '95028', country: 'DE'),
                                deliveryNoteDate: self::day('2026-11-17'), invoiceDate: self::day('2026-11-18'),
                                deliveryNoteNumber: 'LS1', invoiceNumber: 'R1'),
                            new Sale('2', quoteNumber: 'A1', supplierProcessNumber: 'V1'),
                        ]),
                    new SalesLine('2', articleNumber: 'GH-78', articleNumberType: ArticleNumberType::Buyer),
                ]),
                new SalesLocation('F2', idType: PartyIdType::Bilateral, lines: [
                    new SalesLine('3', articleNumber: 'WG-12', articleNumberType: ArticleNumberType::ProductGroup, sales: [new Sale('1.5')]),
                ]),
            ],
            totalRevenue: '1234.5', totalSalesVolume: '8.5',
        );
    }

    public function testWritesAllFields(): void
    {
        $out = self::write($this->report());
        self::assertStringContainsString("UNH+1+SLSRPT:D:07B:UN:ITEK42'", $out);
        self::assertSame(
            "BGM+73A:::Verkaeufe November+VB1+5'DTM+137:20261204:102'DTM+90:20261101:102'DTM+91:20261130:102'"
            . "NAD+SU+1::9'NAD+WS+2::9'"
            . "LOC+162+4012400000048::9:Filiale Nord'"
            . "LIN+1++900112:MF'PIA+1+GH-77:BP+4012400000031:EN'PIA+1+C1:NB+S1:SN+S2:SN+S3:SN+S4:SN'PIA+1+S5:SN'PIA+1+WG-12:CG'"
            . "MOA+38:1234,5'MOA+121:7'"
            . "QTY+153:5:MTR'NAD+BY+4012400000055++Bad und Heizung+Ring 5+Hof++95028+DE'"
            . "DTM+22:20261117:102'DTM+149:20261118:102'RFF+AAJ:LS1'RFF+AFL:R1'"
            . "QTY+153:2:PCE'RFF+AAG:A1'RFF+ACE:V1'"
            . "LIN+2++GH-78:BP'"
            . "LOC+162+F2::ZZZ'LIN+3++WG-12:SG'QTY+153:1,5:PCE'"
            . "UNS+S'MOA+39:1234,5'MOA+122:8,5'",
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
        $first = $edifact->read(file_get_contents(__DIR__ . '/../../fixtures/itek42/slsrpt-guide.edi'));
        $m = $first->messages[0];
        self::assertNull($m->error);
        self::assertSame([], $first->warnings);
        $r = $m->document;
        self::assertInstanceOf(SalesReport::class, $r);
        self::assertSame([SalesReportType::ArticleSets, SalesReportFunction::Addition], [$r->type, $r->function]);
        self::assertSame(['1', 'Bezeichnung des Verkaufsberichts'], [$r->number, $r->name]);
        self::assertEquals([self::day('2014-10-15'), self::day('2014-10-01'), null], [$r->date, $r->periodFrom, $r->periodTo]);
        self::assertSame(['4012400000000', '4012400000000'], [$r->supplier->id, $r->buyer->id]);
        self::assertSame(['Max', 'Maximilian', 'Mustermann'], $r->supplier->names);
        self::assertSame('max_mustermann@e_mail.de', $r->buyer->contact->email);
        self::assertEquals([new SalesLocation('Musterstadt', 'Musterstadt', PartyIdType::Bilateral, lines: [
            new SalesLine('1', articleNumber: '1', buyerArticleNumber: '1', gtin: '4012400000000',
                batchNumbers: ['1', '1', '1', '1', '1'], productGroup: '1', revenue: '9',
                sales: [new Sale('1', 'CMK',
                    customer: new Party('4012400000000', names: ['Max', 'Maximilian', 'Mustermann'], street: 'Musterstr. 16', city: 'Musterstadt', postcode: '12345', country: 'DE'),
                    deliveryNoteDate: self::day('2014-10-15'), deliveryNoteNumber: '1')]),
        ])], $r->locations);
        self::assertSame(['9', null], [$r->totalRevenue, $r->totalSalesVolume]);

        $again = $edifact->read($edifact->write([$r], Profile::itek42(), $first->envelope));
        self::assertNull($again->messages[0]->error);
        self::assertEquals($r, $again->messages[0]->document);
    }

    public function testRulesOfItek42(): void
    {
        $day = self::day('2026-12-04');
        $report = static fn (mixed ...$with): SalesReport
            => new SalesReport('VB1', $day, 'Verkaeufe', ...$with + ['supplier' => new Party('1'), 'buyer' => new Party('2')]);
        $line = static fn (mixed ...$with): SalesLine => new SalesLine('1', ...$with + ['articleNumber' => 'A1']);
        $lines = static fn (SalesLine ...$lines): SalesReport => $report(locations: [new SalesLocation('F1', lines: $lines)]);
        $sales = static fn (Sale ...$sales): SalesReport => $lines($line(sales: $sales));
        $cases = [
            // number, name, supplier and buyer missing
            [4, new SalesReport('', $day, '')],
            // supplier without id, no buyer
            [2, $report(supplier: new Party(names: ['Werk']), buyer: null)],
            // totals that are no decimal numbers
            [2, $report(totalRevenue: 'x', totalSalesVolume: '1,5')],
            // a location without id, and one with an id of 36 characters
            [2, $report(locations: [new SalesLocation(), new SalesLocation(str_repeat('9', 36))])],
            // a line without number and article number
            [2, $lines(new SalesLine(''))],
            // base article number, GTIN and serial number of 36 characters
            [3, $lines($line(articleNumberType: ArticleNumberType::Base, gtin: str_repeat('9', 36), serialNumbers: [str_repeat('9', 36)]))],
            // revenue and sales volume that are no decimal numbers
            [2, $lines($line(revenue: '1.234,56', salesVolume: 'x'))],
            // quantity not a number, three references
            [2, $sales(new Sale('abc', quoteNumber: 'A', deliveryNoteNumber: 'L', invoiceNumber: 'R'))],
            // a customer with a contact, a reference of 71 characters
            [2, $sales(new Sale('1', customer: new Party('K1', contact: new Contact('Frau Muster')), invoiceNumber: str_repeat('9', 71)))],
            // a unit of 9 characters, a customer with neither id nor name
            [2, $sales(new Sale('1', 'KILOGRAMM', customer: new Party(city: 'Hof')))],
            // 1000 sales in a line
            [1, $sales(...array_fill(0, 1000, new Sale('1')))],
            // more lines than a location can carry, more locations than the report can carry
            [1, $report(locations: [new SalesLocation('F1', lines: array_fill(0, 200001, $line()))])],
            [1, $report(locations: array_fill(0, 200001, new SalesLocation('F1')))],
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

    private const HEAD = "BGM+73E:::Verkaeufe+VB1+9'DTM+137:20261204:102'NAD+SU+1::9'NAD+WS+2::9'";

    public function testReadsLeniently(): void
    {
        // a report without locations and without UNS; no function is the original
        $m = self::read("BGM+73E:::Verkaeufe+VB1'DTM+137:20261204:102'");
        self::assertNull($m->error);
        self::assertSame([SalesReportFunction::Original, [], null], [$m->document->function, $m->document->locations, $m->document->totalRevenue]);

        // a location without lines, a line without sales, no id type, no article number type, a bare UNS
        self::assertEquals(
            [new SalesLocation('F1', lines: [new SalesLine('1', articleNumber: 'A1')]), new SalesLocation('4012400000048', 'Filiale'), new SalesLocation('F3', idType: PartyIdType::Bilateral)],
            self::read(self::HEAD . "LOC+162+F1'LIN+1++A1'ZZZ+1'LOC+162+4012400000048::14:Filiale'LOC+162+F3::ZZZ'UNS'")->document->locations,
        );

        // a quantity that is no sale is skipped together with what belongs to it; a missing unit is PCE; all four references are taken
        $m = self::read(self::HEAD . "LOC+162+F1::9'LIN+1++A1:MF'QTY+153:7'QTY+12:3:PCE'NAD+BY+K9'DTM+22:20261117:102'RFF+AAJ:LS9'"
            . "QTY+153:1:PCE'RFF+AFL:R1'RFF+AAG:A1'RFF+ACE:V1'RFF+AAJ:LS1'RFF+ZZZ:X'RFF+AAG'");
        self::assertNull($m->error);
        self::assertEquals(
            [new Sale('7'), new Sale('1', quoteNumber: 'A1', deliveryNoteNumber: 'LS1', supplierProcessNumber: 'V1', invoiceNumber: 'R1')],
            $m->document->locations[0]->lines[0]->sales,
        );

        // the parts of the three PIAs in any order and mixed
        $m = self::read(self::HEAD . "LOC+162+F1::9'LIN+1++A1:MF'PIA+1+4012400000031:EN+S1:SN+WG1:CG'PIA+1+C1:NB+G1:BP+X:ZZ'");
        self::assertNull($m->error);
        self::assertEquals(
            [new SalesLine('1', articleNumber: 'A1', buyerArticleNumber: 'G1', gtin: '4012400000031', batchNumbers: ['C1'], serialNumbers: ['S1'], productGroup: 'WG1')],
            $m->document->locations[0]->lines,
        );
    }

    public function testDoesNotGuess(): void
    {
        $line = self::HEAD . "LOC+162+F1::9'LIN+1++A1:MF'";
        $bodies = [
            "BGM+35:::Verkaeufe+VB1+9'DTM+137:20261204:102'",       // not a sales report
            "BGM+73E:::Verkaeufe+VB1+7'DTM+137:20261204:102'",      // unknown function
            "BGM+73E:::Verkaeufe+VB1+9'",                           // no document date
            "DTM+137:20261204:102'",                                // no BGM
            self::HEAD . "DTM+91:20261131:102'",                    // a day that does not exist
            self::HEAD . "LOC+162+F1::9'LIN+1++A1:XX'",             // unknown article number type
            $line . "MOA+38:1.234,56'",                             // not a plain number
            $line . "QTY+153:abc:PCE'",
            $line . "QTY+153:1:PCE'DTM+22:2026:999'",               // unknown date format
            self::HEAD . "UNS+S'MOA+39:x'",
        ];
        foreach ($bodies as $body) {
            $error = self::read($body)->error;
            self::assertInstanceOf(EdifactException::class, $error, $body);
            // the translator itself refused it, not the facade for want of a translator
            self::assertNotInstanceOf(UnsupportedMessageException::class, $error, $body);
        }
    }

    public function testSegmentsAreReadInTheirSection(): void
    {
        $m = self::read("BGM+73E:::Verkaeufe+VB1+9'DTM+137:20261204:102'DTM+90:20261101:102'NAD+SU+1::9'"
            // header: what belongs to a line, a sale or the summary is nothing here
            . "NAD+BY+K0'DTM+22:20260101:102'RFF+AAJ:LS0'MOA+38:1'MOA+39:1'PIA+1+G0:BP'QTY+153:9:PCE'"
            // in a location, before any line: header segments are not the report's, and a sale needs a line
            . "LOC+162+F1::9'DTM+91:20261130:102'NAD+WS+8::9'QTY+153:9:PCE'RFF+AAJ:LS0'"
            // in the head of a line: there is no sale yet, and a total is not the line's
            . "LIN+1++A1:MF'DTM+22:20260101:102'RFF+AAJ:LS0'NAD+BY+K0'MOA+39:5'"
            // behind the first sale the head of the line is over
            . "QTY+153:1:PCE'PIA+1+G1:BP+C1:NB'MOA+38:5'MOA+121:5'"
            // behind UNS only the totals are read
            . "UNS+S'MOA+38:7'MOA+122:3'NAD+BY+K9'RFF+AFL:R9'DTM+149:20261231:102'LIN+2++A2:MF'QTY+153:4:PCE'LOC+162+F9::9'");
        self::assertNull($m->error);
        $r = $m->document;
        self::assertEquals([self::day('2026-12-04'), self::day('2026-11-01'), null], [$r->date, $r->periodFrom, $r->periodTo]);
        self::assertSame('1', $r->supplier->id);
        self::assertNull($r->buyer);
        self::assertEquals([new SalesLocation('F1', lines: [new SalesLine('1', articleNumber: 'A1', sales: [new Sale('1')])])], $r->locations);
        self::assertSame([null, '3'], [$r->totalRevenue, $r->totalSalesVolume]);
    }

    public function testNothingLeaksFromOneSectionIntoTheNext(): void
    {
        $m = self::read(self::HEAD
            // the party a contact belongs to ends with the next segment
            . "LOC+162+F1::9'CTA++:Niemand'"
            // a sale ends at a QTY that is no sale ...
            . "LIN+1++A1:MF'QTY+153:1:PCE'NAD+BY+K1'QTY+12:1:PCE'RFF+AAJ:LS1'CTA++:Niemand'QTY+153:9:PCE'"
            // ... at the next LIN ...
            . "LIN+2++A2:MF'RFF+AAJ:LS2'DTM+22:20261117:102'QTY+153:2:PCE'"
            // ... and at the next LOC, which ends the line too
            . "LOC+162+F2::9'RFF+AAJ:LS3'PIA+1+G3:BP'MOA+38:3'QTY+153:3:PCE'"
            // a LOC of another kind ends the location: line 3 is not F2's
            . "LOC+7+X'LIN+3++A3:MF'"
            // a LOC ends the head of the line before it
            . "LOC+162+F3::9'PIA+1+G5:BP'MOA+38:5'"
            // behind UNS nothing belongs to the last sale or line
            . "LIN+4++A4:MF'QTY+153:4:PCE'UNS+S'RFF+AAJ:LS4'PIA+1+G4:BP'MOA+38:4'");
        self::assertNull($m->error);
        $r = $m->document;
        self::assertNull($r->buyer->contact);
        self::assertEquals([
            new SalesLocation('F1', lines: [
                new SalesLine('1', articleNumber: 'A1', sales: [new Sale('1', customer: new Party('K1')), new Sale('9')]),
                new SalesLine('2', articleNumber: 'A2', sales: [new Sale('2')]),
            ]),
            new SalesLocation('F2'),
            new SalesLocation(lines: [new SalesLine('3', articleNumber: 'A3')]),
            new SalesLocation('F3', lines: [new SalesLine('4', articleNumber: 'A4', sales: [new Sale('4')])]),
        ], $r->locations);
        self::assertNull($r->totalRevenue);
    }

    public function testLinesWithoutASalesLocationAreKept(): void
    {
        // no LOC at all: the guide says the sales location is the wholesaler in any case
        // and the first LIN ends the header as a LOC would
        $m = self::read(self::HEAD . "LIN+1++A1:MF'DTM+91:20261130:102'QTY+153:1:PCE'NAD+BY+K1'DTM+22:20261117:102'LIN+2++A2:MF'");
        self::assertNull($m->error);
        self::assertEquals(
            [new SalesLocation(lines: [
                new SalesLine('1', articleNumber: 'A1', sales: [new Sale('1', customer: new Party('K1'), deliveryNoteDate: self::day('2026-11-17'))]),
                new SalesLine('2', articleNumber: 'A2'),
            ])],
            $m->document->locations,
        );
        self::assertNull($m->document->periodTo);
        // writing it again needs the id of the location
        try {
            self::write($m->document);
            self::fail('expected 1 problem');
        } catch (ValidationException $e) {
            self::assertCount(1, $e->problems, $e->getMessage());
        }
    }

    public function testRepeatedSegmentsKeepTheFirst(): void
    {
        $m = self::read("BGM+73E:::Verkaeufe+VB1+9'BGM+73A:::Andere+VB2+5'DTM+137:20261204:102'DTM+137:20261205:102'"
            . "DTM+90:20261101:102'DTM+90:20261102:102'NAD+SU+1::9'NAD+SU+7::9'NAD+WS+2::9'"
            . "LOC+162+F1::9'LIN+1++A1:MF'PIA+1+G1:BP+G2:BP'PIA+1+WG1:CG'PIA+1+WG2:CG+4012400000031:EN+4012400000048:EN'"
            . "MOA+38:5'MOA+38:6'MOA+121:1'MOA+121:2'"
            . "QTY+153:1:PCE'NAD+BY+K1'NAD+BY+K2'DTM+22:20261117:102'DTM+22:20261118:102'DTM+149:20261119:102'DTM+149:20261120:102'"
            . "RFF+AAJ:LS1'RFF+AAJ:LS2'"
            . "UNS+S'MOA+39:5'MOA+39:6'MOA+122:1'MOA+122:2'");
        self::assertNull($m->error);
        $r = $m->document;
        self::assertSame([SalesReportType::Report, 'Verkaeufe', 'VB1', SalesReportFunction::Original], [$r->type, $r->name, $r->number, $r->function]);
        self::assertEquals([self::day('2026-12-04'), self::day('2026-11-01')], [$r->date, $r->periodFrom]);
        self::assertSame('1', $r->supplier->id);
        self::assertEquals([new SalesLocation('F1', lines: [
            new SalesLine('1', articleNumber: 'A1', buyerArticleNumber: 'G1', gtin: '4012400000031', productGroup: 'WG1', revenue: '5', salesVolume: '1',
                sales: [new Sale('1', customer: new Party('K1'), deliveryNoteDate: self::day('2026-11-17'), invoiceDate: self::day('2026-11-19'), deliveryNoteNumber: 'LS1')]),
        ])], $r->locations);
        self::assertSame(['5', '1'], [$r->totalRevenue, $r->totalSalesVolume]);
    }

    public function testTheCustomerOfASaleCarriesNoIdTypeAndNoContact(): void
    {
        $report = new SalesReport('VB1', self::day('2026-12-04'), 'Verkaeufe', supplier: new Party('1'), buyer: new Party('2'),
            locations: [new SalesLocation('F1', lines: [new SalesLine('1', articleNumber: 'A1', sales: [
                new Sale('1', customer: new Party('K-77', PartyIdType::Bilateral, names: ['Bad und Heizung'])),
                new Sale('2', customer: new Party(names: ['Laufkunde'])),
            ])])]);
        self::assertStringContainsString("QTY+153:1:PCE'NAD+BY+K-77++Bad und Heizung'QTY+153:2:PCE'NAD+BY+++Laufkunde'UNS+S'", self::write($report));

        // a partner that sends the id type and a contact anyway: both are taken; a party of another role is not the customer
        $m = self::read(self::HEAD . "LOC+162+F1::9'LIN+1++A1:MF'QTY+153:1:PCE'NAD+DP+X9'NAD+BY+K-77::ZZZ++Bad und Heizung'CTA++:Frau Muster'");
        self::assertNull($m->error);
        self::assertEquals(
            new Party('K-77', PartyIdType::Bilateral, names: ['Bad und Heizung'], contact: new Contact('Frau Muster')),
            $m->document->locations[0]->lines[0]->sales[0]->customer,
        );
    }

    public function testProblemsNameTheirLocationLineAndSale(): void
    {
        $report = new SalesReport('VB1', self::day('2026-12-04'), 'Verkaeufe', supplier: new Party('1'), buyer: new Party('2'),
            locations: [new SalesLocation('F1'), new SalesLocation(lines: [
                new SalesLine('7', sales: [new Sale('1'), new Sale('x', customer: new Party(city: 'Hof'))]),
            ])]);
        try {
            self::write($report);
            self::fail('expected 4 problems');
        } catch (ValidationException $e) {
            self::assertSame([
                'location 2: id is required',
                'location 2: line 7: article number is required',
                'location 2: line 7: sale 2: quantity "x" is not a decimal number like 12.50',
                'location 2: line 7: sale 2: party BY needs an id or a name',
            ], $e->problems);
        }
    }

    public function testListsMayHaveAnyKeys(): void
    {
        // e.g. sales grouped by branch: the keys are not the positions
        $report = $this->report();
        $report->locations = ['north' => $report->locations[0], 'south' => $report->locations[1]];
        $report->locations['north']->lines = [10 => $report->locations['north']->lines[0], 20 => $report->locations['north']->lines[1]];
        $report->locations['north']->lines[10]->sales = array_combine(['a', 'b'], $report->locations['north']->lines[10]->sales);
        self::assertSame(self::body(self::write($this->report())), self::body(self::write($report)));

        $report->locations = [5 => new SalesLocation(lines: [3 => new SalesLine('1', articleNumber: 'A1', sales: [8 => new Sale('x')])])];
        try {
            self::write($report);
            self::fail('expected 2 problems');
        } catch (ValidationException $e) {
            self::assertSame(['location 1: id is required', 'location 1: line 1: sale 1: quantity "x" is not a decimal number like 12.50'], $e->problems);
        }
    }

    public function testDatesHaveThePrecisionOfTheGuide(): void
    {
        $report = $this->report();
        $report->date = Date::year(2026);
        $report->periodFrom = Date::minute(new \DateTimeImmutable('2026-12-01 08:00'));     // behind the end too, but one problem is enough
        $sale = $report->locations[0]->lines[0]->sales[0];
        $sale->deliveryNoteDate = Date::week(2026, 47);
        $sale->invoiceDate = Date::minute(new \DateTimeImmutable('2026-11-18 10:00'));      // a minute is fine here
        try {
            self::write($report);
            self::fail('expected 3 problems');
        } catch (ValidationException $e) {
            self::assertSame([
                'document date must be a day (Date::day)',
                'start of the reporting period must be a day (Date::day)',
                'location 1: line 1: sale 1: delivery note date must be a day or a minute (Date::day, Date::minute)',
            ], $e->problems);
        }
    }

    public function testLimitsOfTheGuide(): void
    {
        $day = self::day('2026-12-04');
        $nines = static fn (int $length): string => str_repeat('9', $length);
        // everything at its limit is written: texts are cut, identifiers go out in full
        $out = self::write(new SalesReport($nines(35), $day, str_repeat('N', 40), supplier: new Party('1'), buyer: new Party('2'), locations: [
            new SalesLocation($nines(35), str_repeat('O', 300), lines: [
                new SalesLine('123456', articleNumber: $nines(35), buyerArticleNumber: $nines(35), gtin: $nines(35),
                    serialNumbers: array_fill(0, 49990, 'S'), productGroup: $nines(35),
                    sales: array_fill(0, 999, new Sale('1', '12345678', invoiceNumber: $nines(70)))),
            ]),
        ]));
        self::assertStringContainsString('BGM+73E:::' . str_repeat('N', 35) . '+' . $nines(35) . "+9'", $out);
        self::assertStringContainsString('LOC+162+' . $nines(35) . '::9:' . str_repeat('O', 256) . "'LIN+123456++" . $nines(35) . ":MF'", $out);
        self::assertSame(9998, substr_count($out, "PIA+1+S:SN+S:SN+S:SN+S:SN+S:SN'"));
        self::assertSame(999, substr_count($out, "QTY+153:1:12345678'RFF+AFL:" . $nines(70) . "'"));

        // one more of each is a problem
        $report = static fn (SalesLine $line): SalesReport
            => new SalesReport('VB1', $day, 'Verkaeufe', supplier: new Party('1'), buyer: new Party('2'), locations: [new SalesLocation('F1', lines: [$line])]);
        $over = [
            'report number' => new SalesReport($nines(36), $day, 'Verkaeufe', supplier: new Party('1'), buyer: new Party('2')),
            'line number' => $report(new SalesLine('1234567', articleNumber: 'A1')),
            'article number' => $report(new SalesLine('1', articleNumber: $nines(36))),
            "wholesaler's article number" => $report(new SalesLine('1', articleNumber: 'A1', buyerArticleNumber: $nines(36))),
            'product group' => $report(new SalesLine('1', articleNumber: 'A1', productGroup: $nines(36))),
            'serial numbers' => $report(new SalesLine('1', articleNumber: 'A1', serialNumbers: array_fill(0, 49991, 'S'))),
        ];
        foreach ($over as $what => $document) {
            try {
                self::write($document);
                self::fail("$what: expected 1 problem");
            } catch (ValidationException $e) {
                self::assertCount(1, $e->problems, "$what: " . $e->getMessage());
            }
        }
    }

    public function testEmptyValuesAreNotSetAndDoNotShadow(): void
    {
        $m = self::read("BGM+73E:::Verkaeufe+VB1+9'DTM+137:20261204:102'NAD+SU+::92'NAD+SU+1::9'"
            . "LOC+162'LIN+1'QTY+153:1:PCE'NAD+BY'NAD+BY+K1'RFF+AAJ'RFF+AAJ:LS1'"
            // UNS+D is not the separator before the summary
            . "UNS+D'LIN+2++A2'UNS+S'MOA+39:5'");
        self::assertNull($m->error);
        $r = $m->document;
        self::assertSame('1', $r->supplier->id);
        $location = $r->locations[0];
        self::assertNull($location->id);
        self::assertNull($location->name);
        self::assertNull($location->lines[0]->articleNumber);
        self::assertSame(['K1', 'LS1'], [$location->lines[0]->sales[0]->customer->id, $location->lines[0]->sales[0]->deliveryNoteNumber]);
        self::assertSame(['1', '2'], array_column($location->lines, 'number'));
        self::assertSame('5', $r->totalRevenue);
    }

    public function testAPeriodOfOneDayIsFineAndItsEndIsADay(): void
    {
        $report = $this->report();
        // the same day in two time zones: as instants the end lies before the start
        $report->periodFrom = Date::day(new \DateTimeImmutable('2026-11-30 23:00', new \DateTimeZone('America/Los_Angeles')));
        $report->periodTo = Date::day(new \DateTimeImmutable('2026-11-30 01:00', new \DateTimeZone('Pacific/Auckland')));
        self::assertStringContainsString("DTM+90:20261130:102'DTM+91:20261130:102'", self::write($report));

        $report->periodTo = self::day('2026-11-29');
        try {
            self::write($report);
            self::fail('expected 1 problem');
        } catch (ValidationException $e) {
            self::assertSame(['the reporting period ends before it starts'], $e->problems);
        }

        $report->periodTo = Date::minute(new \DateTimeImmutable('2026-12-31 08:00'));
        $report->locations[0]->lines[0]->sales[0]->invoiceDate = Date::week(2026, 47);
        try {
            self::write($report);
            self::fail('expected 2 problems');
        } catch (ValidationException $e) {
            self::assertSame([
                'end of the reporting period must be a day (Date::day)',
                'location 1: line 1: sale 1: invoice date must be a day or a minute (Date::day, Date::minute)',
            ], $e->problems);
        }
    }

    public function testABareUnsStartsTheSummaryAndAContactOnlyPartyIsKept(): void
    {
        $m = self::read("BGM+73E:::Verkaeufe+VB1+9'DTM+137:20261204:102'NAD+SU'CTA+IC+:Max'NAD+SU+1::9'"
            . "LOC+162+F1::9'LIN+1++A1:MF'QTY+153:1:PCE'UNS'RFF+AAJ:LS9'MOA+39:5'");
        self::assertNull($m->error);
        $r = $m->document;
        self::assertSame([null, 'Max'], [$r->supplier->id, $r->supplier->contact->name]);
        self::assertNull($r->locations[0]->lines[0]->sales[0]->deliveryNoteNumber);
        self::assertSame('5', $r->totalRevenue);
    }

    /** The largest report the lib writes: 200000 locations, 200000 lines in a location. Needs about 420 MB: `composer test:memory`. */
    #[Group('memory')]
    public function testTheLimitOfLocationsAndLinesIsStillWritten(): void
    {
        $before = ini_get('memory_limit');
        if (ini_set('memory_limit', '1G') === false) {
            self::markTestSkipped('needs a memory limit of 1G');
        }
        try {
            $report = static fn (array $locations): SalesReport
                => new SalesReport('VB1', self::day('2026-12-04'), 'Verkaeufe', supplier: new Party('1'), buyer: new Party('2'), locations: $locations);
            self::assertSame(200000, substr_count(self::write($report(array_fill(0, 200000, new SalesLocation('F1')))), "'LOC+162+"));
            $lines = array_fill(0, 200000, new SalesLine('1', articleNumber: 'A1'));
            self::assertSame(200000, substr_count(self::write($report([new SalesLocation('F1', lines: $lines)])), "'LIN+"));
        } finally {
            unset($lines);
            gc_collect_cycles();
            gc_mem_caches();
            ini_set('memory_limit', $before);
        }
    }
}

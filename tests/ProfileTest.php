<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Tests;

use Duesentrieb26\PhpEdifact\Document\ArticleNumberType;
use Duesentrieb26\PhpEdifact\Document\CashDiscount;
use Duesentrieb26\PhpEdifact\Document\Date;
use Duesentrieb26\PhpEdifact\Document\DeliveryDate;
use Duesentrieb26\PhpEdifact\Document\DeliveryDateKind;
use Duesentrieb26\PhpEdifact\Document\DespatchAdvice;
use Duesentrieb26\PhpEdifact\Document\DespatchLine;
use Duesentrieb26\PhpEdifact\Document\InventoryArticleKind;
use Duesentrieb26\PhpEdifact\Document\InventoryLine;
use Duesentrieb26\PhpEdifact\Document\InventoryReport;
use Duesentrieb26\PhpEdifact\Document\Invoice;
use Duesentrieb26\PhpEdifact\Document\InvoiceLine;
use Duesentrieb26\PhpEdifact\Document\Order;
use Duesentrieb26\PhpEdifact\Document\OrderLine;
use Duesentrieb26\PhpEdifact\Document\OrderResponse;
use Duesentrieb26\PhpEdifact\Document\OrderResponseLine;
use Duesentrieb26\PhpEdifact\Document\OrderType;
use Duesentrieb26\PhpEdifact\Document\Package;
use Duesentrieb26\PhpEdifact\Document\Party;
use Duesentrieb26\PhpEdifact\Document\QuantityVariance;
use Duesentrieb26\PhpEdifact\Document\ReturnInstruction;
use Duesentrieb26\PhpEdifact\Document\ReturnInstructionLine;
use Duesentrieb26\PhpEdifact\Document\ReturnRequest;
use Duesentrieb26\PhpEdifact\Document\ReturnRequestLine;
use Duesentrieb26\PhpEdifact\Document\ScheduledDelivery;
use Duesentrieb26\PhpEdifact\Document\VarianceReason;
use Duesentrieb26\PhpEdifact\Edifact;
use Duesentrieb26\PhpEdifact\Envelope;
use Duesentrieb26\PhpEdifact\Exception\ValidationException;
use Duesentrieb26\PhpEdifact\Profile;
use Duesentrieb26\PhpEdifact\Tests\Support\Note;
use Duesentrieb26\PhpEdifact\Tests\Support\NoteTranslator;
use PHPUnit\Framework\TestCase;

final class ProfileTest extends TestCase
{
    public function testWithAddsATranslatorWithoutTouchingTheOriginal(): void
    {
        $empty = new Profile('TEST01');
        $full = $empty->with(new NoteTranslator());
        self::assertNull($empty->translator('TESTMS'));
        self::assertInstanceOf(NoteTranslator::class, $full->translator('TESTMS'));
        self::assertInstanceOf(NoteTranslator::class, $full->translatorFor(new Note('x')));
        self::assertNull($full->translatorFor(new \stdClass()));
    }

    public function testBuiltInProfilesCarryTheirCodes(): void
    {
        self::assertSame('ITEK35', Profile::itek35()->code);
        self::assertSame('ITEK42', Profile::itek42()->code);
        self::assertTrue(Profile::itek35()->accepts('ITEK35'));
        self::assertFalse(Profile::itek35()->accepts('ITEK42'));
    }

    public function testEveryTypeButSlsrptRejectsItsArticleNumberTypes(): void
    {
        $day = Date::day(new \DateTimeImmutable('2026-12-04'));
        $problems = static function (object $document, Profile $profile): array {
            try {
                (new Edifact())->write([$document], $profile, new Envelope('S', 'R', '1'));

                return [];
            } catch (ValidationException $e) {
                return $e->problems;
            }
        };
        $order = static fn (ArticleNumberType $type): Order => new Order('B1', OrderType::Stock, $day, buyer: new Party('1'),
            lines: [new OrderLine('1', '1', articleNumber: 'A1', articleNumberType: $type)]);
        $invoice = static fn (ArticleNumberType $type): Invoice => new Invoice('R1', $day,
            lines: [new InvoiceLine('1', '1', articleNumber: 'A1', articleNumberType: $type, specification: 'Artikel')]);
        $ba = 'line 1: base article numbers (BA) exist only in ORDERS of ITEK 4.2';
        $bp = 'line 1: article number type BP exists only in SLSRPT of ITEK 4.2';
        $sg = 'line 1: article number type SG exists only in SLSRPT of ITEK 4.2';

        // the three translators that wrote the type unchecked
        self::assertContains($bp, $problems($order(ArticleNumberType::Buyer), Profile::itek35()));
        self::assertContains($sg, $problems($order(ArticleNumberType::ProductGroup), Profile::itek42()));
        self::assertContains($bp, $problems($invoice(ArticleNumberType::Buyer), Profile::itek35()));
        // BA stays what it was in ORDERS, and is no invoice code in ITEK 3.5 either
        self::assertContains($ba, $problems($order(ArticleNumberType::Base), Profile::itek35()));
        self::assertNotContains($ba, $problems($order(ArticleNumberType::Base), Profile::itek42()));
        self::assertContains($ba, $problems($invoice(ArticleNumberType::Base), Profile::itek35()));
    }

    public function testEveryOtherWriterOfALineRejectsTheArticleNumberTypesOfSlsrpt(): void
    {
        $day = Date::day(new \DateTimeImmutable('2026-12-04'));
        $buyer = ArticleNumberType::Buyer;
        $problems = static function (object $document, Profile $profile): array {
            try {
                (new Edifact())->write([$document], $profile, new Envelope('S', 'R', '1'));

                return [];
            } catch (ValidationException $e) {
                return $e->problems;
            }
        };
        $bp = 'line 1: article number type BP exists only in SLSRPT of ITEK 4.2';
        $both = [
            new OrderResponse('AB1', $day, lines: [new OrderResponseLine('1', '1', articleNumber: 'A1', articleNumberType: $buyer)]),
            new DespatchAdvice('LS1', $day, packages: [new Package(lines: [new DespatchLine('1', '1', articleNumber: 'A1', articleNumberType: $buyer)])]),
            new Invoice('R1', $day, lines: [new InvoiceLine('1', '1', articleNumber: 'A1', articleNumberType: $buyer, specification: 'Artikel')]),
        ];
        $only42 = [
            new ReturnRequest('RA1', $day, lines: [new ReturnRequestLine('1', '1', articleNumber: 'A1', articleNumberType: $buyer)]),
            new ReturnInstruction('RI1', $day, lines: [new ReturnInstructionLine('1', '1', articleNumber: 'A1', articleNumberType: $buyer)]),
            new InventoryReport('LB1', $day, lines: [new InventoryLine('1', InventoryArticleKind::Stock, articleNumber: 'A1', articleNumberType: $buyer)]),
        ];
        foreach ([...$both, ...$only42] as $document) {
            self::assertContains($bp, $problems($document, Profile::itek42()), $document::class . ' in ITEK 4.2');
        }
        foreach ($both as $document) {
            self::assertContains($bp, $problems($document, Profile::itek35()), $document::class . ' in ITEK 3.5');
        }
    }

    /** Every date is a year, which no guide allows anywhere: each problem names the precisions its guide lists there. */
    public function testOrdersResponsesDespatchAdvicesAndInvoicesWriteADateOnlyInThePrecisionOfTheirGuide(): void
    {
        $year = Date::year(2026);
        $dates = static function (object $document, Profile $profile): array {
            try {
                (new Edifact())->write([$document], $profile, new Envelope('S', 'R', '1'));

                return [];
            } catch (ValidationException $e) {
                return array_values(array_filter($e->problems, static fn (string $problem): bool => str_contains($problem, ' must be a ')));
            }
        };
        $d = ' must be a day (Date::day)';
        $dm = ' must be a day or a minute (Date::day, Date::minute)';
        $dw = ' must be a day or a week (Date::day, Date::week)';
        $dwm = ' must be a day, a week or a minute (Date::day, Date::week, Date::minute)';

        // a list may have any keys, and a date a profile leaves out still counts: the number is the place in the document's list
        $order = new Order('B1', OrderType::Stock, $year, buyer: new Party('1'),
            deliveryDates: ['d' => new DeliveryDate($year, DeliveryDateKind::Despatch), 'f' => new DeliveryDate($year, DeliveryDateKind::Fixed), 'l' => new DeliveryDate($year, DeliveryDateKind::Latest)],
            lines: [new OrderLine('1', '1', articleNumber: 'A1', deliveryDates: ['r' => new DeliveryDate($year)])]);
        self::assertSame(["document date$dwm", "delivery date 2 Fixed (17)$dwm", "line 1: delivery date 1 Requested (2)$dwm"], $dates($order, Profile::itek35()));
        self::assertSame(["document date$d", "delivery date 2 Fixed (17)$dwm", "delivery date 3 Latest (63)$dwm", "line 1: delivery date 1 Requested (2)$dwm"], $dates($order, Profile::itek42()));

        // ITEK 3.5 leaves the latest date out; the fixed one stays the second of the list
        $response = new OrderResponse('AB1', $year, orderNumber: 'B1', orderDate: $year,
            deliveryDates: ['l' => new DeliveryDate($year, DeliveryDateKind::Latest), 'f' => new DeliveryDate($year, DeliveryDateKind::Fixed)],
            supplierProcessNumber: 'V1', supplierProcessDate: $year, projectNumber: 'P1', projectDate: $year,
            lines: [new OrderResponseLine('1', '1', articleNumber: 'A1', deliveryDates: ['a' => new DeliveryDate($year), 'b' => new DeliveryDate($year)], orderNumber: 'B1', orderDate: $year,
                schedule: ['x' => new ScheduledDelivery('1', 'PCE', new DeliveryDate($year)), 'y' => new ScheduledDelivery('1', 'PCE', new DeliveryDate($year))])]);
        self::assertSame(
            ["document date$dwm", "delivery date 2 Fixed (17)$dwm", "line 1: delivery date 1 Requested (2)$dwm", "line 1: delivery date 2 Requested (2)$dwm", "line 1: order date$dwm", "line 1: partial delivery 1: date$dwm", "line 1: partial delivery 2: date$dwm"],
            $dates($response, Profile::itek35()),
        );
        self::assertSame(
            ["document date$d", "supplier process date$d", "project date$d", "order date$d", "line 1: delivery date 1 Requested (2)$dwm", "line 1: delivery date 2 Requested (2)$dwm", "line 1: partial delivery 1: date$dw", "line 1: partial delivery 2: date$dw"],
            $dates($response, Profile::itek42()),
        );

        $advice = new DespatchAdvice('LS1', $year,
            deliveryDates: ['f' => new DeliveryDate($year, DeliveryDateKind::Fixed), 'd' => new DeliveryDate($year, DeliveryDateKind::Despatch)],
            packages: [new Package(lines: [new DespatchLine('1', '1', articleNumber: 'A1', orderNumber: 'B1', orderDate: $year,
                deliveryNoteNumber: 'L1', deliveryNoteDate: $year, deliveryDate: $year,
                variance: new QuantityVariance('1', VarianceReason::PartialBackorder, $year))])]);
        self::assertSame(
            ["document date$dm", "delivery date 2 Despatch (11)$dm", "delivery date 1 Fixed (17)$dm", "line 1: delivery date$dm", "line 1: backorder date$dw"],
            $dates($advice, Profile::itek35()),
        );
        self::assertSame(
            ["document date$d", "delivery date 2 Despatch (133)$d", "delivery date 1 Fixed (17)$d", "line 1: order date$d", "line 1: delivery note date$d", "line 1: backorder date$dw"],
            $dates($advice, Profile::itek42()),
        );

        $invoice = new Invoice('R1', $year, deliveryDate: $year, messageDate: $year, referencedInvoiceNumber: 'R0', referencedInvoiceDate: $year,
            valueDate: $year, cashDiscounts: [new CashDiscount($year, '2')], netDueDate: $year,
            lines: [
                new InvoiceLine('1', '1', articleNumber: 'A1', specification: 'Artikel', deliveryDate: $year,
                    orderNumber: 'B1', orderDate: $year, deliveryNoteNumber: 'L1', deliveryNoteDate: $year),
                // a line without a delivery date carries the invoice's in ITEK 4.2: reported once, at the invoice
                new InvoiceLine('2', '1', articleNumber: 'A2', specification: 'Artikel'),
            ]);
        $head = ["invoice date$d", "delivery date$d", "referenced invoice date$d", "value date$d", "cash discount date$d", "net due date$d"];
        $line = ["line 1: delivery date$d", "line 1: order date$d", "line 1: delivery note date$d"];
        self::assertSame([...$head, ...$line], $dates($invoice, Profile::itek35()));
        array_splice($head, 2, 0, "message date$d");
        self::assertSame([...$head, ...$line], $dates($invoice, Profile::itek42()));

        // what a guide lists goes out: a delivery week and a time of day in an order
        $order->date = Date::day(new \DateTimeImmutable('2026-12-04'));
        $order->deliveryDates = ['fixed' => new DeliveryDate(Date::week(2026, 50), DeliveryDateKind::Fixed)];      // a list may have any keys
        $order->lines[0]->deliveryDates = [new DeliveryDate(Date::minute(new \DateTimeImmutable('2026-12-10 08:30')))];
        foreach ([Profile::itek35(), Profile::itek42()] as $profile) {
            $edi = (new Edifact())->write([$order], $profile, new Envelope('S', 'R', '1'));
            self::assertStringContainsString("DTM+17:202650:616'", $edi);
            self::assertStringContainsString("DTM+2:202612100830:203'", $edi);
        }

        // ... a delivery week in a confirmation and for a partial delivery, a week for what follows a despatch advice
        $day = Date::day(new \DateTimeImmutable('2026-12-04'));
        $week = new DeliveryDate(Date::week(2026, 50));
        $response = new OrderResponse('AB1', $day, orderNumber: 'B1', orderDate: $day, supplier: new Party('1'), buyer: new Party('2'),
            lines: [new OrderResponseLine('1', '2', articleNumber: 'A1', deliveryDates: [$week], schedule: [new ScheduledDelivery('1', 'PCE', $week)])]);
        $advice = new DespatchAdvice('LS1', $day, deliveryDates: [new DeliveryDate($day, DeliveryDateKind::Fixed)], supplier: new Party('1'), buyer: new Party('2'),
            transportMode: '30', transportMeans: '31',
            packages: [new Package(lines: [new DespatchLine('1', '1', articleNumber: 'A1', orderNumber: 'B1', orderLineNumber: '1',
                variance: new QuantityVariance('1', VarianceReason::PartialBackorder, Date::week(2026, 51)))])]);
        foreach ([Profile::itek35(), Profile::itek42()] as $profile) {
            self::assertSame(2, substr_count((new Edifact())->write([$response], $profile, new Envelope('S', 'R', '1')), "DTM+2:202650:616'"), $profile->code);
            self::assertStringContainsString("DTM+58E:202651:616'", (new Edifact())->write([$advice], $profile, new Envelope('S', 'R', '1')), $profile->code);
        }
        // ... and a time of day where ITEK 3.5 lists it: a partial delivery, the dates of a despatch advice
        $minute = Date::minute(new \DateTimeImmutable('2026-12-10 08:30'));
        $response->lines[0]->schedule = [new ScheduledDelivery('1', 'PCE', new DeliveryDate($minute))];
        $advice->date = $minute;
        $advice->deliveryDates = [new DeliveryDate($minute, DeliveryDateKind::Fixed)];
        self::assertStringContainsString("QTY+11:1:PCE'DTM+2:202612100830:203'", (new Edifact())->write([$response], Profile::itek35(), new Envelope('S', 'R', '1')));
        self::assertStringContainsString("DTM+137:202612100830:203'DTM+17:202612100830:203'", (new Edifact())->write([$advice], Profile::itek35(), new Envelope('S', 'R', '1')));
    }

    public function testAZeroIsReadAsAValueNotAsNothing(): void
    {
        $read = static function (string $type, string $body): object {
            $m = (new Edifact())->read("UNB+UNOC:3+S+R+261201:0800+1'UNH+1+$type:D:96B:UN:ITEK35'" . $body
                . sprintf("UNT+%d+1'UNZ+1+1'", substr_count($body, "'") + 2))->messages[0];
            self::assertNull($m->error, $type . ': ' . $m->error?->getMessage());

            return $m->document;
        };
        $order = $read('ORDERS', "BGM+220+B1'DTM+4:20261201:102'RFF+ZZZ:0'NAD+SU+0::9+++0+0++0+0'CTA+OC+:0'CUX+2:0'TDT+13++0'TOD+6++0'"
            . "LIN+1++A1:MF'PIA+1+0:GA::89'QTY+21:1:PCE'PRI+GRP:1:::1:0'RFF+ACE:V1:0'");
        self::assertSame(['0', '0', '0', '0'], [$order->alreadyTransmittedReference, $order->currency, $order->transportMode, $order->deliveryTerms]);
        $supplier = $order->supplier;
        self::assertSame(['0', '0', '0', '0', '0', '0'], [$supplier->id, $supplier->street, $supplier->city, $supplier->postcode, $supplier->country, $supplier->contact->name]);
        self::assertSame(['0', '0'], [$order->lines[0]->price->unit, $order->lines[0]->supplierProcessLine]);
        self::assertSame('0', $order->lines[0]->variantArticleNumber);

        $response = $read('ORDRSP', "BGM+231+AB1'DTM+4:20261201:102'CUX+2:0'TDT+13++0'TOD+6++0'ALC+A++++0:::0'PCD+3:5'"
            . "LIN+1++A1:MF'QTY+12:1:PCE'PRI+GRP:1:::1:0'RFF+ON:B1:0'");
        self::assertSame('0', $response->lines[0]->orderLineNumber);
        self::assertSame(['0', '0', '0'], [$response->currency, $response->transportMode, $response->deliveryTerms]);
        self::assertSame(['0', '0', '0'], [$response->allowances[0]->code, $response->allowances[0]->description, $response->lines[0]->prices[0]->unit]);

        $advice = $read('DESADV', "BGM+351+LS1'DTM+137:20261201:102'TOD+6++0'TDT+13+0+0+0'CPS+1'PAC+1++0'GIN+BJ+0'LIN+1++A1:MF'QTY+12:1:PCE'RFF+ON:B1:0'RFF+AAJ:L1:0'");
        self::assertSame(['0', '0'], [$advice->packages[0]->lines[0]->orderLineNumber, $advice->packages[0]->lines[0]->deliveryNoteLineNumber]);
        self::assertSame(['0', '0', '0', '0'], [$advice->deliveryTerms, $advice->shipmentNumber, $advice->transportMode, $advice->transportMeans]);
        self::assertSame(['0', '0'], [$advice->packages[0]->type, $advice->packages[0]->identifier]);

        $invoice = $read('INVOIC', "BGM+380+R1'DTM+3:20261201:102'CUX+2:0'LIN+1++A1:MF'QTY+12:1:PCE'PRI+GRP:1:::1:0'RFF+ON:B1:0'RFF+AAJ:L1:0'UNS+S'MOA+125:1'MOA+9:1'");
        self::assertSame(['0', '0'], [$invoice->lines[0]->orderLineNumber, $invoice->lines[0]->deliveryNoteLineNumber]);
        self::assertSame(['0', '0'], [$invoice->currency, $invoice->lines[0]->prices[0]->unit]);
    }
}

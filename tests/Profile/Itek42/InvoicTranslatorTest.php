<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Tests\Profile\Itek42;

use Duesentrieb26\PhpEdifact\Document\AllowanceCharge;
use Duesentrieb26\PhpEdifact\Document\ArticleNumberType;
use Duesentrieb26\PhpEdifact\Document\CashDiscount;
use Duesentrieb26\PhpEdifact\Document\Date;
use Duesentrieb26\PhpEdifact\Document\Invoice;
use Duesentrieb26\PhpEdifact\Document\InvoiceLine;
use Duesentrieb26\PhpEdifact\Document\InvoiceType;
use Duesentrieb26\PhpEdifact\Document\Party;
use Duesentrieb26\PhpEdifact\Document\Price;
use Duesentrieb26\PhpEdifact\Document\PriceType;
use Duesentrieb26\PhpEdifact\Document\TaxLine;
use Duesentrieb26\PhpEdifact\Edifact;
use Duesentrieb26\PhpEdifact\Envelope;
use Duesentrieb26\PhpEdifact\Exception\ValidationException;
use Duesentrieb26\PhpEdifact\Profile;
use PHPUnit\Framework\TestCase;

final class InvoicTranslatorTest extends TestCase
{
    private static function day(string $date): Date
    {
        return Date::day(new \DateTimeImmutable($date));
    }

    private static function body(string $text): string
    {
        $from = strpos($text, 'BGM+');

        return substr($text, $from, strpos($text, "'UNT+") + 1 - $from);
    }

    public function testWritesItek42(): void
    {
        $invoice = new Invoice('700101', self::day('2026-11-19'), deliveryDate: self::day('2026-11-18'), messageDate: self::day('2026-11-19'),
            feeReductionNote: 'Hinweis', supplier: new Party('1', vatId: 'DE1'), buyer: new Party('3'),
            centralPayer: new Party('4', taxNumber: '11/22'), invoicee: new Party('2', vatId: 'DE2'), currency: 'EUR',
            cashDiscounts: [new CashDiscount(self::day('2026-11-27'), '3.00')], netDays: '30', netDueDate: self::day('2026-12-19'),
            lines: [new InvoiceLine('1', '1', articleNumber: '800200', specification: 'Tank Typ 200 HR Silber', texts: ['Brauchwasserspeicher'],
                noCashDiscount: true, lineAmount: '590.00',
                prices: [new Price('590.00', PriceType::Net), new Price('590.00')],
                orderNumber: '70060606', orderLineNumber: '1000', orderDate: self::day('2026-11-18'),
                deliveryNoteNumber: '700707', deliveryNoteLineNumber: '1', deliveryNoteDate: self::day('2026-11-17'),
                taxRate: '19.00', taxAmount: '112.10', netMultiplier: '1.0000', discountAmount: '0.00')],
            lineTotal: '590.00', goodsValue: '590.00', taxableAmount: '590.00', payableAmount: '702.10',
            taxes: [new TaxLine('19.00', '112.10', '590.00')],
            charges: [new AllowanceCharge(true, amount: '4.90', code: 'DL')],
            taxAmount: '112.10', cashDiscountableAmount: '702.10',
        );
        $out = (new Edifact())->write([$invoice], Profile::itek42(), new Envelope('S', 'R', '1'));
        self::assertStringContainsString("UNH+1+INVOIC:D:96B:UN:ITEK42'", $out);
        self::assertSame(
            "BGM+380+700101+9'DTM+3:20261119:102'DTM+35:20261118:102'DTM+137:20261119:102'FTX+OSI++HAE+Hinweis'"
            . "NAD+SU+1::9'RFF+VA:DE1'NAD+IV+2::9'RFF+VA:DE2'NAD+WS+3::9'NAD+AB+4::9'RFF+FC:11/22'"
            . "TAX+7+VAT+++:::19,00+S'CUX+2:EUR'PAT+22++5'DTM+343:20261127:102'PCD+12:3,00'PAT+ZZZ++5:::30'DTM+13:20261219:102'"
            . "LIN+1++800200:MF'IMD+++SP:::Tank Typ 200 HR Silber'IMD+++ZU:::Brauchwasserspeicher'QTY+12:1:PCE'DTM+35:20261118:102'"
            . "MOA+203:590,00'PAT+NSF'PRI+NTP:590,00:::1:PCE'PRI+GRP:590,00:::1:PCE'"
            . "RFF+ON:70060606:1000'DTM+171:20261118:102'RFF+AAJ:700707:1'DTM+171:20261117:102'"
            . "TAX+7+VAT+++:::19,00+S'MOA+124:112,10'ALC+J++++SF'PCD+1:1,0000'"       // 4.2: qualifier J, no money value
            // the totals carry 79, 56, 125, 124 and 9 once each, as the GC validator demands, and 109, as GSH does with PAT+22
            . "UNS+S'MOA+79:590,00'MOA+56:590,00'MOA+125:590,00'MOA+124:112,10'MOA+9:702,10'MOA+109:702,10'TAX+7+VAT+++:::19,00+S'MOA+125:590,00'MOA+124:112,10'ALC+C++++DL'MOA+8:4,90'",
            self::body($out),
        );
        $read = (new Edifact())->read($out)->messages[0]->document;
        self::assertSame('112.10', $read->taxAmount, 'the tax amount of the totals');
        self::assertSame('702.10', $read->cashDiscountableAmount);
        self::assertEquals([new TaxLine('19.00', '112.10', '590.00')], $read->taxes, 'the tax amount of the rate stays with the rate');
    }

    public function testReadsGuideExampleAndSurvivesRoundTrip(): void
    {
        $edifact = new Edifact();
        $first = $edifact->read(file_get_contents(__DIR__ . '/../../fixtures/itek42/invoic-guide.edi'));
        $m = $first->messages[0];
        self::assertNull($m->error);
        $i = $m->document;
        self::assertEquals(self::day('2014-10-15'), $i->messageDate);
        self::assertSame('Freitext Freitext Freitext Freitext Freitext', $i->feeReductionNote);
        self::assertSame('Freitext Freitext Freitext Freitext Freitext', $i->text);
        self::assertSame('1', $i->referencedInvoiceNumber);
        self::assertEquals(self::day('2014-10-14'), $i->referencedInvoiceDate);
        self::assertEquals(self::day('2014-10-13'), $i->date);
        self::assertSame('1', $i->supplierRegistrationNumber);
        self::assertSame('1', $i->invoicee->vatId);
        self::assertSame(['Max', 'Maximilian', 'Mustermann'], $i->despatchFrom->names);
        self::assertEquals(self::day('2014-10-16'), $i->valueDate);
        self::assertEquals([new CashDiscount(self::day('2014-10-29'), '9', '9')], $i->cashDiscounts);
        self::assertSame('9', $i->netDays);
        self::assertSame('10.71', $i->payableAmount);
        self::assertSame('9', $i->taxableAmount);
        self::assertEquals([new TaxLine('19.00', '1.71', '9')], $i->taxes);
        self::assertEquals([new AllowanceCharge(amount: '9', code: 'ABW', description: 'Konditionsbezeichnung')], $i->charges);
        $l = $i->lines[0];
        self::assertTrue($l->notBonusEligible);
        self::assertSame('1', $l->gtin);
        self::assertSame('Rechnungs- / Dokumententext', $l->note);
        self::assertSame('9', $l->lineAmount);
        self::assertTrue($l->noCashDiscount);
        self::assertSame('1', $l->orderLineNumber);
        self::assertEquals(self::day('2014-10-15'), $l->deliveryNoteDate);
        self::assertSame('19.00', $l->taxRate);
        self::assertSame('1.71', $l->taxAmount);
        self::assertSame('9', $l->netMultiplier);
        self::assertEquals([new AllowanceCharge(percent: '9', amount: '9', code: 'ZZZ', description: 'Konditionsbezeichnung')], $l->allowances);

        $again = $edifact->read($edifact->write([$i], Profile::itek42(), $first->envelope));
        self::assertNull($again->messages[0]->error);
        self::assertEquals($i, $again->messages[0]->document);
    }

    public function testMandatoryDataOfItek42(): void
    {
        // delivery date, supplier, invoicee, currency, taxable amount, payable amount, a tax line;
        // line: specification, line amount, a price
        $lines = [new InvoiceLine('1', '1', articleNumber: 'A1')];
        foreach ([
            new Invoice('R1', self::day('2026-12-01'), lines: $lines),
            new Invoice('R1', self::day('2026-12-01'), supplier: new Party(), invoicee: new Party(''), lines: $lines),   // empty parties count as missing
        ] as $invoice) {
            try {
                (new Edifact())->write([$invoice], Profile::itek42(), new Envelope('S', 'R', '1'));
                self::fail('expected ValidationException');
            } catch (ValidationException $e) {
                self::assertCount(10, $e->problems, $e->getMessage());
            }
        }
    }

    public function testRulesOfItek42(): void
    {
        $line = new InvoiceLine('1', '1', articleNumber: 'A1', specification: 'Artikel', lineAmount: '300.00', prices: [new Price('300.00')]);
        $base = static fn (): Invoice => new Invoice('R1', self::day('2026-12-01'), deliveryDate: self::day('2026-12-01'),
            supplier: new Party('1', vatId: 'DE1'), invoicee: new Party('2'), currency: 'EUR', lines: [$line],
            taxableAmount: '300.00', payableAmount: '345.00', taxes: [new TaxLine('19.00', '45.00', '300.00')]);

        $twoRates = $base();        // with two rates the invoice's taxable amount cannot stand in for each rate's
        $twoRates->taxes = [new TaxLine('19.00', '38.00'), new TaxLine('7.00', '7.00')];
        $noVatId = $base();
        $noVatId->supplier = new Party('1');
        $bonus = $base();
        $bonus->type = InvoiceType::Bonus;

        foreach ([[$twoRates, 2], [$noVatId, 1], [$bonus, 1]] as [$invoice, $expected]) {
            try {
                (new Edifact())->write([$invoice], Profile::itek42(), new Envelope('S', 'R', '1'));
                self::fail('expected ValidationException');
            } catch (ValidationException $e) {
                self::assertCount($expected, $e->problems, $e->getMessage());
            }
        }
    }

    public function testBaseArticleNumberIsNotAnInvoiceCode(): void
    {
        $invoice = new Invoice('R1', self::day('2026-12-01'), deliveryDate: self::day('2026-12-01'),
            supplier: new Party('1', vatId: 'DE1'), invoicee: new Party('2'), currency: 'EUR',
            lines: [new InvoiceLine('1', '1', articleNumber: 'A1', articleNumberType: ArticleNumberType::Base, specification: 'Artikel', lineAmount: '300.00', prices: [new Price('300.00')])],
            taxableAmount: '300.00', payableAmount: '345.00', taxes: [new TaxLine('19.00', '45.00', '300.00')]);
        try {
            (new Edifact())->write([$invoice], Profile::itek42(), new Envelope('S', 'R', '1'));
            self::fail('expected ValidationException');
        } catch (ValidationException $e) {
            self::assertSame(['line 1: base article numbers (BA) exist only in ORDERS of ITEK 4.2'], $e->problems);
        }
    }
}

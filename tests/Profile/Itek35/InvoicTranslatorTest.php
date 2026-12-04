<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Tests\Profile\Itek35;

use Duesentrieb26\PhpEdifact\Document\AllowanceCharge;
use Duesentrieb26\PhpEdifact\Document\CashDiscount;
use Duesentrieb26\PhpEdifact\Document\Date;
use Duesentrieb26\PhpEdifact\Document\Invoice;
use Duesentrieb26\PhpEdifact\Document\InvoiceFunction;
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
use Duesentrieb26\PhpEdifact\Syntax\Charset;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class InvoicTranslatorTest extends TestCase
{
    private const FIXTURE = __DIR__ . '/../../fixtures/itek35/invoic-outbound.edi';
    private const REAL = __DIR__ . '/../../../docs/specs/beispiele/';

    private static function day(string $date): Date
    {
        return Date::day(new \DateTimeImmutable($date));
    }

    /** The message body from BGM up to, not including, UNT; runs of spaces collapsed. */
    private static function body(string $text): string
    {
        $from = strpos($text, 'BGM+');

        return preg_replace('/ {2,}/', ' ', substr($text, $from, strpos($text, "'UNT+") + 1 - $from));
    }

    public function testReadsRealInvoice(): void
    {
        $m = (new Edifact())->read(file_get_contents(self::FIXTURE))->messages[0];
        self::assertNull($m->error);
        $i = $m->document;
        self::assertInstanceOf(Invoice::class, $i);
        self::assertSame('700101', $i->number);
        self::assertSame(InvoiceType::Invoice, $i->type);
        self::assertSame(InvoiceFunction::Original, $i->function);
        self::assertEquals(self::day('2026-11-19'), $i->date);
        self::assertEquals(self::day('2026-11-18'), $i->deliveryDate);
        self::assertSame('Bezüglich der Entgeltminderung verweisen wir auf die Zahlungs- und Konditionsvereinbarungen.', $i->feeReductionNote);
        self::assertSame('DE111111111', $i->supplier->vatId);
        self::assertSame(['Handel GmbH', 'Sanitär&Heizung'], $i->buyer->names);
        self::assertSame('111/2222/3333', $i->centralPayer->taxNumber);
        self::assertNull($i->shipTo->id);
        self::assertSame('DE222222222', $i->invoicee->vatId);
        self::assertSame('Erika Muster', $i->invoicee->contact->name);
        self::assertSame('EUR', $i->currency);
        self::assertEquals([new CashDiscount(self::day('2026-11-27'), '3.00')], $i->cashDiscounts);
        self::assertSame('30', $i->netDays);
        self::assertEquals(self::day('2026-12-19'), $i->netDueDate);
        self::assertSame('659.00', $i->lineTotal);
        self::assertSame('659.00', $i->taxableAmount);
        self::assertSame('659.00', $i->goodsValue);
        self::assertSame('784.21', $i->payableAmount);
        self::assertEquals([new TaxLine('19.00', '125.21')], $i->taxes);

        self::assertCount(2, $i->lines);
        $l = $i->lines[0];
        self::assertSame('800200', $l->articleNumber);
        self::assertSame('Tank Typ 200 HR Silber', $l->specification);
        self::assertSame(['Brauchwasserspeicher - EEK: B'], $l->texts);
        self::assertSame('1', $l->quantity);
        self::assertEquals(self::day('2026-11-19'), $l->deliveryDate);
        self::assertEquals([new Price('590.00', PriceType::Net, '1', 'PCE'), new Price('590.00', PriceType::Gross, '1', 'PCE')], $l->prices);
        self::assertSame('70060606', $l->orderNumber);
        self::assertEquals(self::day('2026-11-18'), $l->orderDate);
        self::assertSame('1000', $l->orderLineNumber);
        self::assertSame('700707', $l->deliveryNoteNumber);
        self::assertEquals(self::day('2026-11-17'), $l->deliveryNoteDate);
        self::assertSame('1', $l->deliveryNoteLineNumber);
        self::assertSame('1.0000', $l->netMultiplier);
        self::assertSame('0.00', $l->discountAmount);
        self::assertSame([], $l->allowances);
    }

    /** @return iterable<string, array{string}> */
    public static function invoices(): iterable
    {
        yield 'anonymised fixture' => [self::FIXTURE];
        foreach (glob(self::REAL . 'invoic-itek35-outbound-*.edi') ?: [] as $file) {   // real invoices, present only locally
            yield basename($file) => [$file];
        }
    }

    #[DataProvider('invoices')]
    public function testRealInvoiceIsWrittenExactlyAsTheForkDid(string $file): void
    {
        $edifact = new Edifact();
        $text = Charset::toUtf8(rtrim(file_get_contents($file)));
        $ic = $edifact->read($text);
        self::assertNull($ic->messages[0]->error);
        $out = $edifact->write([$ic->messages[0]->document], Profile::itek35(), $ic->envelope);
        self::assertSame(self::body($text), self::body(Charset::toUtf8($out)));
    }

    public function testWritesWhatTheRealInvoicesDoNotShow(): void
    {
        $invoice = new Invoice('G1', self::day('2026-12-01'), InvoiceType::CreditNote, InvoiceFunction::Cancellation,
            text: 'Gutschrift zu Rechnung 1', legalText: 'Standardtext', taxExemptionNote: 'Steuerfrei',
            referencedInvoiceNumber: 'R1', referencedInvoiceDate: self::day('2026-11-01'),
            supplier: new Party('1', vatId: 'DE1', taxNumber: '11/22'), supplierRegistrationNumber: 'WEEE 1',
            invoicee: new Party('2'), despatchFrom: new Party(names: ['Lager']), valueDate: self::day('2026-12-10'),
            cashDiscounts: [new CashDiscount(self::day('2026-12-08'), '2', '7')],
            lines: [new InvoiceLine('1', '2', articleNumber: 'A1', notBonusEligible: true, gtin: '4012345678901', note: 'Positionstext',
                prices: [new Price('10.00', PriceType::Gross, '1', 'PCE')], allowances: [new AllowanceCharge(percent: '5.00', amount: '1.00', code: 'ZZZ', description: 'Aktion')])],
            taxableAmount: '19.00', payableAmount: '22.61', taxes: [new TaxLine('19.00', '3.61')],
            charges: [new AllowanceCharge(true, amount: '4.90', code: 'DL')],
        );
        $out = (new Edifact())->write([$invoice], Profile::itek35(), new Envelope('S', 'R', '1'));
        self::assertSame(
            "BGM+381::89+G1+1'DTM+3:20261201:102'FTX+OSI++ROU:89+Steuerfrei'FTX+OSI+++Standardtext'FTX+INV+++Gutschrift zu Rechnung 1'"
            . "RFF+AFL:R1'DTM+3:20261101:102'NAD+SU+1::9'RFF+VA:DE1'RFF+FC:11/22'RFF+XA:WEEE 1'NAD+IV+2::9'NAD+PW+++Lager'"
            . "PAT+3'DTM+12:20261210:102'PAT+22++5:::7'DTM+343:20261208:102'PCD+12:2'"
            . "LIN+1+5+A1:MF'QTY+12:2:PCE'FTX+INV+++Positionstext'PRI+GRP:10,00:::1:PCE'"
            . "ALC+A++++ZZZ:::Aktion'PCD+3:5,00'MOA+8:1,00'PIA+1+4012345678901:EN'"       // the fork puts PIA at the end of the line
            . "UNS+S'MOA+125:19,00'MOA+9:22,61'TAX+7+VAT+++:::19,00'MOA+150:3,61'ALC+C++++DL'MOA+8:4,90'",
            self::body($out),
        );
        self::assertEquals($invoice, (new Edifact())->read($out)->messages[0]->document);
    }

    public function testCollectsProblems(): void
    {
        // number missing, no line, taxable amount missing, payable amount missing
        $invoice = new Invoice('', self::day('2026-12-01'));
        try {
            (new Edifact())->write([$invoice], Profile::itek35(), new Envelope('S', 'R', '1'));
            self::fail('expected ValidationException');
        } catch (ValidationException $e) {
            self::assertCount(4, $e->problems, $e->getMessage());
        }
    }

    private static function message(string $header, string $lines): string
    {
        $body = "BGM+380::89+R1+9'DTM+3:20261201:102'" . $header . $lines . "UNS+S'MOA+125:1,00'MOA+9:1,19'";

        return "UNB+UNOC:3+S+R+261130:1015+1'UNH+1+INVOIC:D:96B:UN:ITEK35'" . $body
            . 'UNT+' . (substr_count($body, "'") + 2) . "+1'UNZ+1+1'";
    }

    public function testDiscountWithCodeSfIsNotTheMultiplier(): void
    {
        // what the fork writes for addDiscount(-10, 'percent', 100) followed by addDiscountFactor(81, 100)
        $groups = "ALC+A++++SF'PCD+3:10,00'MOA+8:10,00'ALC+A++++SF'PCD+1:0,8100'MOA+8:19,00'";
        $edifact = new Edifact();
        $ic = $edifact->read(self::message('', "LIN+1++A1:MF'QTY+12:1:PCE'" . $groups));
        $line = $ic->messages[0]->document->lines[0];
        self::assertEquals([new AllowanceCharge(percent: '10.00', amount: '10.00', code: 'SF')], $line->allowances);
        self::assertSame('0.8100', $line->netMultiplier);
        self::assertSame('19.00', $line->discountAmount);
        self::assertStringContainsString($groups, $edifact->write([$ic->messages[0]->document], Profile::itek35(), $ic->envelope));
    }

    public function testMultiplierAboveOneIsWrittenAsACharge(): void
    {
        $invoice = new Invoice('R1', self::day('2026-12-01'), taxableAmount: '1.00', payableAmount: '1.19', lines: [
            new InvoiceLine('1', '1', articleNumber: 'A1', netMultiplier: '1.1000', discountAmount: '-10.00'),
        ]);
        $out = (new Edifact())->write([$invoice], Profile::itek35(), new Envelope('S', 'R', '1'));
        self::assertStringContainsString("ALC+C++++SF'PCD+1:1,1000'MOA+8:-10,00'", $out);
    }

    public function testReferenceAfterTheContactIsNotAttachedToAParty(): void
    {
        // the fork's setVatNumber/setCustomerVatNumber write document-level references after the contact
        $header = "NAD+SU+1::9'RFF+VA:DE1'NAD+IV+2::9'CTA++:Erika Muster'COM+e@example.com:EM'RFF+VA:DE9'RFF+FC:DE8'";
        $invoice = (new Edifact())->read(self::message($header, "LIN+1++A1:MF'QTY+12:1:PCE'"))->messages[0]->document;
        self::assertSame('DE1', $invoice->supplier->vatId);
        self::assertNull($invoice->invoicee->vatId);
        self::assertNull($invoice->invoicee->taxNumber);
    }

    public function testSecondNetPaymentTermIsNotSilentlyDropped(): void
    {
        $header = "PAT+ZZZ++5:::30'DTM+13:20261219:102'PAT+ZZZ++5:::60'DTM+13:20270118:102'";
        $m = (new Edifact())->read(self::message($header, "LIN+1++A1:MF'QTY+12:1:PCE'"))->messages[0];
        self::assertNull($m->document);
        self::assertStringContainsString('net payment term', $m->error->getMessage());
    }

    public function testCancellationNeedsTheCancelledInvoice(): void
    {
        $invoice = new Invoice('R2', self::day('2026-12-01'), function: InvoiceFunction::Cancellation, taxableAmount: '1.00', payableAmount: '1.19',
            lines: [new InvoiceLine('1', '1', articleNumber: 'A1')]);
        try {
            (new Edifact())->write([$invoice], Profile::itek35(), new Envelope('S', 'R', '1'));
            self::fail('expected ValidationException');
        } catch (ValidationException $e) {
            self::assertCount(1, $e->problems, $e->getMessage());
        }
    }

    public function testReaderAssignsReferencesAndDatesByTheirQualifiers(): void
    {
        $read = static fn (string $type, string $body) => (new Edifact())->read(
            "UNB+UNOC:3+S+R+261130:1015+1'UNH+1+$type:D:96B:UN:ITEK35'" . $body . "UNT+" . (substr_count($body, "'") + 2) . "+1'UNZ+1+1'",
        )->messages[0]->document;
        $invoice = $read('INVOIC', "BGM+380+R1'DTM+3:20261201:102'RFF+AFL:R0'DTM+35:20261130:102'"
            . "NAD+SU+1::9'RFF+XA:REG'NAD+IV+2::9'RFF+XA:IVREG'PAT+22++5:::14'PCD+22:2'"
            . "LIN+1++A1:MF'QTY+12:1:PCE'UNS+S'MOA+125:1'MOA+9:1'");

        self::assertSame('REG', $invoice->supplierRegistrationNumber);          // not the invoicee's
        self::assertSame('R0', $invoice->referencedInvoiceNumber);
        self::assertNull($invoice->referencedInvoiceDate);                      // DTM+35 is the delivery date, not the date of R0
        self::assertEquals(self::day('2026-11-30'), $invoice->deliveryDate);
        // the 4.2 guide names the cash discount percentage PCD+22 in its text and PCD+12 in its examples
        self::assertEquals([new CashDiscount(null, '2', '14')], $invoice->cashDiscounts);
    }

    public function testZeroDaysAreReadAsZeroDays(): void
    {
        $m = (new Edifact())->read(self::message("PAT+22++5:::0'PCD+12:2'PAT+ZZZ++5:::0'", "LIN+1++A1:MF'QTY+12:1:PCE'"))->messages[0];
        self::assertNull($m->error);
        self::assertSame('0', $m->document->netDays);
        self::assertEquals([new CashDiscount(null, '2', '0')], $m->document->cashDiscounts);
    }
}

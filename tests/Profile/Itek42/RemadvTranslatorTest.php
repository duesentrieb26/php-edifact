<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Tests\Profile\Itek42;

use Duesentrieb26\PhpEdifact\Document\AdjustmentReferenceType;
use Duesentrieb26\PhpEdifact\Document\BankAccount;
use Duesentrieb26\PhpEdifact\Document\Contact;
use Duesentrieb26\PhpEdifact\Document\Date;
use Duesentrieb26\PhpEdifact\Document\InvoiceFunction;
use Duesentrieb26\PhpEdifact\Document\Party;
use Duesentrieb26\PhpEdifact\Document\PartyIdType;
use Duesentrieb26\PhpEdifact\Document\PaymentMeans;
use Duesentrieb26\PhpEdifact\Document\RemittanceAdvice;
use Duesentrieb26\PhpEdifact\Document\RemittanceDocumentType;
use Duesentrieb26\PhpEdifact\Document\RemittanceLine;
use Duesentrieb26\PhpEdifact\Edifact;
use Duesentrieb26\PhpEdifact\Envelope;
use Duesentrieb26\PhpEdifact\Exception\EdifactException;
use Duesentrieb26\PhpEdifact\Exception\UnsupportedMessageException;
use Duesentrieb26\PhpEdifact\Exception\ValidationException;
use Duesentrieb26\PhpEdifact\Message;
use Duesentrieb26\PhpEdifact\Profile;
use PHPUnit\Framework\TestCase;

final class RemadvTranslatorTest extends TestCase
{
    private static function day(string $date): Date
    {
        return Date::day(new \DateTimeImmutable($date));
    }

    /** The total (MOA+128) follows the UNS: the body ends before UNT. */
    private static function body(string $text): string
    {
        $from = strpos($text, 'BGM+');

        return substr($text, $from, strpos($text, 'UNT+') - $from);
    }

    private function advice(): RemittanceAdvice
    {
        return new RemittanceAdvice('ZA1', self::day('2026-12-04'),
            periodFrom: self::day('2026-11-01'), periodTo: self::day('2026-11-30'),
            payerBank: new BankAccount('DE02120300000000202051', 'Handel Nord GmbH', 'BYLADEM1001'),
            payeeBank: new BankAccount('DE02500105170137075030', 'Vereinigte Grosshandelsgesellschaft Nord und Sued mbH'),
            paymentMeans: PaymentMeans::BankTransfer,
            payee: new Party('1', contact: new Contact('Max Muster', email: 'max@example.org')),
            payer: new Party('2'), buyer: new Party('K77', PartyIdType::Bilateral), supplier: new Party('4'),
            currency: 'EUR', totalAmount: '940.42',
            lines: [
                new RemittanceLine(RemittanceDocumentType::Invoice, 'RE-1001', self::day('2026-11-05'),
                    invoiceAmount: '1000.00', cashDiscount: '20.00', commission: '9.58', remittedAmount: '970.42',
                    buyerIds: ['K77', 'F12'],
                    adjustmentReason: '16E', adjustedAmount: '980.00',
                    adjustmentReferenceType: AdjustmentReferenceType::PriceList, adjustmentReferenceNumber: 'PL2026',
                    adjustmentTexts: ['Skonto laut Vereinbarung', 'Zweiter Hinweis']),
                // the supplier's number goes over the wire unchanged, special characters included
                new RemittanceLine(RemittanceDocumentType::CreditNote, 'GS+17:A', remittedAmount: '-30.00'),
            ],
        );
    }

    private static function write(RemittanceAdvice $advice): string
    {
        return (new Edifact())->write([$advice], Profile::itek42(), new Envelope('S', 'R', '1'));
    }

    /** Reads one REMADV with the given segments between UNH and UNT. */
    private static function read(string $body): Message
    {
        return (new Edifact())->read("UNB+UNOC:3+S+R+261204:0800+1'UNH+1+REMADV:D:96B:UN:ITEK42'" . $body
            . sprintf("UNT+%d+1'UNZ+1+1'", substr_count($body, "'") + 2))->messages[0];
    }

    public function testWritesAllFields(): void
    {
        $out = self::write($this->advice());
        self::assertStringContainsString("UNH+1+REMADV:D:96B:UN:ITEK42'", $out);
        self::assertSame(
            "BGM+481+ZA1+9'DTM+137:20261204:102'DTM+263:2026110120261130:711'"
            . "FII+PB+DE02120300000000202051:Handel Nord GmbH+BYLADEM1001:25:5'"
            . "FII+RB+DE02500105170137075030:Vereinigte Grosshandelsgesellschaft:Nord und Sued mbH'PAI+::42'"
            . "NAD+PE+1::9'CTA++:Max Muster'COM+max@example.org:EM'NAD+PR+2::9'NAD+BY+K77::ZZZ'NAD+SU+4::9'CUX+2:EUR'"
            . "DOC+380+RE-1001'MOA+77:1000,00'MOA+52:20,00'MOA+265:9,58'MOA+143:970,42'DTM+137:20261105:102'RFF+API:K77'RFF+API:F12'"
            . "AJT+16E'MOA+5:980,00'RFF+PL:PL2026'FTX+AAI+++Skonto laut Vereinbarung'FTX+AAI+++Zweiter Hinweis'"
            . "DOC+381+GS?+17?:A'MOA+143:-30,00'"
            . "UNS+S'MOA+128:940,42'",
            self::body($out),
        );
    }

    public function testWrittenAdviceReadsBackEqual(): void
    {
        $read = (new Edifact())->read(self::write($this->advice()));
        self::assertNull($read->messages[0]->error);
        self::assertEquals($this->advice(), $read->messages[0]->document);
    }

    public function testReadsGuideExampleAndSurvivesRoundTrip(): void
    {
        $edifact = new Edifact();
        $first = $edifact->read(file_get_contents(__DIR__ . '/../../fixtures/itek42/remadv-guide.edi'));
        $m = $first->messages[0];
        self::assertNull($m->error);
        self::assertSame([], $first->warnings);
        $a = $m->document;
        self::assertInstanceOf(RemittanceAdvice::class, $a);
        self::assertSame(['130319', 'EUR', '1180'], [$a->number, $a->currency, $a->totalAmount]);
        self::assertSame(InvoiceFunction::Original, $a->function);
        self::assertEquals(self::day('2015-03-19'), $a->date);
        // the guide's example carries the period as a single day
        self::assertEquals([self::day('2014-10-29'), self::day('2014-10-29')], [$a->periodFrom, $a->periodTo]);
        self::assertNull($a->payerBank);
        self::assertEquals(new BankAccount('589900890', 'Muster Bank', 'BLZ'), $a->payeeBank);
        self::assertSame(PaymentMeans::BankTransfer, $a->paymentMeans);
        self::assertEquals(new Party('4012400000024', contact: new Contact('Max Mustermann', email: 'max_mustermann@e_mail.de')), $a->payee);
        self::assertSame(['4012400000031', '4012400000048', '4012400000055'], [$a->payer->id, $a->buyer->id, $a->supplier->id]);
        self::assertSame('Tim Mustermann', $a->supplier->contact->name);
        self::assertEquals([new RemittanceLine(RemittanceDocumentType::Invoice, 'RE15405998790', self::day('2015-02-04'),
            cashDiscount: '39.58', buyerIds: ['1'], adjustmentReason: '1', adjustedAmount: '9',
            adjustmentReferenceNumber: '1', adjustmentTexts: ['Freitext Freitext Freitext Freitext Freitext'])], $a->lines);

        $out = $edifact->write([$a], Profile::itek42(), $first->envelope);
        self::assertStringContainsString("DTM+263:2014102920141029:711'", $out);
        $again = $edifact->read($out);
        self::assertNull($again->messages[0]->error);
        self::assertEquals($a, $again->messages[0]->document);
    }

    public function testAdviceWithoutNumberAndAsCopy(): void
    {
        $advice = $this->advice();
        $advice->number = null;
        $advice->function = InvoiceFunction::Copy;
        $out = self::write($advice);
        self::assertStringContainsString("BGM+481++31'", $out);
        $read = (new Edifact())->read($out)->messages[0]->document;
        self::assertNull($read->number);
        self::assertSame(InvoiceFunction::Copy, $read->function);
    }

    public function testPartiesCarryOnlyIdAndContact(): void
    {
        $advice = $this->advice();
        $advice->payee = new Party('1', names: ['Werk Hof'], street: 'Ring 5', city: 'Hof', postcode: '95028', country: 'DE',
            contact: new Contact('Max Muster', phone: '0731 1'));
        $advice->payer = new Party();       // an empty party is "not set"
        self::assertStringContainsString("NAD+PE+1::9'CTA++:Max Muster'COM+0731 1:TE'NAD+BY+K77::ZZZ'", self::write($advice));
    }

    public function testBankWithIdOnly(): void
    {
        $advice = $this->advice();
        $advice->payerBank = new BankAccount();
        $advice->payeeBank = new BankAccount(bankId: '47260121');
        self::assertStringContainsString("711'FII+RB++47260121:25:5'PAI", self::write($advice));
    }

    public function testRulesOfItek42(): void
    {
        $day = self::day('2026-12-04');
        $advice = static fn (mixed ...$with): RemittanceAdvice
            => new RemittanceAdvice('ZA1', $day, ...$with + ['periodFrom' => $day, 'periodTo' => $day, 'currency' => 'EUR', 'totalAmount' => '1']);
        $line = static fn (mixed ...$with): RemittanceLine
            => new RemittanceLine(RemittanceDocumentType::Invoice, 'RE1', ...$with + ['remittedAmount' => '1']);
        $cases = [
            // period, currency and total missing
            [3, new RemittanceAdvice('ZA1', $day)],
            // only one end of the period; total not a decimal number
            [2, $advice(periodTo: null, totalAmount: '1.180,00')],
            // period by week
            [1, $advice(periodFrom: Date::week(2026, 45))],
            // period ends before it starts
            [1, $advice(periodFrom: self::day('2026-12-05'))],
            // account without a holder; holder without an account and a bank id of 13 characters
            [3, $advice(payerBank: new BankAccount('DE02120300000000202051'), payeeBank: new BankAccount(holder: 'Muster', bankId: 'BYLADEM1001XX'))],
            // a party with name and city but no id
            [1, $advice(payee: new Party(names: ['Werk'], city: 'Hof'))],
            // document without number and without any amount
            [2, $advice(lines: [new RemittanceLine(RemittanceDocumentType::Invoice, '')])],
            // document number of 36 characters: reported, never cut
            [1, $advice(lines: [new RemittanceLine(RemittanceDocumentType::Invoice, str_repeat('9', 36), remittedAmount: '1')])],
            // amount with thousands separator, 6 buyer ids, adjustment details without a reason
            [3, $advice(lines: [$line(remittedAmount: '1.234,56', buyerIds: ['1', '2', '3', '4', '5', '6'], adjustedAmount: '9', adjustmentTexts: ['Text'])])],
            // reason of 4 characters, 11 texts
            [2, $advice(lines: [$line(adjustmentReason: 'ZZZZ', adjustmentTexts: array_fill(0, 11, 'Text'))])],
            // more documents than SG4 can repeat
            [1, $advice(lines: array_fill(0, 10000, $line()))],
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

    public function testReadsLeniently(): void
    {
        // number and function are optional in the guide; period, currency and total may be missing; ZZZ is no segment of it
        $m = self::read("BGM+481'DTM+137:20261204:102'ZZZ+1'DOC+380+RE1'RFF+XX:9'");
        self::assertNull($m->error);
        $a = $m->document;
        self::assertNull($a->number);
        self::assertSame(InvoiceFunction::Original, $a->function);
        self::assertSame([null, null, null, null], [$a->periodFrom, $a->periodTo, $a->currency, $a->totalAmount]);
        self::assertEquals([new RemittanceLine(RemittanceDocumentType::Invoice, 'RE1')], $a->lines);
    }

    public function testDoesNotGuess(): void
    {
        $head = "BGM+481+ZA1+9'DTM+137:20261204:102'";
        $bodies = [
            $head . "DOC+84+RE1'",                      // EANCOM code the guide does not list
            $head . "DOC+380'",                         // paid document without a number
            $head . "PAI+::99'",                        // unknown payment means
            $head . "DOC+380+RE1'MOA+143:1.234,56'",    // not a plain number
            "BGM+481+ZA1+7'DTM+137:20261204:102'",      // unknown function
            "BGM+380+ZA1+9'DTM+137:20261204:102'",      // not a remittance advice
            "BGM+481+ZA1+9'",                           // no document date
        ];
        foreach ($bodies as $body) {
            $error = self::read($body)->error;
            self::assertNotNull($error, $body);
            // the translator itself refused it, not the facade for want of a translator
            self::assertNotInstanceOf(UnsupportedMessageException::class, $error, $body);
        }
    }

    public function testReadsPeriodFormats(): void
    {
        $read = static fn (string $dtm): Message => self::read("BGM+481+ZA1+9'DTM+137:20261204:102'$dtm'");
        $period = [self::day('2026-11-01'), self::day('2026-11-30')];
        foreach (['DTM+263:2026110120261130:711', 'DTM+263:20261101-20261130:711', 'DTM+263:2026110120261130:718'] as $dtm) {
            $m = $read($dtm);
            self::assertNull($m->error, $dtm);
            self::assertEquals($period, [$m->document->periodFrom, $m->document->periodTo], $dtm);
        }
        $a = $read('DTM+263:20261129:102')->document;
        self::assertEquals([self::day('2026-11-29'), self::day('2026-11-29')], [$a->periodFrom, $a->periodTo]);
        // 31 November, one date only under 711, a format the guide does not know
        foreach (['DTM+263:2026110120261131:711', 'DTM+263:20261101:711', 'DTM+263:202611:610'] as $dtm) {
            self::assertNotNull($read($dtm)->error, $dtm);
        }
    }

    public function testRepeatedSegmentsKeepTheFirst(): void
    {
        $m = self::read("BGM+481+ZA1+9'DTM+137:20261204:102'FII+RB+1:A'FII+RB+2:B'MOA+128:5'"
            . "DOC+380+RE1'MOA+77:100'MOA+77:200'DTM+137:20261105:102'DTM+137:20261106:102'"
            . "AJT+1'MOA+5:9'RFF+ON:B1'AJT+9'MOA+5:8'RFF+PL:P2'UNS+S'MOA+128:6'");
        self::assertNull($m->error);
        $a = $m->document;
        self::assertEquals(new BankAccount('1', 'A'), $a->payeeBank);
        self::assertSame('5', $a->totalAmount);
        self::assertEquals(self::day('2026-12-04'), $a->date);
        self::assertEquals([new RemittanceLine(RemittanceDocumentType::Invoice, 'RE1', self::day('2026-11-05'),
            invoiceAmount: '100', adjustmentReason: '1', adjustedAmount: '9', adjustmentReferenceNumber: 'B1')], $a->lines);
    }

    public function testAFurtherAdjustmentIsSkippedAsAWhole(): void
    {
        // the first adjustment of RE1 has no reference, the one of RE2 nothing but a reason: the second must not fill the gaps
        $m = self::read("BGM+481+ZA1+9'DTM+137:20261204:102'"
            . "DOC+380+RE1'MOA+77:100'AJT+16E'MOA+5:20'FTX+AAI+++Skonto'AJT+57'MOA+5:50'RFF+ON:B1'FTX+AAI+++Preis'"
            . "DOC+380+RE2'AJT+1'AJT+9'MOA+5:8'RFF+PL:P2'");
        self::assertNull($m->error);
        self::assertEquals([
            new RemittanceLine(RemittanceDocumentType::Invoice, 'RE1', invoiceAmount: '100', adjustmentReason: '16E', adjustedAmount: '20', adjustmentTexts: ['Skonto']),
            new RemittanceLine(RemittanceDocumentType::Invoice, 'RE2', adjustmentReason: '1'),
        ], $m->document->lines);
    }

    public function testSegmentsAreReadInTheirSection(): void
    {
        $m = self::read("BGM+481+ZA1+9'DTM+137:20261204:102'NAD+PR+9::9'"
            // a reference, amount or text of the document itself is no adjustment; a party inside a document is not the advice's
            . "DOC+380+RE1'MOA+143:1'RFF+ON:4711'MOA+5:3'FTX+AAI+++Hinweis'NAD+BY+111::9'CTA++:Erika'DTM+263:20261101:102'CUX+2:USD'PAI+::99'"
            . "DOC+380+RE2'MOA+143:2'"
            // after the UNS nothing belongs to the last document any more
            . "UNS+S'MOA+128:3'MOA+52:77'RFF+API:XYZ'DTM+137:20261231:102'NAD+SU+5::9'");
        self::assertNull($m->error);
        $a = $m->document;
        self::assertEquals(new Party('9'), $a->payer);
        self::assertSame([null, null, null, null, null], [$a->buyer, $a->supplier, $a->periodFrom, $a->currency, $a->paymentMeans]);
        self::assertSame('3', $a->totalAmount);
        self::assertEquals([
            new RemittanceLine(RemittanceDocumentType::Invoice, 'RE1', remittedAmount: '1'),
            new RemittanceLine(RemittanceDocumentType::Invoice, 'RE2', remittedAmount: '2'),
        ], $a->lines);
    }

    public function testThePeriodIsComparedByDay(): void
    {
        // the same day in two time zones: as instants the end lies before the start
        $advice = $this->advice();
        $advice->periodFrom = Date::day(new \DateTimeImmutable('2026-11-30', new \DateTimeZone('America/Los_Angeles')));
        $advice->periodTo = Date::day(new \DateTimeImmutable('2026-11-30', new \DateTimeZone('Pacific/Auckland')));
        self::assertStringContainsString("DTM+263:2026113020261130:711'", self::write($advice));
    }

    public function testBlankBuyerIdsDoNotCount(): void
    {
        $advice = $this->advice();
        $advice->lines[0]->buyerIds = ['1', ' ', '2', '', '3', '4', '5'];
        self::assertSame(5, substr_count(self::write($advice), 'RFF+API:'));
    }

    public function testDatesAreDays(): void
    {
        $advice = $this->advice();
        $advice->date = Date::year(2026);
        $advice->lines[0]->date = Date::minute(new \DateTimeImmutable('2026-11-05 10:00'));
        try {
            self::write($advice);
            self::fail('expected 2 problems');
        } catch (ValidationException $e) {
            self::assertSame(['document date must be a day (Date::day)', 'document 1: date must be a day (Date::day)'], $e->problems);
        }
    }

    public function testEmptyAndForeignSegmentsDoNotShadowTheFirstRealOne(): void
    {
        $m = self::read("BGM+481+ZA1+9'BGM+481+ZA2+31'DTM+137:20261204:102'DTM+137:20261205:102'"
            . "FII+RB'FII+RB+2:B'FII+RB+3:C'PAI+::42'PAI+::20'NAD+PE+::92'NAD+PE+7::9'NAD+PE+8::9'CUX+3:USD'CUX+2:EUR'CUX+2:CHF'"
            // an AJT of blanks has no reason; texts of another kind and blank texts are not adjustment texts
            . "DOC+380+RE1'MOA+77:100'AJT+ 'MOA+5:9'FTX+ZZZ+++Fremd'FTX+AAI+++ 'FTX+AAI+++Text'"
            // UNS+D is not the separator before the summary
            . "UNS+D'DOC+381+GS1'MOA+143:5'UNS+S'MOA+128:6'");
        self::assertNull($m->error);
        $a = $m->document;
        self::assertSame(['ZA1', InvoiceFunction::Original, 'EUR'], [$a->number, $a->function, $a->currency]);
        self::assertEquals(self::day('2026-12-04'), $a->date);
        self::assertEquals(new BankAccount('2', 'B'), $a->payeeBank);
        self::assertSame(PaymentMeans::BankTransfer, $a->paymentMeans);
        self::assertSame('7', $a->payee->id);
        self::assertEquals([
            new RemittanceLine(RemittanceDocumentType::Invoice, 'RE1', invoiceAmount: '100', adjustedAmount: '9', adjustmentTexts: ['Text']),
            new RemittanceLine(RemittanceDocumentType::CreditNote, 'GS1', remittedAmount: '5'),
        ], $a->lines);
        self::assertNull($a->lines[0]->adjustmentReason);

        // a document number of blanks is no number
        self::assertInstanceOf(EdifactException::class, self::read("BGM+481+ZA1+9'DTM+137:20261204:102'DOC+380+ 'MOA+77:1'")->error);
    }

    public function testABareUnsEndsTheDocumentsAndAContactOnlyPartyIsKept(): void
    {
        $m = self::read("BGM+481+ZA1+9'DTM+137:20261204:102'NAD+PE'CTA+IC+:Max'NAD+PE+7::9'DOC+380+RE1'MOA+143:1'UNS'MOA+128:3'MOA+52:77'");
        self::assertNull($m->error);
        self::assertSame([null, 'Max'], [$m->document->payee->id, $m->document->payee->contact->name]);
        self::assertEquals([new RemittanceLine(RemittanceDocumentType::Invoice, 'RE1', remittedAmount: '1')], $m->document->lines);
    }

    public function testACurrencyWithoutQualifierIsTheCurrency(): void
    {
        // the guide knows one currency only; another qualifier (3, the target currency) stays skipped
        $m = self::read("BGM+481+ZA1+9'DTM+137:20261204:102'CUX+3:USD'CUX+:EUR'CUX+2:CHF'DOC+380+RE1'MOA+143:1'");
        self::assertNull($m->error);
        self::assertSame('EUR', $m->document->currency);
    }
}

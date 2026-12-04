<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Tests\Profile\Itek42;

use Duesentrieb26\PhpEdifact\Document\AllowanceCharge;
use Duesentrieb26\PhpEdifact\Document\ArticleNumberType;
use Duesentrieb26\PhpEdifact\Document\Date;
use Duesentrieb26\PhpEdifact\Document\DeliveryDate;
use Duesentrieb26\PhpEdifact\Document\DeliveryDateKind;
use Duesentrieb26\PhpEdifact\Document\DeliveryMode;
use Duesentrieb26\PhpEdifact\Document\LineAction;
use Duesentrieb26\PhpEdifact\Document\OrderResponse;
use Duesentrieb26\PhpEdifact\Document\OrderResponseLine;
use Duesentrieb26\PhpEdifact\Document\Party;
use Duesentrieb26\PhpEdifact\Document\Price;
use Duesentrieb26\PhpEdifact\Document\PriceType;
use Duesentrieb26\PhpEdifact\Document\ScheduledDelivery;
use Duesentrieb26\PhpEdifact\Edifact;
use Duesentrieb26\PhpEdifact\Envelope;
use Duesentrieb26\PhpEdifact\Exception\ValidationException;
use Duesentrieb26\PhpEdifact\Profile;
use PHPUnit\Framework\TestCase;

final class OrdrspTranslatorTest extends TestCase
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

    private function response(): OrderResponse
    {
        return new OrderResponse('AB1', self::day('2026-12-01'), isChange: true,
            orderNumber: 'B1', orderDate: self::day('2026-11-25'),
            deliveryDates: [new DeliveryDate(Date::week(2026, 51))], deliveryMode: DeliveryMode::Complete,
            text: 'Kopftext', carrierNote: 'Avis', legalText: 'Es gelten unsere AGB',
            supplierProcessNumber: 'V1', supplierProcessDate: self::day('2026-11-20'), projectNumber: 'O1', projectName: 'Objekt',
            branchNumber: '020', collectiveOrderNumber: 'S1',
            supplier: new Party('1'), supplierRegistrationNumber: 'HRB 1', buyer: new Party('2'), consignee: new Party('4'),
            currency: 'EUR', transportMode: '3', deliveryTerms: 'DDP',
            allowances: [new AllowanceCharge(amount: '9.90')],
            lines: [new OrderResponseLine('10', '5', articleNumber: '900112', action: LineAction::QuantityChanged,
                texts: ['Hinweis'],
                deliveryDates: [
                    new DeliveryDate(self::day('2026-12-08'), DeliveryDateKind::Despatch),
                    new DeliveryDate(self::day('2026-12-09'), DeliveryDateKind::Earliest),
                    new DeliveryDate(Date::week(2026, 51), DeliveryDateKind::Latest),
                ],
                prices: [new Price('10.00', PriceType::Net), new Price('12.50')],
                orderLineNumber: '100', netMultiplier: '0.75',
                allowances: [new AllowanceCharge(percent: '3.00', code: 'ZZZ', description: 'Sonderrabatt')],
                schedule: [new ScheduledDelivery('2', 'PCE', new DeliveryDate(self::day('2026-12-08')))])],
        );
    }

    public function testWritesItek42(): void
    {
        $out = (new Edifact())->write([$this->response()], Profile::itek42(), new Envelope('S', 'R', '1'));
        self::assertStringContainsString("UNH+1+ORDRSP:D:96B:UN:ITEK42'", $out);
        self::assertSame(
            "BGM+231+AB1+4'DTM+137:20261201:102'IMD+++VL'FTX+ORI+++Kopftext'FTX+DIN+++Avis'FTX+OSI+++Es gelten unsere AGB'"
            . "RFF+ACE:V1'DTM+171:20261120:102'RFF+AEP:O1'RFF+AFO:Objekt'RFF+ON:B1'DTM+171:20261125:102'"
            . "NAD+SU+1::9'RFF+XA:HRB 1'NAD+WS+2::9'NAD+DP+4::9'CUX+2:EUR'ALC+A++++FI'MOA+8:9,90'"
            . "LIN+10+6+900112:MF'IMD+++ZU:::Hinweis'QTY+12:5:PCE'DTM+133:20261208:102'DTM+64:20261209:102'DTM+63:202651:616'"
            . "PRI+NTP:10,00:::1:PCE'PRI+GRP:12,50:::1:PCE'RFF+ON:B1:100'"     // order number from the header: mandatory per line in 4.2
            . "ALC+A++++SF'PCD+1:0,75'ALC+A++++ZZZ:::Sonderrabatt'PCD+3:3,00'SCC+22'QTY+11:2:PCE'DTM+2:20261208:102'UNS+S'",
            self::body($out),
        );
    }

    public function testSameResponseInItek35(): void
    {
        $out = (new Edifact())->write([$this->response()], Profile::itek35(), new Envelope('S', 'R', '1'));
        self::assertSame(
            "BGM+231+AB1+4'DTM+4:20261201:102'DTM+2:202651:616'IMD+++VL::89'RFF+VN:B1'FTX+ORI+++Kopftext'FTX+DIN+++Avis'"
            . "RFF+ACD:S1'RFF+AAS:020'RFF+AEP:O1'RFF+AFO:Objekt'RFF+ACE:V1'"
            . "NAD+SU+1::9'RFF+XA:HRB 1'NAD+WS+2::9'CUX+2:EUR'TOD+6++DDP'ALC+A++++FI'MOA+8:9,90'TDT+13++3'"
            . "LIN+10+6+900112:MF'IMD+++ZU:::Hinweis'QTY+12:5:PCE'DTM+133:20261208:102'"
            . "PRI+NTP:10,00:::1:PCE'PRI+GRP:12,50:::1:PCE'RFF+VN:B1'RFF+LI:100'"
            . "ALC+A++++SF'PCD+1:0,75'ALC+A++++ZZZ:::Sonderrabatt'PCD+3:3,00'SCC+22'QTY+11:2:PCE'DTM+2:20261208:102'UNS+S'",
            self::body($out),
        );
    }

    public function testReadsGuideExampleAndSurvivesRoundTrip(): void
    {
        $edifact = new Edifact();
        $first = $edifact->read(file_get_contents(__DIR__ . '/../../fixtures/itek42/ordrsp-guide.edi'));
        self::assertTrue($first->envelope->test);
        $m = $first->messages[0];
        self::assertNull($m->error);
        self::assertSame('ITEK42', $m->profile);
        $r = $m->document;
        self::assertTrue($r->isChange);
        self::assertEquals(self::day('2014-10-15'), $r->date);
        self::assertSame('Hier steht ein Text aufgrund von gesetzlichen Anforderungen', $r->legalText);
        self::assertEquals(self::day('2015-10-15'), $r->supplierProcessDate);
        self::assertEquals(self::day('2015-09-13'), $r->projectDate);
        self::assertSame('Objektbezeichung Textbeispiel Weitere Stellen', $r->projectName);
        self::assertSame('1', $r->orderNumber);
        self::assertEquals(self::day('2015-10-13'), $r->orderDate);
        self::assertSame('1', $r->supplierRegistrationNumber);
        self::assertSame('Max Mustermann', $r->supplier->contact->name);
        self::assertNotNull($r->consignee);
        self::assertEquals([new AllowanceCharge(percent: '9', amount: '9', code: 'FI')], $r->allowances);
        $l = $r->lines[0];
        self::assertSame(LineAction::QuantityChanged, $l->action);
        self::assertEquals([new DeliveryDate(self::day('2014-10-15'))], $l->deliveryDates);
        self::assertTrue($l->deliveryDateUnknown);
        self::assertSame('1', $l->orderNumber);
        self::assertSame('1', $l->orderLineNumber);
        self::assertSame('9', $l->netMultiplier);
        self::assertEquals([new AllowanceCharge(percent: '9', amount: '9', code: 'ZZZ', description: 'Beschreibung der Kondition')], $l->allowances);
        self::assertEquals([new ScheduledDelivery('9', 'CMK', new DeliveryDate(self::day('2014-10-15')))], $l->schedule);

        $again = $edifact->read($edifact->write([$r], Profile::itek42(), $first->envelope));
        self::assertNull($again->messages[0]->error);
        self::assertEquals($r, $again->messages[0]->document);
    }

    public function testRulesOfItek42(): void
    {
        $prices = [new Price('1.00'), new Price('2.00'), new Price('3.00')];
        $allowances = [new AllowanceCharge(percent: '1'), new AllowanceCharge(percent: '2'), new AllowanceCharge(percent: '3')];
        $cases = [
            // order number without order date, 3 header allowances, line number not numeric, no article number, 3 prices
            5 => new OrderResponse('AB1', self::day('2026-12-01'), orderNumber: 'B1', allowances: $allowances, lines: [
                new OrderResponseLine('A1', '1', specification: 'Sonderteil', prices: $prices),
            ]),
            // no order number anywhere: RFF+ON is mandatory per line
            1 => new OrderResponse('AB1', self::day('2026-12-01'), lines: [new OrderResponseLine('1', '1', articleNumber: 'A1')]),
        ];
        foreach ($cases as $expected => $response) {
            try {
                (new Edifact())->write([$response], Profile::itek42(), new Envelope('S', 'R', '1'));
                self::fail('expected ValidationException');
            } catch (ValidationException $e) {
                self::assertCount($expected, $e->problems, $e->getMessage());
            }
        }
    }

    public function testCodesAndCountsTheGuideDoesNotKnowAreProblems(): void
    {
        $day = self::day('2026-12-08');
        $response = new OrderResponse('AB1', self::day('2026-12-01'), orderNumber: 'B1', orderDate: self::day('2026-11-30'), lines: [
            new OrderResponseLine('1', '1', articleNumber: 'A1', articleNumberType: ArticleNumberType::Base,
                deliveryDates: array_fill(0, 4, new DeliveryDate($day)),
                schedule: [new ScheduledDelivery('1', 'PCE', new DeliveryDate($day, DeliveryDateKind::Fixed))]),
        ]);
        self::assertSame([
            'line 1: base article numbers (BA) exist only in ORDERS of ITEK 4.2',
            'line 1: ITEK 4.2 allows at most 3 delivery dates',
            'line 1: partial delivery 1: needs a delivery date (2) or a despatch date (133)',
        ], self::problems($response, Profile::itek42()));
        self::assertSame([
            'line 1: base article numbers (BA) exist only in ORDERS of ITEK 4.2',
            'line 1: partial delivery 1: needs a delivery date (2) or a despatch date (133)',
        ], self::problems($response, Profile::itek35()));
    }

    /** @return list<string> the problems the profile reports for the document */
    private static function problems(object $document, Profile $profile): array
    {
        try {
            (new Edifact())->write([$document], $profile, new Envelope('S', 'R', '1'));
        } catch (ValidationException $e) {
            return $e->problems;
        }

        return [];
    }
}

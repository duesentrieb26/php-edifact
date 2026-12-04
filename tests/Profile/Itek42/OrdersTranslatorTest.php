<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Tests\Profile\Itek42;

use Duesentrieb26\PhpEdifact\Document\AllowanceCharge;
use Duesentrieb26\PhpEdifact\Document\ArticleNumberType;
use Duesentrieb26\PhpEdifact\Document\Date;
use Duesentrieb26\PhpEdifact\Document\DeliveryDate;
use Duesentrieb26\PhpEdifact\Document\DeliveryDateKind;
use Duesentrieb26\PhpEdifact\Document\DeliveryMode;
use Duesentrieb26\PhpEdifact\Document\Order;
use Duesentrieb26\PhpEdifact\Document\OrderLine;
use Duesentrieb26\PhpEdifact\Document\OrderType;
use Duesentrieb26\PhpEdifact\Document\Party;
use Duesentrieb26\PhpEdifact\Document\Price;
use Duesentrieb26\PhpEdifact\Edifact;
use Duesentrieb26\PhpEdifact\Envelope;
use Duesentrieb26\PhpEdifact\Exception\ValidationException;
use Duesentrieb26\PhpEdifact\Profile;
use PHPUnit\Framework\TestCase;

final class OrdersTranslatorTest extends TestCase
{
    private function order(): Order
    {
        return new Order('4711', OrderType::Stock, Date::day(new \DateTimeImmutable('2026-12-01')),
            deliveryDates: [
                new DeliveryDate(Date::day(new \DateTimeImmutable('2026-12-08')), DeliveryDateKind::Earliest),
                new DeliveryDate(Date::week(2026, 51), DeliveryDateKind::Latest),
            ],
            deliveryMode: DeliveryMode::Express, branchNumber: '020', collectiveOrderNumber: 'S1',
            supplier: new Party('4012345100006'), buyer: new Party('4012345200010'),
            consignee: new Party('4012345200027', names: ['Lager Nord'], street: 'Hafenstr. 1', city: 'Kiel', postcode: '24103', country: 'DE'),
            currency: 'EUR', transportMode: '3', deliveryTerms: 'ZZZ',
            lines: [new OrderLine('10', '5', articleNumber: '900109', texts: ['Besten Dank !'],
                variantArticleNumber: '4711_A123', features: ['FARBE' => 'RAL9016'],
                price: new Price('12.50'), quoteNumber: 'A-1', supplierLineNumber: '100')],
        );
    }

    public function testWritesItek42(): void
    {
        $out = (new Edifact())->write([$this->order()], Profile::itek42(), new Envelope('S', 'R', '1'));
        self::assertStringContainsString(
            "UNH+1+ORDERS:D:96B:UN:ITEK42'BGM+120+4711'DTM+137:20261201:102'DTM+64:20261208:102'DTM+63:202651:616'"
            . "IMD+++EL'RFF+ACD:S1'NAD+SU+4012345100006::9'NAD+WS+4012345200010::9'NAD+DP+4012345200027::9++Lager Nord+Hafenstr. 1+Kiel++24103+DE'CUX+2:EUR'"
            . "LIN+10++900109:MF'PIA+1+4711_A123:GA'IMD+++ZU:::Besten Dank !'IMD+++M:::FARBE:RAL9016'"
            . "QTY+12:5:PCE'PRI+GRP:12,50:::1:PCE'RFF+LI:100'RFF+AAG:A-1'UNS+S'UNT+21+1'",
            $out,
        );
    }

    public function testSameOrderInItek35DiffersOnlyWhereTheGuidesDiffer(): void
    {
        $out = (new Edifact())->write([$this->order()], Profile::itek35(), new Envelope('S', 'R', '1'));
        self::assertStringContainsString(
            "UNH+1+ORDERS:D:96B:UN:ITEK35'BGM+120+4711'DTM+4:20261201:102'"
            . "IMD+++EL::89'RFF+AAS:020'RFF+ACD:S1'NAD+SU+4012345100006::9'NAD+WS+4012345200010::9'CUX+2:EUR'"
            . "TDT+13++3'TOD+6++ZZZ'"
            . "LIN+10++900109:MF'PIA+1+4711_A123:GA::89'IMD+++ZU::89:Besten Dank !'IMD+++M::89:FARBE:RAL9016'"
            . "QTY+12:5:PCE'PRI+GRP:12,50:::1:PCE'RFF+LI:100'UNS+S'UNT+20+1'",
            $out,
        );
    }

    public function testReadsGuideExampleAndSurvivesRoundTrip(): void
    {
        $edifact = new Edifact();
        $first = $edifact->read(file_get_contents(__DIR__ . '/../../fixtures/itek42/orders-guide.edi'));
        $m = $first->messages[0];
        self::assertNull($m->error);
        self::assertSame('ITEK42', $m->profile);
        self::assertSame(OrderType::Stock, $m->document->type);
        self::assertEquals(Date::day(new \DateTimeImmutable('2014-10-15')), $m->document->date);
        self::assertEquals([new DeliveryDate(Date::minute(new \DateTimeImmutable('2014-10-16 08:00')))], $m->document->deliveryDates);
        self::assertNotNull($m->document->consignee);
        self::assertSame('DKK', $m->document->currency);
        self::assertEquals([new AllowanceCharge(percent: '9', amount: '9')], $m->document->allowances);
        $line = $m->document->lines[0];
        self::assertSame(ArticleNumberType::Base, $line->articleNumberType);
        self::assertSame('11111', $line->variantArticleNumber);
        self::assertSame('Generierter Text Generierter Text Generi', $line->generatedText);
        self::assertSame(['MerkmalsID' => 'Merkmalswert'], $line->features);
        self::assertSame('1', $line->supplierProcessNumber);
        self::assertSame('1', $line->supplierProcessLine);
        $again = $edifact->read($edifact->write([$m->document], Profile::itek42(), $first->envelope));
        self::assertNull($again->messages[0]->error);
        self::assertEquals($m->document, $again->messages[0]->document);
    }

    public function testItek42OnlyRules(): void
    {
        $order = new Order('4711', OrderType::DropShipment, Date::day(new \DateTimeImmutable('2026-12-01')),
            buyer: new Party('1'),
            allowances: [new AllowanceCharge(percent: '1'), new AllowanceCharge(percent: '2'), new AllowanceCharge(percent: '3')],
            lines: [new OrderLine('A10', '1', articleNumber: '900109', price: new Price('1.00'))]);
        try {
            (new Edifact())->write([$order], Profile::itek42(), new Envelope('S', 'R', '1'));
            self::fail('expected ValidationException');
        } catch (ValidationException $e) {
            // shipTo missing for 126, more than 2 allowances, line number not numeric, price without currency
            self::assertCount(4, $e->problems, $e->getMessage());
        }
    }

    public function testMandatoryPartiesOfItek42(): void
    {
        $day = Date::day(new \DateTimeImmutable('2026-12-01'));
        $line = new OrderLine('10', '1', articleNumber: '900109');
        $cases = [
            // supplier without id, neither buyer nor consignee, ship-to without name and address
            3 => new Order('4711', OrderType::DropShipment, $day, supplier: new Party(names: ['Nur Name']), shipTo: new Party('77'), lines: [$line]),
            // consignee without name and address
            1 => new Order('4711', OrderType::Stock, $day, consignee: new Party('1'), lines: [$line]),
        ];
        foreach ($cases as $expected => $order) {
            try {
                (new Edifact())->write([$order], Profile::itek42(), new Envelope('S', 'R', '1'));
                self::fail('expected ValidationException');
            } catch (ValidationException $e) {
                self::assertCount($expected, $e->problems, $e->getMessage());
            }
        }
    }

    public function testLineLimitsOfItek42(): void
    {
        $features = [];
        for ($i = 1; $i <= 80; $i++) {
            $features["F$i"] = 'x';
        }
        $order = new Order('4711', OrderType::Stock, Date::day(new \DateTimeImmutable('2026-12-01')), buyer: new Party('1'), lines: [
            new OrderLine('10', '1', articleNumber: '900109', features: $features,
                supplierLineNumber: '1', quoteNumber: '2', supplierProcessNumber: '3',
                allowances: [new AllowanceCharge(percent: '1'), new AllowanceCharge(percent: '2'), new AllowanceCharge(percent: '3')]),
        ]);
        try {
            (new Edifact())->write([$order], Profile::itek42(), new Envelope('S', 'R', '1'));
            self::fail('expected ValidationException');
        } catch (ValidationException $e) {
            // more than 79 features, more than 2 references, more than 2 allowances
            self::assertCount(3, $e->problems, $e->getMessage());
        }
    }

    public function testItek42OnlyOrderTypeIsAcceptedHereAndRejectedInItek35(): void
    {
        $order = new Order('4711', OrderType::QuickPick, Date::day(new \DateTimeImmutable('2026-12-01')),
            buyer: new Party('1'),
            lines: [new OrderLine('10', '1', articleNumber: '900109', articleNumberType: ArticleNumberType::Base)]);
        $out = (new Edifact())->write([$order], Profile::itek42(), new Envelope('S', 'R', '1'));
        self::assertStringContainsString("BGM+YSR+4711'", $out);
        self::assertStringContainsString("LIN+10++900109:BA'", $out);
        $this->expectException(ValidationException::class);
        (new Edifact())->write([$order], Profile::itek35(), new Envelope('S', 'R', '1'));
    }

    public function testAThirdDeliveryDateIsAProblemNotDropped(): void
    {
        $day = Date::day(new \DateTimeImmutable('2026-12-08'));
        $dates = [new DeliveryDate($day, DeliveryDateKind::Earliest), new DeliveryDate($day, DeliveryDateKind::Latest), new DeliveryDate($day, DeliveryDateKind::Fixed)];
        $order = $this->order();
        $order->deliveryDates = $dates;
        $order->lines[0]->deliveryDates = $dates;
        try {
            (new Edifact())->write([$order], Profile::itek42(), new Envelope('S', 'R', '1'));
            self::fail('expected ValidationException');
        } catch (ValidationException $e) {
            self::assertSame(
                ['ITEK 4.2 allows at most 2 delivery dates for the order', 'line 10: ITEK 4.2 allows at most 2 delivery dates'],
                $e->problems,
            );
        }
    }
}

<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Tests\Profile\Itek42;

use Duesentrieb26\PhpEdifact\Document\ArticleNumberType;
use Duesentrieb26\PhpEdifact\Document\Date;
use Duesentrieb26\PhpEdifact\Document\DeliveryDate;
use Duesentrieb26\PhpEdifact\Document\DeliveryDateKind;
use Duesentrieb26\PhpEdifact\Document\DespatchAdvice;
use Duesentrieb26\PhpEdifact\Document\DespatchAdviceType;
use Duesentrieb26\PhpEdifact\Document\DespatchLine;
use Duesentrieb26\PhpEdifact\Document\Measurement;
use Duesentrieb26\PhpEdifact\Document\Package;
use Duesentrieb26\PhpEdifact\Document\PackageIdType;
use Duesentrieb26\PhpEdifact\Document\Party;
use Duesentrieb26\PhpEdifact\Document\QuantityVariance;
use Duesentrieb26\PhpEdifact\Document\VarianceReason;
use Duesentrieb26\PhpEdifact\Edifact;
use Duesentrieb26\PhpEdifact\Envelope;
use Duesentrieb26\PhpEdifact\Exception\ValidationException;
use Duesentrieb26\PhpEdifact\Profile;
use PHPUnit\Framework\TestCase;

final class DesadvTranslatorTest extends TestCase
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
        $advice = new DespatchAdvice('LS1', self::day('2026-12-01'), DespatchAdviceType::DeliveryNote,
            deliveryDates: [new DeliveryDate(self::day('2026-12-03'), DeliveryDateKind::Earliest)],
            supplier: new Party('1', additionalId: 'K-77'), supplierRegistrationNumber: 'WEEE 1',
            buyer: new Party('2'), carrier: new Party(names: ['Spedition Muster']),
            deliveryTerms: 'DDP', shipmentNumber: 'S1', transportMode: '30', transportMeans: '31',
            packages: [
                new Package('1', 'PN', returnable: true,
                    measurements: [new Measurement('BW', '12.5', 'KGM'), new Measurement('HT', '80', 'CMT')],
                    identifier: 'P-1', identifierType: PackageIdType::Supplier,
                    packages: [new Package('1', 'CT', identifier: '00343107380000001051', lines: [
                        new DespatchLine('1', '5', articleNumber: '900112', batchNumbers: ['B1'],
                            serialNumbers: ['S1', 'S2', 'S3', 'S4', 'S5', 'S6'], texts: ['Hinweis'],
                            orderNumber: 'B1', orderLineNumber: '100', orderDate: self::day('2026-11-20'),
                            deliveryNoteNumber: 'LS1', deliveryNoteLineNumber: '1', deliveryDate: self::day('2026-12-05'),
                            variance: new QuantityVariance('2', VarianceReason::PartialBackorder, Date::week(2026, 51))),
                    ])]),
                new Package(lines: [new DespatchLine('2', '1', articleNumber: 'A2', orderNumber: 'B1',
                    variance: new QuantityVariance('1', VarianceReason::OverDelivery))]),
            ],
        );
        $out = (new Edifact())->write([$advice], Profile::itek42(), new Envelope('S', 'R', '1'));
        self::assertStringContainsString("UNH+1+DESADV:D:96B:UN:ITEK42'", $out);
        self::assertSame(
            "BGM+270+LS1'DTM+137:20261201:102'DTM+64:20261203:102'"
            . "NAD+CA+++Spedition Muster'NAD+SU+1::9'RFF+XA:WEEE 1'RFF+API:K-77'NAD+WS+2::9'TDT+13+S1+30+31'"
            . "CPS+1'PAC+1++PN++:3'MEA+AAE+BW+KGM:12,5'MEA+AAE+HT+CMT:80'PCI+12'GIN+ML+P-1'"
            . "CPS+2+1'PAC+1++CT'PCI+33E'GIN+BJ+00343107380000001051'"
            . "LIN+1++900112:MF'PIA+1+B1:NB+S1:SN+S2:SN+S3:SN+S4:SN'PIA+1+S5:SN+S6:SN'IMD+++ZU:::Hinweis'QTY+12:5:PCE'"
            . "RFF+ON:B1:100'DTM+171:20261120:102'RFF+AAJ:LS1:1'QVR+2:12+BP'DTM+58E:202651:616'"
            . "CPS+3'LIN+2++A2:MF'QTY+12:1:PCE'RFF+ON:B1'QVR+1:12+AC'",
            self::body($out),
        );
    }

    public function testReadsGuideExampleAndSurvivesRoundTrip(): void
    {
        $edifact = new Edifact();
        $first = $edifact->read(file_get_contents(__DIR__ . '/../../fixtures/itek42/desadv-guide.edi'));
        $m = $first->messages[0];
        self::assertNull($m->error);
        self::assertSame('ITEK42', $m->profile);
        $a = $m->document;
        self::assertEquals([new DeliveryDate(self::day('2014-10-13'), DeliveryDateKind::Despatch)], $a->deliveryDates);
        self::assertSame('12345', $a->carrier->additionalId);
        self::assertSame('AN', $a->supplierRegistrationNumber);
        self::assertNull($a->supplier->additionalId);
        self::assertSame('Max Mustermann', $a->consignee->contact->name);
        self::assertSame('AN37', $a->shipmentNumber);
        $package = $a->packages[0];
        self::assertSame('9', $package->quantity);
        self::assertTrue($package->returnable);
        self::assertEquals([new Measurement('AAI', '50', 'CMK')], $package->measurements);
        self::assertSame('11111', $package->identifier);
        $line = $package->lines[0];
        self::assertSame(['12345', '12345', '12345', '12345', '12345'], $line->batchNumbers);
        self::assertSame('Musterartikel Musterartikel Musterartike', $line->specification);
        self::assertSame('1', $line->orderNumber);
        self::assertSame('1', $line->orderLineNumber);
        self::assertEquals(self::day('2015-03-23'), $line->orderDate);
        self::assertSame('1', $line->deliveryNoteLineNumber);
        self::assertEquals(self::day('2015-03-23'), $line->deliveryNoteDate);
        self::assertEquals(new QuantityVariance('9', VarianceReason::PartialBackorder, self::day('2014-10-14')), $line->variance);

        $again = $edifact->read($edifact->write([$a], Profile::itek42(), $first->envelope));
        self::assertNull($again->messages[0]->error);
        self::assertEquals($a, $again->messages[0]->document);
    }

    public function testMandatoryDataOfItek42(): void
    {
        // supplier, buyer, delivery date, transport mode and means, order number of the line
        $packages = [new Package(lines: [new DespatchLine('1', '1', articleNumber: 'A1')])];
        foreach ([
            new DespatchAdvice('LS1', self::day('2026-12-01'), packages: $packages),
            new DespatchAdvice('LS1', self::day('2026-12-01'), supplier: new Party(), buyer: new Party(' '), packages: $packages),   // empty parties count as missing
        ] as $advice) {
            try {
                (new Edifact())->write([$advice], Profile::itek42(), new Envelope('S', 'R', '1'));
                self::fail('expected ValidationException');
            } catch (ValidationException $e) {
                self::assertCount(5, $e->problems, $e->getMessage());
            }
        }
    }

    public function testWhatTheGuideMakesMandatoryOrLimits(): void
    {
        $day = self::day('2026-12-03');
        $advice = new DespatchAdvice('LS1', self::day('2026-12-01'),
            deliveryDates: [new DeliveryDate($day, DeliveryDateKind::Despatch), new DeliveryDate($day, DeliveryDateKind::Fixed),
                new DeliveryDate($day, DeliveryDateKind::Latest), new DeliveryDate($day, DeliveryDateKind::Earliest)],
            supplier: new Party('1'), buyer: new Party('2'), transportMode: '30', transportMeans: '31',
            packages: [new Package('1', lines: [
                new DespatchLine('1', '1', articleNumber: 'A1', articleNumberType: ArticleNumberType::Base, orderNumber: 'B1'),
                new DespatchLine('2', '1', specification: 'Sonderteil', orderNumber: 'B1'),
            ])],
        );
        self::assertSame([
            'ITEK 4.2 allows at most 3 despatch/delivery dates',
            'package 1: the type of package is required',
            'line 1: base article numbers (BA) exist only in ORDERS of ITEK 4.2',
            'line 2: article number is required',
        ], self::problems($advice, Profile::itek42()));
        // ITEK 3.5 knows neither limit nor these mandatory fields, but no base article numbers either
        self::assertSame(['line 1: base article numbers (BA) exist only in ORDERS of ITEK 4.2'], self::problems($advice, Profile::itek35()));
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

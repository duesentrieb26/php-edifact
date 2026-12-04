<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Tests\Profile\Itek35;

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
    private const FORK = __DIR__ . '/../../fixtures/itek35/desadv-fork.edi';

    private static function day(string $date): Date
    {
        return Date::day(new \DateTimeImmutable($date));
    }

    /** The message body from BGM up to, not including, UNT. DESADV has no UNS. */
    private static function body(string $text): string
    {
        $from = strpos($text, 'BGM+');

        return substr($text, $from, strpos($text, "'UNT+") + 1 - $from);
    }

    public function testReadsWhatTheForkWrites(): void
    {
        $m = (new Edifact())->read(file_get_contents(self::FORK))->messages[0];
        self::assertNull($m->error);
        $a = $m->document;
        self::assertInstanceOf(DespatchAdvice::class, $a);
        self::assertSame('LS123456789', $a->number);
        self::assertSame(DespatchAdviceType::DespatchAdvice, $a->type);
        self::assertEquals(self::day('2026-11-25'), $a->date);
        self::assertEquals([
            new DeliveryDate(self::day('2026-11-25'), DeliveryDateKind::Despatch),
            new DeliveryDate(self::day('2026-11-26'), DeliveryDateKind::Fixed),
        ], $a->deliveryDates);
        self::assertSame(['Muster GmbH'], $a->supplier->names);
        self::assertSame('city WS', $a->buyer->city);
        self::assertSame('John Doe', $a->shipTo->contact->name);
        self::assertSame('+49123456789-11', $a->shipTo->contact->fax);
        self::assertSame('16789', $a->shipmentNumber);
        self::assertSame('30', $a->transportMode);
        self::assertSame('31S', $a->transportMeans);

        self::assertCount(1, $a->packages);
        $top = $a->packages[0];
        self::assertSame('2', $top->quantity);
        self::assertSame('PN', $top->type);
        self::assertEquals([new Measurement('BW', '1426.56', 'KGM')], $top->measurements);
        self::assertSame([], $top->lines);
        self::assertCount(2, $top->packages);

        [$carton, $pallet] = $top->packages;
        self::assertSame('CT', $carton->type);
        self::assertSame('00343107380000001051', $carton->identifier);
        self::assertSame(PackageIdType::Sscc, $carton->identifierType);
        self::assertCount(2, $carton->lines);
        self::assertCount(1, $pallet->lines);
        $line = $carton->lines[0];
        self::assertSame('1', $line->number);
        self::assertSame('8290123XX', $line->articleNumber);
        self::assertSame('3', $line->quantity);
        self::assertSame('123456789', $line->orderNumber);
        self::assertSame('10', $line->orderLineNumber);
        self::assertSame('123444', $line->deliveryNoteNumber);
        self::assertSame('10', $line->deliveryNoteLineNumber);
        self::assertEquals(self::day('2026-12-05'), $line->deliveryDate);
        self::assertSame(ArticleNumberType::Gtin, $carton->lines[1]->articleNumberType);
    }

    public function testWritesExactlyWhatTheForkWrites(): void
    {
        $edifact = new Edifact();
        $text = file_get_contents(self::FORK);
        $ic = $edifact->read($text);
        $out = $edifact->write([$ic->messages[0]->document], Profile::itek35(), $ic->envelope);
        self::assertSame(self::body($text), self::body($out));
        self::assertStringContainsString("UNT+42+1'", $out);
    }

    private function advice(): DespatchAdvice
    {
        return new DespatchAdvice('LS1', self::day('2026-12-01'), DespatchAdviceType::DeliveryNote,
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
                            orderNumber: 'B1', orderLineNumber: '100', deliveryNoteNumber: 'LS1', deliveryNoteLineNumber: '1',
                            deliveryDate: self::day('2026-12-05'),
                            variance: new QuantityVariance('2', VarianceReason::PartialBackorder, Date::week(2026, 51))),
                    ])]),
                // no packaging information at all: one level that only holds lines
                new Package(lines: [new DespatchLine('2', '1', articleNumber: 'A2', variance: new QuantityVariance('1', VarianceReason::OverDelivery))]),
            ],
        );
    }

    public function testWritesNestedPackagesBatchesSerialsAndVariances(): void
    {
        $edifact = new Edifact();
        $out = $edifact->write([$this->advice()], Profile::itek35(), new Envelope('S', 'R', '1'));
        self::assertSame(
            "BGM+270+LS1'DTM+137:20261201:102'DTM+64:20261203:102'"
            . "NAD+SU+1::9'RFF+XA:WEEE 1'RFF+API:K-77'NAD+WS+2::9'NAD+CA+++Spedition Muster'TOD+6++DDP'TDT+13+S1+30+31'"
            . "CPS+1'PAC+1++PN++:3'MEA+AAE+BW+KGM:12,5'MEA+AAE+HT+CMT:80'PCI+12'GIN+ML+P-1'"
            . "CPS+2+1'PAC+1++CT'PCI+33E'GIN+BJ+00343107380000001051'"
            . "LIN+1++900112:MF'PIA+1+B1:NB::89+S1:SN::89+S2:SN::89+S3:SN::89+S4:SN::89'PIA+1+S5:SN::89+S6:SN::89'"
            . "IMD+++ZU:::Hinweis'QTY+12:5:PCE'RFF+VN:B1'RFF+LI:100'RFF+AAJ:LS1'RFF+FI:1'DTM+2:20261205:102'"
            . "QVR+2:21+BP'DTM+58E:202651:616'"
            . "CPS+3'LIN+2++A2:MF'QTY+12:1:PCE'QVR+1:21+AC'",
            self::body($out),
        );
        self::assertEquals($this->advice(), $edifact->read($out)->messages[0]->document);
    }

    /** The fork's two ways in one message: lines directly in the shipment (addItem) and lines in a package (addPackage). */
    public function testLooseLinesAndPackedLinesShareOneAdvice(): void
    {
        $advice = new DespatchAdvice('LS1', self::day('2026-12-01'), supplier: new Party('1'), packages: [
            new Package('1', 'PN', lines: [
                new DespatchLine('1', '2', articleNumber: 'A1', orderNumber: 'B1', orderLineNumber: '10', deliveryDate: self::day('2026-12-05')),
            ], packages: [
                new Package('1', 'CT', identifier: '00343107380000001051', lines: [new DespatchLine('2', '3', articleNumber: 'A2')]),
            ]),
        ]);
        $edifact = new Edifact();
        $out = $edifact->write([$advice], Profile::itek35(), new Envelope('S', 'R', '1'));
        self::assertSame(
            "BGM+351+LS1'DTM+137:20261201:102'NAD+SU+1::9'"
            . "CPS+1'PAC+1++PN'LIN+1++A1:MF'QTY+12:2:PCE'RFF+VN:B1'RFF+LI:10'DTM+2:20261205:102'"
            . "CPS+2+1'PAC+1++CT'PCI+33E'GIN+BJ+00343107380000001051'LIN+2++A2:MF'QTY+12:3:PCE'",
            self::body($out),
        );
        self::assertEquals($advice, $edifact->read($out)->messages[0]->document);
    }

    public function testReadingKeepsLinesWithoutPackageAndPackagesWithUnknownParent(): void
    {
        $text = "UNB+UNOC:3+S+R+261130:1015+1'UNH+1+DESADV:D:96B:UN:ITEK35'BGM+351+L1'DTM+137:20261201:102'"
            . "LIN+1++A1:MF'QTY+12:1:PCE'CPS+5+99'LIN+2++A2:MF'QTY+12:2:PCE'UNT+9+1'UNZ+1+1'";
        $m = (new Edifact())->read($text)->messages[0];
        self::assertNull($m->error);
        self::assertCount(2, $m->document->packages);
        self::assertSame('A1', $m->document->packages[0]->lines[0]->articleNumber);
        self::assertSame('A2', $m->document->packages[1]->lines[0]->articleNumber);
    }

    public function testCollectsProblems(): void
    {
        $cases = [
            2 => new DespatchAdvice('', self::day('2026-12-01')),                                   // number missing, no package
            3 => new DespatchAdvice('LS1', self::day('2026-12-01'), packages: [                     // type without quantity; line: bad quantity, no article
                new Package(type: 'CT', lines: [new DespatchLine('1', 'x')]),
            ]),
        ];
        foreach ($cases as $expected => $advice) {
            try {
                (new Edifact())->write([$advice], Profile::itek35(), new Envelope('S', 'R', '1'));
                self::fail('expected ValidationException');
            } catch (ValidationException $e) {
                self::assertCount($expected, $e->problems, $e->getMessage());
            }
        }
    }

    public function testSecondPacInALevelBecomesAChildPackage(): void
    {
        // the form of the 3.5 guide example: a pallet (with SSCC and weight) holding 20 cartons, in one CPS level
        $text = "UNB+UNOC:3+S+R+261130:1015+1'UNH+1+DESADV:D:96B:UN:ITEK35'BGM+351+L1'DTM+137:20261201:102'"
            . "CPS+1'CPS+2+1'PAC+1++PN'MEA+AAE+BW+KGM:263,2'PCI+33E'GIN+BJ+00343107380000001051'PAC+20++CT'"
            . "LIN+1++4310738000152:EN'QTY+12:20:PCE'QTY+21:25:PCE'UNT+14+1'UNZ+1+1'";
        $m = (new Edifact())->read($text)->messages[0];
        self::assertNull($m->error);
        $pallet = $m->document->packages[0]->packages[0];
        self::assertSame(['1', 'PN', '00343107380000001051'], [$pallet->quantity, $pallet->type, $pallet->identifier]);
        self::assertEquals([new Measurement('BW', '263.2', 'KGM')], $pallet->measurements);
        self::assertSame([], $pallet->lines);
        $cartons = $pallet->packages[0];
        self::assertSame(['20', 'CT', null], [$cartons->quantity, $cartons->type, $cartons->identifier]);
        self::assertSame('20', $cartons->lines[0]->quantity);          // QTY+21 (ordered) is not the delivered quantity
    }

    public function testMeasurementsAndIdentifierNeedAPackage(): void
    {
        $advice = new DespatchAdvice('LS1', self::day('2026-12-01'), packages: [
            new Package(measurements: [new Measurement('BW', '12.5', 'KGM')], identifier: '0034', lines: [new DespatchLine('1', '1', articleNumber: 'A1')]),
        ]);
        try {
            (new Edifact())->write([$advice], Profile::itek35(), new Envelope('S', 'R', '1'));
            self::fail('expected ValidationException');
        } catch (ValidationException $e) {
            self::assertCount(1, $e->problems, $e->getMessage());
        }
    }

    public function testRegistrationNumberIsTheSuppliersOnlyAfterTheSupplier(): void
    {
        $read = static fn (string $type, string $body) => (new Edifact())->read(
            "UNB+UNOC:3+S+R+261130:1015+1'UNH+1+$type:D:96B:UN:ITEK35'" . $body . "UNT+" . (substr_count($body, "'") + 2) . "+1'UNZ+1+1'",
        )->messages[0]->document;
        $head = "BGM+351+LS1'DTM+137:20261201:102'";
        $line = "CPS+1'LIN+1++A1:MF'QTY+12:1:PCE'";
        self::assertSame('REG', $read('DESADV', $head . "NAD+SU+1::9'RFF+XA:REG'NAD+WS+2::9'" . $line)->supplierRegistrationNumber);
        self::assertNull($read('DESADV', $head . "NAD+SU+1::9'NAD+WS+2::9'RFF+XA:WSREG'" . $line)->supplierRegistrationNumber);
    }
}

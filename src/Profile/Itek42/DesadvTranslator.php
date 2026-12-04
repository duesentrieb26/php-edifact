<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Profile\Itek42;

use Duesentrieb26\PhpEdifact\Document\Date;
use Duesentrieb26\PhpEdifact\Document\DeliveryDateKind;
use Duesentrieb26\PhpEdifact\Document\DespatchAdvice;
use Duesentrieb26\PhpEdifact\Document\DespatchLine;
use Duesentrieb26\PhpEdifact\MessageTranslator;
use Duesentrieb26\PhpEdifact\Problems;
use Duesentrieb26\PhpEdifact\Profile\Itek\DesadvReader;
use Duesentrieb26\PhpEdifact\Profile\Itek\DesadvSegments;
use Duesentrieb26\PhpEdifact\Profile\Itek\Num;
use Duesentrieb26\PhpEdifact\Profile\Itek\Segments;
use Duesentrieb26\PhpEdifact\Syntax\Segment;

/**
 * DESADV in ITEK/EDITEC 4.2 (UN/EDIFACT D.96B).
 *
 * Source: docs/specs/itek-4.2/DESADV_4_2_DE.pdf. "No." below is the running segment number in that guide.
 * Segments are written in the order of the guide.
 *
 * Against ITEK 3.5: the despatch date is DTM+133 (3.5: DTM+11), the parties come in the order carrier,
 * ship-to, supplier, buyer, consignee, the order and delivery note references carry their line as third
 * component and their date as DTM+171, PIA has no agency code, QVR uses quantity qualifier 12, and
 * supplier, buyer, a delivery date, the transport data and the order reference per line are mandatory.
 */
final class DesadvTranslator implements MessageTranslator
{
    public function messageType(): string
    {
        return 'DESADV';
    }

    public function version(): string
    {
        return 'D:96B:UN';
    }

    public function documentClass(): string
    {
        return DespatchAdvice::class;
    }

    public function fromSegments(array $segments): object
    {
        return DesadvReader::read($segments);
    }

    public function toSegments(object $document): array
    {
        \assert($document instanceof DespatchAdvice);
        $advice = $document;
        $p = new Problems();

        // No. 4 BGM, No. 5 DTM document date
        $s = [Segment::of('BGM', $advice->type->value, $p->required('despatch advice number', $advice->number, 35))];
        $s[] = Segments::dayDtm('137', 'document date', $advice->date, $p);
        // No. 6 DTM despatch/delivery dates (1 to 3)
        $dates = [];
        foreach ([DeliveryDateKind::Despatch, DeliveryDateKind::Fixed, DeliveryDateKind::Latest, DeliveryDateKind::Earliest] as $kind) {
            foreach (array_values($advice->deliveryDates) as $i => $date) {
                if ($date->kind === $kind) {
                    $dates[] = Segments::dayDtm($kind->value, sprintf('delivery date %d %s (%s)', $i + 1, $kind->name, $kind->value), $date->date, $p);
                }
            }
        }
        if ($dates === []) {
            $p->add('ITEK 4.2 needs a despatch or delivery date');
        }
        if (count($dates) > 3) {
            $p->add('ITEK 4.2 allows at most 3 despatch/delivery dates');
        }
        array_push($s, ...$dates);
        // No. 7-26 SG2 NAD with SG3 RFF and SG4 CTA/COM: carrier, ship-to, supplier, buyer, consignee
        $supplier = DesadvSegments::party('SU', $advice->supplier, $advice->supplierRegistrationNumber, $p, false);
        $buyer = DesadvSegments::party('WS', $advice->buyer, null, $p, false);
        if ($supplier === []) {         // an empty Party object counts as missing, too
            $p->add('ITEK 4.2 needs the supplier (NAD+SU)');
        }
        if ($buyer === []) {
            $p->add('ITEK 4.2 needs the buyer (NAD+WS)');
        }
        array_push(
            $s,
            ...DesadvSegments::party('CA', $advice->carrier, null, $p, false),
            ...DesadvSegments::party('ST', $advice->shipTo, null, $p, false),
            ...$supplier,
            ...$buyer,
            ...DesadvSegments::party('DP', $advice->consignee, null, $p, false),
        );
        // No. 27 SG6 TDT, mandatory with transport mode and means
        $mode = $p->id('transport mode', $advice->transportMode, 3);
        $means = $p->id('transport means', $advice->transportMeans, 8);
        if ($mode === null || $means === null) {
            $p->add('ITEK 4.2 needs the transport mode and the transport means');
        }
        $s[] = Segment::of('TDT', '13', $p->id('shipment number', $advice->shipmentNumber, 17) ?? '', $mode ?? '', $means ?? '');
        // No. 28-44 SG10 CPS with packages and lines
        if ($advice->packages === []) {
            $p->add('a despatch advice needs at least one package level');
        }
        array_push($s, ...DesadvSegments::packages(
            $advice->packages,
            static fn (DespatchLine $line): array => self::line($line, $p),
            $p,
            true,
        ));

        $p->throwIfAny();

        return $s;
    }

    /** @return list<Segment> */
    private static function line(DespatchLine $line, Problems $p): array
    {
        $label = sprintf('line %s:', trim($line->number));

        // No. 33 LIN
        $number = $p->required('line number', $line->number, 6);
        if ($number !== '' && preg_match('/^\d{1,6}\z/', $number) !== 1) {
            $p->add("$label the line number must be numeric in ITEK 4.2");
        }
        // the article number is mandatory in 4.2
        $article = $p->required("$label article number", $line->articleNumber, 35);
        $s = [Segment::of('LIN', $number, '', [$article, Segments::articleType($label, $line->articleNumberType, $p)])];
        // No. 34 PIA batch and serial numbers, No. 35-36 IMD
        array_push($s, ...Segments::batchesAndSerials($line->batchNumbers, $line->serialNumbers, [], $label, '', 50, $p), ...Segments::lineTexts($line->specification, $line->texts, '', false));
        // No. 37 QTY delivered quantity
        $s[] = Segment::of('QTY', ['12', Num::toEdi("$label quantity", $line->quantity, $p), $p->id("$label unit", $line->unit, 3) ?? 'PCE']);
        // No. 38-39 SG16 reference to the order, mandatory
        $order = self::reference('ON', "$label order number", $line->orderNumber, $line->orderLineNumber, $line->orderDate, $p);
        if ($order === []) {
            $p->add("$label ITEK 4.2 needs the buyer's order number");
        }
        // No. 40-41 SG16 reference to the delivery note
        array_push(
            $s,
            ...$order,
            ...self::reference('AAJ', "$label delivery note number", $line->deliveryNoteNumber, $line->deliveryNoteLineNumber, $line->deliveryNoteDate, $p),
            // No. 42-44 SG23 QVR with DTM+58E
            ...DesadvSegments::variance($line->variance, $label, '12', $p),
        );

        return $s;
    }

    /**
     * RFF with the line of the referenced document, followed by its date (DTM+171) when there is one.
     *
     * @return list<Segment>
     */
    private static function reference(string $qualifier, string $label, ?string $number, ?string $line, ?Date $date, Problems $p): array
    {
        $segments = Segments::rff($qualifier, $label, $number, $p, $line);
        if ($segments !== [] && $date !== null) {
            $segments[] = Segments::dayDtm('171', str_replace(' number', ' date', $label), $date, $p);
        }

        return $segments;
    }
}

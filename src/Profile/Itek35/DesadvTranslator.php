<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Profile\Itek35;

use Duesentrieb26\PhpEdifact\Document\DeliveryDateKind;
use Duesentrieb26\PhpEdifact\Document\DespatchAdvice;
use Duesentrieb26\PhpEdifact\Document\DespatchLine;
use Duesentrieb26\PhpEdifact\MessageTranslator;
use Duesentrieb26\PhpEdifact\Problems;
use Duesentrieb26\PhpEdifact\Profile\Itek\DesadvReader;
use Duesentrieb26\PhpEdifact\Profile\Itek\DesadvSegments;
use Duesentrieb26\PhpEdifact\Profile\Itek\Num;
use Duesentrieb26\PhpEdifact\Profile\Itek\Segments;
use Duesentrieb26\PhpEdifact\Profile\Itek\Text;
use Duesentrieb26\PhpEdifact\Syntax\Segment;

/**
 * DESADV in ITEK/EDITEC 3.5 (UN/EDIFACT D.96B).
 *
 * Source: docs/specs/itek-3.5/editec_desadv_version_3_5.pdf.
 *
 * This message is in production through the fork `edifact-generator`. The segment order is the fork's
 * (tests/fixtures/itek35/desadv-fork.edi is its output): BGM, DTM+137, DTM+11, DTM+17, the parties,
 * TDT, then the packaging tree with CPS+1 on top; per line LIN, QTY, RFF+VN, RFF+LI, RFF+AAJ, RFF+FI,
 * DTM+2. Line IMD carries no agency code 89, as in the fork. What the fork never wrote (RFF+XA/API,
 * NAD+CA, PIA, IMD, QVR) sits where the guide puts it.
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

        $s = [Segment::of('BGM', $advice->type->value, $p->required('despatch advice number', $advice->number, 35))];
        $s[] = Segments::dayDtm('137', 'document date', $advice->date, $p, minute: true);
        // Despatch date first (DTM+11), then fixed, latest, earliest
        foreach ([DeliveryDateKind::Despatch, DeliveryDateKind::Fixed, DeliveryDateKind::Latest, DeliveryDateKind::Earliest] as $kind) {
            foreach (array_values($advice->deliveryDates) as $i => $date) {
                if ($date->kind === $kind) {
                    $qualifier = $kind === DeliveryDateKind::Despatch ? '11' : $kind->value;
                    $s[] = Segments::dayDtm($qualifier, sprintf('delivery date %d %s (%s)', $i + 1, $kind->name, $qualifier), $date->date, $p, minute: true);
                }
            }
        }
        array_push(
            $s,
            ...DesadvSegments::party('SU', $advice->supplier, $advice->supplierRegistrationNumber, $p, true),
            ...DesadvSegments::party('WS', $advice->buyer, null, $p, true),
            ...DesadvSegments::party('ST', $advice->shipTo, null, $p, true),
            ...DesadvSegments::party('CA', $advice->carrier, null, $p, true),
        );
        if (($terms = $p->id('delivery terms', $advice->deliveryTerms, 3)) !== null) {
            $s[] = Segment::of('TOD', '6', '', $terms);
        }
        $transport = [
            $p->id('shipment number', $advice->shipmentNumber, 17) ?? '',
            $p->id('transport mode', $advice->transportMode, 3) ?? '',
            $p->id('transport means', $advice->transportMeans, 8) ?? '',
        ];
        if (implode('', $transport) !== '') {
            $s[] = Segment::of('TDT', '13', ...$transport);
        }

        if ($advice->packages === []) {
            $p->add('a despatch advice needs at least one package level');
        }
        array_push($s, ...DesadvSegments::packages(
            $advice->packages,
            static fn (DespatchLine $line): array => self::line($line, $p),
            $p,
        ));

        $p->throwIfAny();

        return $s;
    }

    /** @return list<Segment> */
    private static function line(DespatchLine $line, Problems $p): array
    {
        $label = sprintf('line %s:', trim($line->number));

        $number = $p->required('line number', $line->number, 6);
        $article = $p->id("$label article number", $line->articleNumber, 35);
        if ($article === null && !Text::isSet($line->specification)) {
            $p->add("$label needs an article number or a specification");
        }
        $s = [Segment::of('LIN', $number, '', $article === null ? '' : [$article, Segments::articleType($label, $line->articleNumberType, $p)])];
        array_push($s, ...Segments::batchesAndSerials($line->batchNumbers, $line->serialNumbers, [], $label, '89', 50, $p), ...Segments::lineTexts($line->specification, $line->texts, '', true));
        $s[] = Segment::of('QTY', ['12', Num::toEdi("$label quantity", $line->quantity, $p), $p->id("$label unit", $line->unit, 3) ?? 'PCE']);
        array_push(
            $s,
            ...Segments::rff('VN', "$label order number", $line->orderNumber, $p),
            ...Segments::rff('LI', "$label order line number", $line->orderLineNumber, $p),
            ...Segments::rff('AAJ', "$label delivery note number", $line->deliveryNoteNumber, $p),
            ...Segments::rff('FI', "$label delivery note line number", $line->deliveryNoteLineNumber, $p),
        );
        if ($line->deliveryDate !== null) {
            // the guide has no DTM here; the formats are those of the delivery dates in the header
            $s[] = Segments::dayDtm('2', "$label delivery date", $line->deliveryDate, $p, minute: true);
        }
        array_push($s, ...DesadvSegments::variance($line->variance, $label, '21', $p));

        return $s;
    }
}

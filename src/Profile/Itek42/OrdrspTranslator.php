<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Profile\Itek42;

use Duesentrieb26\PhpEdifact\Document\Date;
use Duesentrieb26\PhpEdifact\Document\DeliveryDate;
use Duesentrieb26\PhpEdifact\Document\DeliveryDateKind;
use Duesentrieb26\PhpEdifact\Document\OrderResponse;
use Duesentrieb26\PhpEdifact\Document\OrderResponseLine;
use Duesentrieb26\PhpEdifact\MessageTranslator;
use Duesentrieb26\PhpEdifact\Problems;
use Duesentrieb26\PhpEdifact\Profile\Itek\Num;
use Duesentrieb26\PhpEdifact\Profile\Itek\OrdrspReader;
use Duesentrieb26\PhpEdifact\Profile\Itek\Segments;
use Duesentrieb26\PhpEdifact\Profile\Itek\Text;
use Duesentrieb26\PhpEdifact\Syntax\Segment;

/**
 * ORDRSP in ITEK/EDITEC 4.2 (UN/EDIFACT D.96B).
 *
 * Source: docs/specs/itek-4.2/ORDRSP_4_2_DE.pdf. "No." below is the running segment number in that guide.
 * Segments are written in the order of the guide.
 *
 * Against ITEK 3.5: document date is DTM+137, the buyer's order number is RFF+ON (with its date in the
 * header and the order line as third component in the line), referenced documents carry DTM+171, a legal
 * text (FTX+OSI) and a consignee (NAD+DP) exist, there are no delivery dates in the header and no
 * TDT/TOD, and repeating groups have fixed upper limits.
 */
final class OrdrspTranslator implements MessageTranslator
{
    public function messageType(): string
    {
        return 'ORDRSP';
    }

    public function version(): string
    {
        return 'D:96B:UN';
    }

    public function documentClass(): string
    {
        return OrderResponse::class;
    }

    public function fromSegments(array $segments): object
    {
        return OrdrspReader::read($segments);
    }

    public function toSegments(object $document): array
    {
        \assert($document instanceof OrderResponse);
        $response = $document;
        $p = new Problems();

        // No. 4 BGM, No. 5 DTM document date
        $s = [Segment::of('BGM', $response->type->value, $p->required('order response number', $response->number, 35), $response->isChange ? '4' : '')];
        $s[] = Segments::dayDtm('137', 'document date', $response->date, $p);
        // No. 6 IMD express/complete delivery
        if ($response->deliveryMode !== null) {
            $s[] = Segments::imd($response->deliveryMode->value, [], '');
        }
        // No. 7-9 FTX text, carrier advice, legal text
        array_push(
            $s,
            ...Segments::ftx('ORI', $response->text),
            ...Segments::ftx('DIN', $response->carrierNote),
            ...Segments::ftx('OSI', $response->legalText),
            // No. 10-17 SG1 RFF with DTM+171
            ...self::reference('ACE', 'supplier process number', $response->supplierProcessNumber, $response->supplierProcessDate, $p),
            ...self::reference('AEP', 'project number', $response->projectNumber, $response->projectDate, $p),
            ...Segments::projectName($response->projectName),
            ...self::reference('ON', 'order number', $response->orderNumber, $response->orderDate, $p),
        );
        if (Text::isSet($response->orderNumber) && $response->orderDate === null) {
            $p->add('ITEK 4.2 needs the order date together with the order number');
        }
        // No. 18-30 SG3 NAD with SG4 RFF+XA and SG6 CTA/COM
        foreach (['SU' => $response->supplier, 'WS' => $response->buyer, 'ST' => $response->shipTo, 'DP' => $response->consignee] as $role => $party) {
            $segments = $party === null ? [] : Segments::party($role, $party, $p, false);
            if ($role === 'SU' && $segments !== []) {
                array_splice($segments, 1, 0, Segments::rff('XA', 'supplier registration number', $response->supplierRegistrationNumber, $p));
            }
            array_push($s, ...$segments);
        }
        // No. 31 SG8 CUX
        if (($currency = $p->id('currency', $response->currency, 3)) !== null) {
            $s[] = Segment::of('CUX', ['2', $currency]);
        }
        // No. 32-34 SG19 ALC with PCD/MOA (max 2)
        if (count($response->allowances) > 2) {
            $p->add('ITEK 4.2 allows at most 2 allowances/charges for the order response');
        }
        foreach ($response->allowances as $allowance) {
            array_push($s, ...Segments::allowance($allowance, $p));
        }
        // No. 35-50 SG26 lines
        if ($response->lines === []) {
            $p->add('an order response needs at least one line');
        }
        foreach ($response->lines as $line) {
            array_push($s, ...self::line($line, $response, $p));
        }
        // No. 51 UNS
        $s[] = Segment::of('UNS', 'S');

        $p->throwIfAny();

        return $s;
    }

    /** @return list<Segment> */
    private static function line(OrderResponseLine $line, OrderResponse $response, Problems $p): array
    {
        $label = sprintf('line %s:', trim($line->number));

        // No. 35 LIN; the article number is mandatory in 4.2
        $number = $p->required('line number', $line->number, 6);
        if ($number !== '' && preg_match('/^\d{1,6}\z/', $number) !== 1) {
            $p->add("$label the line number must be numeric in ITEK 4.2");
        }
        $article = $p->required("$label article number", $line->articleNumber, 35);
        $s = [Segment::of('LIN', $number, $line->action?->value ?? '', [$article, Segments::articleType($label, $line->articleNumberType, $p)])];
        // No. 36 IMD specification (max 2), No. 37 IMD additional text (max 8)
        array_push($s, ...Segments::lineTexts($line->specification, $line->texts, '', false));
        // No. 38 QTY confirmed quantity
        $unit = $p->id("$label unit", $line->unit, 3) ?? 'PCE';
        if (Text::isSet($line->quantity)) {
            $s[] = Segment::of('QTY', ['12', Num::toEdi("$label quantity", $line->quantity, $p), $unit]);
        }
        // No. 39 DTM delivery dates (max 3), No. 40 DTM+999 date not yet known
        if (count($line->deliveryDates) > 3) {
            $p->add("$label ITEK 4.2 allows at most 3 delivery dates");
        }
        foreach (array_values($line->deliveryDates) as $i => $date) {
            \assert($date instanceof DeliveryDate);
            $s[] = Segments::dayDtm($date->kind->value, sprintf('%s delivery date %d %s (%s)', $label, $i + 1, $date->kind->name, $date->kind->value), $date->date, $p, minute: true, week: true);
        }
        if ($line->deliveryDateUnknown) {
            $s[] = Segment::of('DTM', '999');
        }
        // No. 41 SG30 PRI (max 2)
        if (count($line->prices) > 2) {
            $p->add("$label at most 2 prices (net and gross) can be sent");
        }
        foreach ($line->prices as $price) {
            $s[] = Segment::of('PRI', [
                $price->type->value,
                Num::toEdi("$label price", $price->amount, $p),
                '',
                '',
                Num::toEdi("$label price basis", $price->basis, $p),
                $p->id("$label price unit", $price->unit, 3) ?? $unit,
            ]);
        }
        // No. 42 SG31 RFF+ON, mandatory; the header's order number is used when the line has none
        $reference = Segments::rff('ON', "$label order number", Text::isSet($line->orderNumber) ? $line->orderNumber : $response->orderNumber, $p, $line->orderLineNumber);
        if ($reference === []) {
            $p->add("$label ITEK 4.2 needs the buyer's order number (on the line or in the header)");
        }
        array_push($s, ...$reference);
        // No. 43-44 SG41 net multiplier
        if (Text::isSet($line->netMultiplier)) {
            $s[] = Segment::of('ALC', 'A', '', '', '', 'SF');
            $s[] = Segment::of('PCD', ['1', Num::toEdi("$label net multiplier", $line->netMultiplier, $p)]);
        }
        // No. 45-47 SG41 further allowances/charges (max 98)
        if (count($line->allowances) > 98) {
            $p->add("$label ITEK 4.2 allows at most 98 allowances/charges");
        }
        foreach ($line->allowances as $allowance) {
            array_push($s, ...Segments::allowance($allowance, $p));
        }
        // No. 48-50 SG51 SCC with SG52 QTY/DTM (max 10)
        if (count($line->schedule) > 10) {
            $p->add("$label at most 10 partial deliveries can be sent");
        }
        if ($line->schedule !== []) {
            $s[] = Segment::of('SCC', '22');
        }
        foreach (array_values($line->schedule) as $i => $delivery) {
            $part = sprintf('%s partial delivery %d:', $label, $i + 1);
            if (!in_array($delivery->date->kind, [DeliveryDateKind::Requested, DeliveryDateKind::Despatch], true)) {
                $p->add("$part needs a delivery date (2) or a despatch date (133)");
            }
            $s[] = Segment::of('QTY', ['11', Num::toEdi("$part quantity", $delivery->quantity, $p), $p->id("$part unit", $delivery->unit, 3) ?? $unit]);
            // No. 50: a day or a week, no time of day
            $s[] = Segments::dayDtm($delivery->date->kind->value, "$part date", $delivery->date->date, $p, week: true);
        }

        return $s;
    }

    /**
     * RFF followed by the date of the referenced document (DTM+171) when there is one.
     *
     * @return list<Segment>
     */
    private static function reference(string $qualifier, string $label, ?string $number, ?Date $date, Problems $p): array
    {
        $segments = Segments::rff($qualifier, $label, $number, $p);
        if ($segments !== [] && $date !== null) {
            $segments[] = Segments::dayDtm('171', str_replace(' number', ' date', $label), $date, $p);
        }

        return $segments;
    }
}

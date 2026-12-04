<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Profile\Itek35;

use Duesentrieb26\PhpEdifact\Document\DeliveryDate;
use Duesentrieb26\PhpEdifact\Document\DeliveryDateKind;
use Duesentrieb26\PhpEdifact\Document\OrderResponse;
use Duesentrieb26\PhpEdifact\Document\OrderResponseLine;
use Duesentrieb26\PhpEdifact\Document\Price;
use Duesentrieb26\PhpEdifact\Document\PriceType;
use Duesentrieb26\PhpEdifact\MessageTranslator;
use Duesentrieb26\PhpEdifact\Problems;
use Duesentrieb26\PhpEdifact\Profile\Itek\Num;
use Duesentrieb26\PhpEdifact\Profile\Itek\OrdrspReader;
use Duesentrieb26\PhpEdifact\Profile\Itek\Segments;
use Duesentrieb26\PhpEdifact\Profile\Itek\Text;
use Duesentrieb26\PhpEdifact\Syntax\Segment;

/**
 * ORDRSP in ITEK/EDITEC 3.5 (UN/EDIFACT D.96B).
 *
 * Source: docs/specs/itek-3.5/editec_ordrsp_version_3_5.pdf.
 *
 * This message is in production through the fork `edifact-generator`, and partners accept what it
 * sends. The segment order below is therefore the fork's, also where it differs from the guide:
 *  - RFF+VN comes before the FTX segments (guide: FTX first),
 *  - header RFF order is ACD, AAS, AEP, AFO, AFP,
 *  - TOD, then ALC, then TDT (guide: TDT, TOD, ALC),
 *  - line IMD carries no agency code 89,
 *  - line references are RFF+VN, DTM+4 (order date), RFF+LI.
 * Fields the fork never wrote (IMD in the header, FTX+DIN, RFF+ACE/CO/XA, CUX, SCC) sit where the guide puts them.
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

        $s = [Segment::of('BGM', $response->type->value, $p->required('order response number', $response->number, 35), $response->isChange ? '4' : '')];
        $s[] = Segments::dayDtm('4', 'document date', $response->date, $p, minute: true, week: true);
        array_push($s, ...self::deliveryDates($response->deliveryDates, 1, '', $p));
        if ($response->deliveryDateUnknown) {
            $s[] = Segment::of('DTM', '999');
        }
        if ($response->deliveryMode !== null) {
            $s[] = Segments::imd($response->deliveryMode->value, [], '89');
        }
        array_push(
            $s,
            ...Segments::rff('VN', 'order number', $response->orderNumber, $p),
            ...Segments::ftx('ORI', $response->text),
            ...Segments::ftx('DIN', $response->carrierNote),
            ...Segments::rff('ACD', 'collective order number', $response->collectiveOrderNumber, $p),
            ...Segments::rff('AAS', 'branch number', $response->branchNumber, $p),
            ...Segments::rff('AEP', 'project number', $response->projectNumber, $p),
            ...Segments::projectName($response->projectName),
            ...Segments::rff('ACE', 'supplier process number', $response->supplierProcessNumber, $p),
            ...Segments::rff('CO', 'call-off order number', $response->callOffOrderNumber, $p),
        );
        foreach (['SU' => $response->supplier, 'WS' => $response->buyer, 'ST' => $response->shipTo] as $role => $party) {
            $segments = $party === null ? [] : Segments::party($role, $party, $p, true);
            if ($role === 'SU' && $segments !== []) {
                // SG4: the registration number follows the NAD, before the contact
                array_splice($segments, 1, 0, Segments::rff('XA', 'supplier registration number', $response->supplierRegistrationNumber, $p));
            }
            array_push($s, ...$segments);
        }
        if (($currency = $p->id('currency', $response->currency, 3)) !== null) {
            $s[] = Segment::of('CUX', ['2', $currency]);
        }
        if (($terms = $p->id('delivery terms', $response->deliveryTerms, 3)) !== null) {
            $s[] = Segment::of('TOD', '6', '', $terms);
        }
        foreach ($response->allowances as $allowance) {
            array_push($s, ...Segments::allowance($allowance, $p));
        }
        if (($mode = $p->id('transport mode', $response->transportMode, 3)) !== null) {
            $s[] = Segment::of('TDT', '13', '', $mode);
        }

        if ($response->lines === []) {
            $p->add('an order response needs at least one line');
        }
        foreach ($response->lines as $line) {
            array_push($s, ...self::line($line, $response, $p));
        }
        $s[] = Segment::of('UNS', 'S');

        $p->throwIfAny();

        return $s;
    }

    /** @return list<Segment> */
    private static function line(OrderResponseLine $line, OrderResponse $response, Problems $p): array
    {
        $label = sprintf('line %s:', trim($line->number));

        $number = $p->required('line number', $line->number, 6);
        $article = $p->id("$label article number", $line->articleNumber, 35);
        if ($article === null && !Text::isSet($line->specification)) {
            $p->add("$label needs an article number or a specification");
        }
        $s = [Segment::of('LIN', $number, $line->action?->value ?? '', $article === null ? '' : [$article, Segments::articleType($label, $line->articleNumberType, $p)])];
        array_push($s, ...Segments::lineTexts($line->specification, $line->texts, '', true));
        $unit = $p->id("$label unit", $line->unit, 3) ?? 'PCE';
        if (Text::isSet($line->quantity)) {
            $s[] = Segment::of('QTY', ['12', Num::toEdi("$label quantity", $line->quantity, $p), $unit]);
        }
        array_push($s, ...self::deliveryDates($line->deliveryDates, 2, "$label ", $p));
        if ($line->deliveryDateUnknown) {
            $s[] = Segment::of('DTM', '999');
        }
        if (count($line->prices) > 2) {
            $p->add("$label at most 2 prices (net and gross) can be sent");
        }
        // The fork writes the net price before the gross price, whatever order they were given in.
        $prices = array_values($line->prices);
        usort($prices, static fn (Price $a, Price $b): int => ($a->type === PriceType::Net ? 0 : 1) <=> ($b->type === PriceType::Net ? 0 : 1));
        foreach ($prices as $price) {
            $s[] = Segment::of('PRI', [
                $price->type->value,
                Num::toEdi("$label price", $price->amount, $p),
                '',
                '',
                Num::toEdi("$label price basis", $price->basis, $p),
                $p->id("$label price unit", $price->unit, 3) ?? $unit,
            ]);
        }
        array_push($s, ...Segments::rff('VN', "$label order number", Text::isSet($line->orderNumber) ? $line->orderNumber : $response->orderNumber, $p));
        if ($line->orderDate !== null) {
            // the guide has no DTM here; the formats are those of the order date in the header
            $s[] = Segments::dayDtm('4', "$label order date", $line->orderDate, $p, minute: true, week: true);
        }
        array_push($s, ...Segments::rff('LI', "$label order line number", $line->orderLineNumber, $p));
        if (Text::isSet($line->netMultiplier)) {
            $s[] = Segment::of('ALC', 'A', '', '', '', 'SF');
            $s[] = Segment::of('PCD', ['1', Num::toEdi("$label net multiplier", $line->netMultiplier, $p)]);
        }
        foreach ($line->allowances as $allowance) {
            array_push($s, ...Segments::allowance($allowance, $p));
        }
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
            $s[] = Segments::dayDtm($delivery->date->kind->value, "$part date", $delivery->date->date, $p, minute: true, week: true);
        }

        return $s;
    }

    /**
     * ITEK 3.5 knows requested, fixed and despatch dates; earliest/latest are left out.
     *
     * @param list<DeliveryDate> $dates
     *
     * @return list<Segment>
     */
    private static function deliveryDates(array $dates, int $max, string $prefix, Problems $p): array
    {
        $known = array_filter(array_values($dates), static fn (DeliveryDate $date): bool => in_array(
            $date->kind,
            [DeliveryDateKind::Requested, DeliveryDateKind::Fixed, DeliveryDateKind::Despatch],
            true,
        ));

        $known = array_slice($known, 0, $max, true);

        return array_map(
            static fn (DeliveryDate $date, int $i): Segment => Segments::dayDtm(
                $date->kind->value,
                sprintf('%sdelivery date %d %s (%s)', $prefix, $i + 1, $date->kind->name, $date->kind->value),
                $date->date,
                $p,
                minute: true,
                week: true,
            ),
            $known,
            array_keys($known),
        );
    }
}

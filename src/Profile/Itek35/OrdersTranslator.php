<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Profile\Itek35;

use Duesentrieb26\PhpEdifact\Document\DeliveryDate;
use Duesentrieb26\PhpEdifact\Document\DeliveryDateKind;
use Duesentrieb26\PhpEdifact\Document\Order;
use Duesentrieb26\PhpEdifact\Document\OrderLine;
use Duesentrieb26\PhpEdifact\Document\OrderType;
use Duesentrieb26\PhpEdifact\MessageTranslator;
use Duesentrieb26\PhpEdifact\Problems;
use Duesentrieb26\PhpEdifact\Profile\Itek\Num;
use Duesentrieb26\PhpEdifact\Profile\Itek\OrdersReader;
use Duesentrieb26\PhpEdifact\Profile\Itek\Segments;
use Duesentrieb26\PhpEdifact\Profile\Itek\Text;
use Duesentrieb26\PhpEdifact\Syntax\Segment;

/**
 * ORDERS in ITEK/EDITEC 3.5 (UN/EDIFACT D.96B).
 *
 * Source: docs/specs/itek-3.5/editec_orders_version_3_5.pdf. Page numbers below refer to it.
 * Segments are written in the order of the guide; that order matters to strict receivers.
 */
final class OrdersTranslator implements MessageTranslator
{
    private const AGENCY = '89'; // "ITEK" as responsible agency in IMD and PIA

    public function messageType(): string
    {
        return 'ORDERS';
    }

    public function version(): string
    {
        return 'D:96B:UN';
    }

    public function documentClass(): string
    {
        return Order::class;
    }

    public function fromSegments(array $segments): object
    {
        return OrdersReader::read($segments);
    }

    public function toSegments(object $document): array
    {
        \assert($document instanceof Order);
        $order = $document;
        $p = new Problems();

        // BGM (p. 11)
        if (in_array($order->type, [OrderType::SupplierInitiated, OrderType::ExceptionPickup, OrderType::QuickPick, OrderType::SpecialDropShipment], true)) {
            $p->add(sprintf('order type %s (%s) does not exist in ITEK 3.5', $order->type->name, $order->type->value));
        }
        $s = [Segment::of('BGM', $order->type->value, $p->required('order number', $order->number, 35))];
        // DTM order date, then requested or fixed delivery date (p. 14)
        $s[] = Segments::dayDtm('4', 'document date', $order->date, $p, minute: true, week: true);
        array_push($s, ...self::deliveryDate($order->deliveryDates, '', $p));
        // IMD express/complete delivery (p. 15)
        if ($order->deliveryMode !== null) {
            $s[] = Segments::imd($order->deliveryMode->value, [], self::AGENCY);
        }
        // FTX order text, carrier advice (p. 16)
        array_push($s, ...Segments::ftx('ORI', $order->text), ...Segments::ftx('DIN', $order->carrierNote));
        // SG1 RFF (p. 18)
        array_push(
            $s,
            ...Segments::rff('ACE', 'supplier process number', $order->supplierProcessNumber, $p),
            ...Segments::rff('AEP', 'project number', $order->projectNumber, $p),
            ...Segments::projectName($order->projectName),
            ...Segments::rff('AAS', 'branch number', $order->branchNumber, $p),
            ...Segments::rff('CO', 'call-off order number', $order->callOffOrderNumber, $p),
            ...($order->alreadyTransmitted ? [Segment::of('RFF', ['ZZZ', $p->id('already-transmitted reference', $order->alreadyTransmittedReference, 35) ?? ''])] : []),
            ...Segments::rff('ACD', 'collective order number', $order->collectiveOrderNumber, $p),
        );
        // SG2 NAD with SG5 CTA/COM (p. 19-21)
        foreach (['SU' => $order->supplier, 'WS' => $order->buyer, 'ST' => $order->shipTo] as $role => $party) {
            if ($party !== null) {
                array_push($s, ...Segments::party($role, $party, $p, true));
            }
        }
        // SG7 CUX (p. 22)
        if (($currency = $p->id('currency', $order->currency, 3)) !== null) {
            $s[] = Segment::of('CUX', ['2', $currency]);
        }
        // SG9 TDT (p. 23), SG11 TOD (p. 24)
        if (($mode = $p->id('transport mode', $order->transportMode, 3)) !== null) {
            $s[] = Segment::of('TDT', '13', '', $mode);
        }
        if (($terms = $p->id('delivery terms', $order->deliveryTerms, 3)) !== null) {
            $s[] = Segment::of('TOD', '6', '', $terms);
        }
        // SG18 ALC with PCD/MOA (p. 26-28), at most twice
        if (count($order->allowances) > 2) {
            $p->add('ITEK 3.5 allows at most 2 allowances/charges for the order');
        }
        foreach ($order->allowances as $allowance) {
            array_push($s, ...Segments::allowance($allowance, $p));
        }
        // SG25 lines (p. 29-42)
        if ($order->lines === []) {
            $p->add('an order needs at least one line');
        }
        foreach ($order->lines as $line) {
            array_push($s, ...self::line($line, $p));
        }
        // UNS (p. 43)
        $s[] = Segment::of('UNS', 'S');

        $p->throwIfAny();

        return $s;
    }

    /** @return list<Segment> */
    private static function line(OrderLine $line, Problems $p): array
    {
        $label = sprintf('line %s:', trim($line->number));

        // LIN (p. 29)
        $number = $p->required('line number', $line->number, 6);
        $article = $p->id("$label article number", $line->articleNumber, 35);
        if ($article === null && !Text::isSet($line->specification) && !Text::isSet($line->variantArticleNumber)) {
            $p->add("$label needs an article number, a variant article number or a specification");
        }
        $s = [Segment::of('LIN', $number, '', $article === null ? '' : [$article, Segments::articleType($label, $line->articleNumberType, $p)])];
        // PIA generated variant article number (p. 30)
        array_push($s, ...Segments::pia("$label variant article number", $line->variantArticleNumber, self::AGENCY, $p));
        // IMD (p. 32): specification 2 x 40, additional text 8 x 40, generated text, features
        array_push($s, ...Segments::lineTexts($line->specification, $line->texts, self::AGENCY, false));
        foreach (array_slice(array_chunk(mb_str_split(Text::cut($line->generatedText, 700), 35), 2), 0, 10) as $parts) {
            $s[] = Segments::imd('GAT', $parts, self::AGENCY);
        }
        // IMD occurs at most 99 times per line: 2 + 8 + 10 above leave 79 for the features
        if (count($line->features) > 79) {
            $p->add("$label ITEK 3.5 allows at most 79 features");
        }
        foreach ($line->features as $id => $value) {
            $id = $p->id("$label feature id", (string) $id, 35);
            if ($id !== null) {
                $s[] = Segments::imd('M', [$id, $p->id("$label feature $id", (string) $value, 35) ?? ''], self::AGENCY);
            }
        }
        // QTY (p. 34)
        $unit = $p->id("$label unit", $line->unit, 3) ?? 'PCE';
        $s[] = Segment::of('QTY', ['12', Num::toEdi("$label quantity", $line->quantity, $p), $unit]);
        // DTM (p. 36)
        array_push($s, ...self::deliveryDate($line->deliveryDates, "$label ", $p));
        // SG28 PRI (p. 37)
        if ($line->price !== null) {
            $s[] = Segment::of('PRI', [
                $line->price->type->value,
                Num::toEdi("$label price", $line->price->amount, $p),
                '',
                '',
                Num::toEdi("$label price basis", $line->price->basis, $p),
                $p->id("$label price unit", $line->price->unit, 3) ?? $unit,
            ]);
        }
        // SG29 RFF (p. 39)
        array_push(
            $s,
            ...Segments::rff('CO', "$label call-off order number", $line->callOffOrderNumber, $p),
            ...Segments::rff('LI', "$label supplier line number", $line->supplierLineNumber, $p),
        );
        // SG39 ALC with PCD/MOA (p. 40-42), at most twice
        if (count($line->allowances) > 2) {
            $p->add("$label ITEK 3.5 allows at most 2 allowances/charges");
        }
        foreach ($line->allowances as $allowance) {
            array_push($s, ...Segments::allowance($allowance, $p));
        }

        return $s;
    }

    /**
     * ITEK 3.5 carries one delivery date, requested or fixed.
     *
     * @param list<DeliveryDate> $dates
     *
     * @return list<Segment>
     */
    private static function deliveryDate(array $dates, string $prefix, Problems $p): array
    {
        foreach (array_values($dates) as $i => $date) {
            if ($date->kind === DeliveryDateKind::Requested || $date->kind === DeliveryDateKind::Fixed) {
                return [Segments::dayDtm($date->kind->value, sprintf('%sdelivery date %d %s (%s)', $prefix, $i + 1, $date->kind->name, $date->kind->value), $date->date, $p, minute: true, week: true)];
            }
        }

        return [];
    }
}

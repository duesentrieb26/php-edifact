<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Profile\Itek42;

use Duesentrieb26\PhpEdifact\Document\ArticleNumberType;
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
 * ORDERS in ITEK/EDITEC 4.2 (UN/EDIFACT D.96B).
 *
 * Source: docs/specs/itek-4.2/ORDERS_4_2_DE.pdf. "No." below is the running segment number in that guide.
 * Segments are written in the order of the guide; that order matters to strict receivers.
 *
 * Against ITEK 3.5: order date is DTM+137, up to two delivery dates with earliest/latest, no agency
 * code 89 in IMD and PIA, a consignee (NAD+DP), no TDT/TOD, no branch or call-off number, fixed upper
 * limits for repeating groups.
 */
final class OrdersTranslator implements MessageTranslator
{
    private const AGENCY = ''; // IMD and PIA carry no responsible agency in 4.2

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

        // No. 4 BGM
        if (in_array($order->type, [OrderType::DropShipment, OrderType::SpecialDropShipment], true) && $order->shipTo === null) {
            $p->add(sprintf('order type %s (%s) needs a ship-to address', $order->type->name, $order->type->value));
        }
        $s = [Segment::of('BGM', $order->type->value, $p->required('order number', $order->number, 35))];
        // No. 5 DTM order date, No. 6 DTM delivery dates (max 2)
        $s[] = Segments::dayDtm('137', 'document date', $order->date, $p);
        array_push($s, ...self::deliveryDates($order->deliveryDates, '', 'ITEK 4.2 allows at most 2 delivery dates for the order', $p));
        // No. 7 IMD express/complete delivery
        if ($order->deliveryMode !== null) {
            $s[] = Segments::imd($order->deliveryMode->value, [], self::AGENCY);
        }
        // No. 8 FTX order text, No. 9 FTX carrier advice
        array_push($s, ...Segments::ftx('ORI', $order->text), ...Segments::ftx('DIN', $order->carrierNote));
        // No. 10-14 SG1 RFF
        array_push(
            $s,
            ...Segments::rff('ACE', 'supplier process number', $order->supplierProcessNumber, $p),
            ...Segments::rff('AEP', 'project number', $order->projectNumber, $p),
            ...Segments::projectName($order->projectName),
            ...Segments::rff('ACD', 'collective order number', $order->collectiveOrderNumber, $p),
        );
        // No. 15-26 SG2 NAD with SG5 CTA/COM. The guide makes the id mandatory for supplier and buyer,
        // name and full address for the ship-to address, and all of it for the consignee.
        if ($order->buyer === null && $order->consignee === null) {
            $p->add('ITEK 4.2 needs the buyer (NAD+WS) or the consignee (NAD+DP)');
        }
        Segments::requireParty('supplier', $order->supplier, true, false, $p);
        Segments::requireParty('buyer', $order->buyer, true, false, $p);
        Segments::requireParty('ship-to address', $order->shipTo, false, true, $p);
        Segments::requireParty('consignee', $order->consignee, true, true, $p);
        foreach (['SU' => $order->supplier, 'WS' => $order->buyer, 'ST' => $order->shipTo, 'DP' => $order->consignee] as $role => $party) {
            if ($party !== null) {
                array_push($s, ...Segments::party($role, $party, $p, false));
            }
        }
        // No. 27 SG7 CUX, mandatory as soon as prices are sent
        $currency = $p->id('currency', $order->currency, 3);
        if ($currency !== null) {
            $s[] = Segment::of('CUX', ['2', $currency]);
        } elseif (array_filter($order->lines, static fn (OrderLine $line): bool => $line->price !== null) !== []) {
            $p->add('currency is required when a line carries a price');
        }
        // No. 28-30 SG18 ALC with PCD/MOA (max 2)
        if (count($order->allowances) > 2) {
            $p->add('ITEK 4.2 allows at most 2 allowances/charges for the order');
        }
        foreach ($order->allowances as $allowance) {
            array_push($s, ...Segments::allowance($allowance, $p));
        }
        // No. 31-43 SG25 lines
        if ($order->lines === []) {
            $p->add('an order needs at least one line');
        }
        foreach ($order->lines as $line) {
            array_push($s, ...self::line($line, $p));
        }
        // No. 44 UNS
        $s[] = Segment::of('UNS', 'S');

        $p->throwIfAny();

        return $s;
    }

    /** @return list<Segment> */
    private static function line(OrderLine $line, Problems $p): array
    {
        $label = sprintf('line %s:', trim($line->number));

        // No. 31 LIN
        $number = $p->required('line number', $line->number, 6);
        if ($number !== '' && preg_match('/^\d{1,6}$/', $number) !== 1) {
            $p->add("$label the line number must be numeric in ITEK 4.2");
        }
        $article = $p->id("$label article number", $line->articleNumber, 35);
        if ($article === null && !Text::isSet($line->specification) && !Text::isSet($line->variantArticleNumber)) {
            $p->add("$label needs an article number, a variant article number or a specification");
        }
        $s = [Segment::of('LIN', $number, '', $article === null ? '' : [$article, Segments::articleType($label, $line->articleNumberType, $p, ArticleNumberType::Base)])];
        // No. 32 PIA generated variant article number
        array_push($s, ...Segments::pia("$label variant article number", $line->variantArticleNumber, self::AGENCY, $p));
        // No. 33 IMD specification (max 2)
        array_push($s, ...Segments::lineTexts($line->specification, $line->texts, self::AGENCY, false));
        // No. 34 IMD additional text (max 8)
        // No. 35 IMD generated article text (max 10)
        foreach (array_slice(array_chunk(mb_str_split(Text::cut($line->generatedText, 700), 35), 2), 0, 10) as $parts) {
            $s[] = Segments::imd('GAT', $parts, self::AGENCY);
        }
        // No. 36 IMD features (max 79)
        if (count($line->features) > 79) {
            $p->add("$label ITEK 4.2 allows at most 79 features");
        }
        foreach ($line->features as $id => $value) {
            $id = $p->id("$label feature id", (string) $id, 35);
            if ($id !== null) {
                $s[] = Segments::imd('M', [$id, $p->id("$label feature $id", (string) $value, 35) ?? ''], self::AGENCY);
            }
        }
        // No. 37 QTY
        $unit = $p->id("$label unit", $line->unit, 3) ?? 'PCE';
        $s[] = Segment::of('QTY', ['12', Num::toEdi("$label quantity", $line->quantity, $p), $unit]);
        // No. 38 DTM delivery dates (max 2)
        array_push($s, ...self::deliveryDates($line->deliveryDates, "$label ", "$label ITEK 4.2 allows at most 2 delivery dates", $p));
        // No. 39 SG28 PRI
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
        // No. 40 SG29 RFF (max 2)
        $references = [
            ...Segments::rff('LI', "$label supplier line number", $line->supplierLineNumber, $p),
            ...Segments::rff('AAG', "$label quote number", $line->quoteNumber, $p),
            ...Segments::rff('ACE', "$label supplier process number", $line->supplierProcessNumber, $p, $line->supplierProcessLine),
        ];
        if (count($references) > 2) {
            $p->add("$label ITEK 4.2 allows at most 2 references (supplier line, quote, supplier process)");
        }
        array_push($s, ...$references);
        // No. 41-43 SG39 ALC with PCD/MOA (max 2)
        if (count($line->allowances) > 2) {
            $p->add("$label ITEK 4.2 allows at most 2 allowances/charges");
        }
        foreach ($line->allowances as $allowance) {
            array_push($s, ...Segments::allowance($allowance, $p));
        }

        return $s;
    }

    /**
     * ITEK 4.2 carries up to two delivery dates; a third is a problem. Despatch dates do not exist in an order.
     *
     * @param list<DeliveryDate> $dates
     * @param string             $tooMany the problem to report for more than two
     *
     * @return list<Segment>
     */
    private static function deliveryDates(array $dates, string $prefix, string $tooMany, Problems $p): array
    {
        $dates = array_filter(array_values($dates), static fn (DeliveryDate $d): bool => $d->kind !== DeliveryDateKind::Despatch);
        if (count($dates) > 2) {
            $p->add($tooMany);
        }

        return array_map(
            static fn (DeliveryDate $date, int $i): Segment => Segments::dayDtm(
                $date->kind->value,
                sprintf('%sdelivery date %d %s (%s)', $prefix, $i + 1, $date->kind->name, $date->kind->value),
                $date->date,
                $p,
                minute: true,
                week: true,
            ),
            $dates,
            array_keys($dates),
        );
    }
}

<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Profile\Itek;

use Duesentrieb26\PhpEdifact\Document\Invoice;
use Duesentrieb26\PhpEdifact\Document\InvoiceLine;
use Duesentrieb26\PhpEdifact\Document\Party;
use Duesentrieb26\PhpEdifact\Problems;
use Duesentrieb26\PhpEdifact\Syntax\Segment;

/** INVOIC segments that are the same in ITEK 3.5 and 4.2. */
final class InvoicSegments
{
    /**
     * NAD with the party's VAT id, tax number and registration number (RFF+VA, FC, XA) and its contact.
     *
     * @return list<Segment>
     */
    public static function party(string $role, ?Party $party, ?string $registrationNumber, Problems $p, bool $withWeb): array
    {
        $segments = $party === null ? [] : Segments::party($role, $party, $p, $withWeb);
        if ($segments !== []) {
            array_splice($segments, 1, 0, [
                ...Segments::rff('VA', "party $role VAT id", $party->vatId, $p),
                ...Segments::rff('FC', "party $role tax number", $party->taxNumber, $p),
                ...Segments::rff('XA', "party $role registration number", $registrationNumber, $p),
            ]);
        }

        return $segments;
    }

    /**
     * Payment terms: value date (PAT+3), cash discounts (PAT+22) and the net due date (PAT+ZZZ).
     *
     * @return list<Segment>
     */
    public static function paymentTerms(Invoice $invoice, Problems $p): array
    {
        $s = [];
        if ($invoice->valueDate !== null) {
            $s[] = Segment::of('PAT', '3');
            $s[] = Segments::dayDtm('12', 'value date', $invoice->valueDate, $p);
        }
        foreach ($invoice->cashDiscounts as $discount) {
            // 5 = counted from the invoice date
            $s[] = Segment::of('PAT', '22', '', ['5', '', '', $p->id('cash discount days', $discount->days, 3) ?? '']);
            if ($discount->until !== null) {
                $s[] = Segments::dayDtm('343', 'cash discount date', $discount->until, $p);
            }
            $s[] = Segment::of('PCD', ['12', Num::toEdi('cash discount percentage', $discount->percent, $p)]);
        }
        $netDays = $p->id('net days', $invoice->netDays, 3);
        if ($netDays !== null || $invoice->netDueDate !== null) {
            $s[] = Segment::of('PAT', 'ZZZ', '', ['5', '', '', $netDays ?? '']);
            if ($invoice->netDueDate !== null) {
                $s[] = Segments::dayDtm('13', 'net due date', $invoice->netDueDate, $p);
            }
        }
        if (count($invoice->cashDiscounts) + ($invoice->valueDate !== null ? 1 : 0) + ($netDays !== null || $invoice->netDueDate !== null ? 1 : 0) > 6) {
            $p->add('at most 6 payment terms (value date, cash discounts, net due date) can be sent');
        }

        return $s;
    }

    /**
     * PRI segments of a line, at most two.
     *
     * @return list<Segment>
     */
    public static function prices(InvoiceLine $line, string $label, string $unit, bool $netFirst, Problems $p): array
    {
        if (count($line->prices) > 2) {
            $p->add("$label at most 2 prices (net and gross) can be sent");
        }
        $prices = array_values($line->prices);
        if ($netFirst) {
            usort($prices, static fn ($a, $b): int => ($a->type->value === 'NTP' ? 0 : 1) <=> ($b->type->value === 'NTP' ? 0 : 1));
        }

        return array_map(static fn ($price): Segment => Segment::of('PRI', [
            $price->type->value,
            Num::toEdi("$label price", $price->amount, $p),
            '',
            '',
            Num::toEdi("$label price basis", $price->basis, $p),
            $p->id("$label price unit", $price->unit, 3) ?? $unit,
        ]), $prices);
    }

    /**
     * The net multiplier group ALC ... SF with PCD+1.
     *
     * @param bool $likeTheFork true (ITEK 3.5): allowance A or, for a multiplier above 1, charge C, followed by the
     *                          money value (MOA+8); false (ITEK 4.2): qualifier J and no money value, as the guide says
     *
     * @return list<Segment>
     */
    public static function multiplier(InvoiceLine $line, string $label, bool $likeTheFork, Problems $p): array
    {
        if (!Text::isSet($line->netMultiplier)) {
            return [];
        }
        $multiplier = Num::toEdi("$label net multiplier", $line->netMultiplier, $p);
        // the float only decides allowance or charge; the value written is the string
        $qualifier = !$likeTheFork ? 'J' : ((float) $line->netMultiplier > 1.0 ? 'C' : 'A');
        $s = [Segment::of('ALC', $qualifier, '', '', '', 'SF'), Segment::of('PCD', ['1', $multiplier])];
        if ($likeTheFork && Text::isSet($line->discountAmount)) {
            $s[] = Segment::of('MOA', ['8', Num::toEdi("$label discount amount", $line->discountAmount, $p)]);
        }

        return $s;
    }

    /**
     * MOA with one amount; nothing when the amount is unset.
     *
     * @return list<Segment>
     */
    public static function moa(string $qualifier, string $label, ?string $amount, Problems $p): array
    {
        return Text::isSet($amount) ? [Segment::of('MOA', [$qualifier, Num::toEdi($label, $amount, $p)])] : [];
    }

    /** TAX+7+VAT with the rate and, from ITEK 4.2 on, the category. */
    public static function tax(string $label, string $rate, string $category, Problems $p): Segment
    {
        return Segment::of('TAX', '7', 'VAT', '', '', ['', '', '', Num::toEdi($label, $rate, $p)], $category);
    }
}

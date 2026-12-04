<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Profile\Itek35;

use Duesentrieb26\PhpEdifact\Document\Invoice;
use Duesentrieb26\PhpEdifact\Document\InvoiceFunction;
use Duesentrieb26\PhpEdifact\Document\InvoiceLine;
use Duesentrieb26\PhpEdifact\MessageTranslator;
use Duesentrieb26\PhpEdifact\Problems;
use Duesentrieb26\PhpEdifact\Profile\Itek\InvoicReader;
use Duesentrieb26\PhpEdifact\Profile\Itek\InvoicSegments;
use Duesentrieb26\PhpEdifact\Profile\Itek\Num;
use Duesentrieb26\PhpEdifact\Profile\Itek\Segments;
use Duesentrieb26\PhpEdifact\Profile\Itek\Text;
use Duesentrieb26\PhpEdifact\Syntax\Segment;

/**
 * INVOIC in ITEK/EDITEC 3.5 (UN/EDIFACT D.96B).
 *
 * Source: docs/specs/itek-3.5/Implementierungsrichtlinie_editec_invoic_version_3_5_November_2010.pdf.
 *
 * This message is in production through the fork `edifact-generator`; tests/fixtures/itek35/invoic-outbound.edi
 * is a real invoice it produced. The segment order and forms are the fork's, also where they differ from
 * the guide:
 *  - BGM carries the agency (380::89), FTX the reference as HAE:89 (strict receivers reject HAE::89),
 *  - parties come as SU, WS, AB, ST, IV, each followed by its RFF+VA/FC; one contact follows the last party that has one,
 *  - line: IMD without agency 89, QTY+12, DTM+35, PRI net before gross, RFF+VN, DTM+4, RFF+LI, RFF+AAJ, DTM+2,
 *    RFF+FI, allowances, then the multiplier group ALC+A++++SF / PCD+1 / MOA+8,
 *  - summary: MOA+79, MOA+125, MOA+56, MOA+9, TAX, MOA+150, charges.
 *  - PIA (GTIN) comes last in the line.
 * Fields the fork never wrote (FTX+INV, RFF+AFL, NAD+PW, PAT+3) sit where the guide puts them.
 */
final class InvoicTranslator implements MessageTranslator
{
    public function messageType(): string
    {
        return 'INVOIC';
    }

    public function version(): string
    {
        return 'D:96B:UN';
    }

    public function documentClass(): string
    {
        return Invoice::class;
    }

    public function fromSegments(array $segments): object
    {
        return InvoicReader::read($segments);
    }

    public function toSegments(object $document): array
    {
        \assert($document instanceof Invoice);
        $invoice = $document;
        $p = new Problems();

        $s = [Segment::of('BGM', [$invoice->type->value, '', '89'], $p->required('invoice number', $invoice->number, 35), $invoice->function->value)];
        $s[] = Segments::dayDtm('3', 'invoice date', $invoice->date, $p);
        if ($invoice->deliveryDate !== null) {
            $s[] = Segments::dayDtm('35', 'delivery date', $invoice->deliveryDate, $p);
        }
        array_push(
            $s,
            ...self::legalText('HAE', $invoice->feeReductionNote),
            ...self::legalText('ROU', $invoice->taxExemptionNote),
            ...Segments::ftx('OSI', $invoice->legalText),
            ...Segments::ftx('INV', $invoice->text),
        );
        $reference = Segments::rff('AFL', 'referenced invoice number', $invoice->referencedInvoiceNumber, $p);
        if ($reference === [] && $invoice->function === InvoiceFunction::Cancellation) {
            $p->add('a cancellation needs the number of the cancelled invoice');
        }
        if ($reference !== [] && $invoice->referencedInvoiceDate !== null) {
            $reference[] = Segments::dayDtm('3', 'referenced invoice date', $invoice->referencedInvoiceDate, $p);
        }
        array_push(
            $s,
            ...$reference,
            ...InvoicSegments::party('SU', $invoice->supplier, $invoice->supplierRegistrationNumber, $p, true),
            ...InvoicSegments::party('WS', $invoice->buyer, null, $p, true),
            ...InvoicSegments::party('AB', $invoice->centralPayer, null, $p, true),
            ...InvoicSegments::party('ST', $invoice->shipTo, null, $p, true),
            ...InvoicSegments::party('IV', $invoice->invoicee, null, $p, true),
            ...InvoicSegments::party('PW', $invoice->despatchFrom, null, $p, true),
        );
        if (($currency = $p->id('currency', $invoice->currency, 3)) !== null) {
            $s[] = Segment::of('CUX', ['2', $currency]);
        }
        array_push($s, ...InvoicSegments::paymentTerms($invoice, $p));

        if ($invoice->lines === []) {
            $p->add('an invoice needs at least one line');
        }
        foreach ($invoice->lines as $line) {
            array_push($s, ...self::line($line, $invoice, $p));
        }

        $s[] = Segment::of('UNS', 'S');
        if (!Text::isSet($invoice->taxableAmount)) {
            $p->add('the taxable amount is required');
        }
        if (!Text::isSet($invoice->payableAmount)) {
            $p->add('the payable amount is required');
        }
        array_push(
            $s,
            ...InvoicSegments::moa('79', 'line total', $invoice->lineTotal, $p),
            ...InvoicSegments::moa('125', 'taxable amount', $invoice->taxableAmount, $p),
            ...InvoicSegments::moa('56', 'goods value', $invoice->goodsValue, $p),
            ...InvoicSegments::moa('9', 'payable amount', $invoice->payableAmount, $p),
        );
        foreach ($invoice->taxes as $tax) {
            $s[] = InvoicSegments::tax('tax rate', $tax->rate, '', $p);
            array_push($s, ...InvoicSegments::moa('150', 'tax amount', $tax->amount, $p));
        }
        foreach ($invoice->charges as $charge) {
            array_push($s, ...Segments::allowance($charge, $p));
        }

        $p->throwIfAny();

        return $s;
    }

    /** @return list<Segment> */
    private static function line(InvoiceLine $line, Invoice $invoice, Problems $p): array
    {
        $label = sprintf('line %s:', trim($line->number));

        $number = $p->required('line number', $line->number, 6);
        $article = $p->id("$label article number", $line->articleNumber, 35);
        if ($article === null && !Text::isSet($line->specification)) {
            $p->add("$label needs an article number or a specification");
        }
        $s = [Segment::of('LIN', $number, $line->notBonusEligible ? '5' : '', $article === null ? '' : [$article, Segments::articleType($label, $line->articleNumberType, $p)])];
        array_push($s, ...Segments::lineTexts($line->specification, $line->texts, '', true));
        $unit = $p->id("$label unit", $line->unit, 3) ?? 'PCE';
        $s[] = Segment::of('QTY', ['12', Num::toEdi("$label quantity", $line->quantity, $p), $unit]);
        if ($line->deliveryDate !== null) {
            $s[] = Segments::dayDtm('35', "$label delivery date", $line->deliveryDate, $p);
        }
        array_push(
            $s,
            ...Segments::ftx('INV', $line->note),
            ...InvoicSegments::prices($line, $label, $unit, true, $p),
            ...Segments::rff('VN', "$label order number", $line->orderNumber, $p),
        );
        if ($line->orderDate !== null) {
            $s[] = Segments::dayDtm('4', "$label order date", $line->orderDate, $p);
        }
        array_push(
            $s,
            ...Segments::rff('LI', "$label order line number", $line->orderLineNumber, $p),
            ...Segments::rff('AAJ', "$label delivery note number", $line->deliveryNoteNumber, $p),
        );
        if ($line->deliveryNoteDate !== null) {
            $s[] = Segments::dayDtm('2', "$label delivery note date", $line->deliveryNoteDate, $p);
        }
        array_push($s, ...Segments::rff('FI', "$label delivery note line number", $line->deliveryNoteLineNumber, $p));
        foreach ($line->allowances as $allowance) {
            array_push($s, ...Segments::allowance($allowance, $p));
        }
        array_push($s, ...InvoicSegments::multiplier($line, $label, true, $p));
        // The fork puts the GTIN (PIA) at the very end of the line, not after LIN as the guide does.
        if (($gtin = $p->id("$label GTIN", $line->gtin, 35)) !== null) {
            $s[] = Segment::of('PIA', '1', [$gtin, 'EN']);
        }

        return $s;
    }

    /**
     * FTX+OSI with a text reference, written as "HAE:89" like the fork does.
     *
     * @return list<Segment>
     */
    private static function legalText(string $reference, ?string $text): array
    {
        $lines = Text::wrap($text ?? '', 70, 5);

        return $lines === [] ? [] : [Segment::of('FTX', 'OSI', '', [$reference, '89'], $lines)];
    }
}

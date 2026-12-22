<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Profile\Itek42;

use Duesentrieb26\PhpEdifact\Document\Date;
use Duesentrieb26\PhpEdifact\Document\Invoice;
use Duesentrieb26\PhpEdifact\Document\InvoiceFunction;
use Duesentrieb26\PhpEdifact\Document\InvoiceType;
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
 * INVOIC in ITEK/EDITEC 4.2 (UN/EDIFACT D.96B).
 *
 * Source: docs/specs/itek-4.2/INVOIC_4_2_DE.pdf. "No." below is the running segment number in that guide.
 * Segments are written in the order of the guide.
 *
 * Against ITEK 3.5: BGM and FTX carry no agency code, a message date (DTM+137) exists, the parties come as
 * supplier, invoicee, then the others, the tax rates are announced in the header, every line carries its
 * amount (MOA+203) before the prices, references carry their line as third component and their date as
 * DTM+171, taxes have a category and their taxable amount, and much more is mandatory.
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

        // No. 4 BGM
        if ($invoice->type === InvoiceType::Bonus) {
            $p->add('invoice type Bonus (33i) does not exist in ITEK 4.2');
        }
        $s = [Segment::of('BGM', $invoice->type->value, $p->required('invoice number', $invoice->number, 35), $invoice->function->value)];
        // No. 5-7 DTM invoice date, actual delivery date (mandatory), message date
        $s[] = Segments::dayDtm('3', 'invoice date', $invoice->date, $p);
        if ($invoice->deliveryDate === null) {
            $p->add('ITEK 4.2 needs the actual delivery date');
        } else {
            $s[] = Segments::dayDtm('35', 'delivery date', $invoice->deliveryDate, $p);
        }
        if ($invoice->messageDate !== null) {
            $s[] = Segments::dayDtm('137', 'message date', $invoice->messageDate, $p);
        }
        // No. 8-9 FTX legal texts, invoice text
        array_push(
            $s,
            ...self::legalText('HAE', $invoice->feeReductionNote),
            ...self::legalText('ROU', $invoice->taxExemptionNote),
            ...Segments::ftx('OSI', $invoice->legalText),
            ...Segments::ftx('INV', $invoice->text),
        );
        // No. 10-11 SG1 RFF+AFL with DTM+3
        $reference = Segments::rff('AFL', 'referenced invoice number', $invoice->referencedInvoiceNumber, $p);
        if ($reference === [] && $invoice->function === InvoiceFunction::Cancellation) {
            $p->add('a cancellation needs the number of the cancelled invoice');
        }
        if ($reference !== [] && $invoice->referencedInvoiceDate !== null) {
            $reference[] = Segments::dayDtm('3', 'referenced invoice date', $invoice->referencedInvoiceDate, $p);
        }
        // No. 13-24 SG2 NAD: supplier and invoicee (both mandatory), further partners, despatch location
        $supplier = InvoicSegments::party('SU', $invoice->supplier, $invoice->supplierRegistrationNumber, $p, false);
        $invoicee = InvoicSegments::party('IV', $invoice->invoicee, null, $p, false);
        if ($supplier === []) {         // an empty Party object counts as missing, too
            $p->add('ITEK 4.2 needs the supplier (NAD+SU)');
        }
        if ($invoicee === []) {
            $p->add('ITEK 4.2 needs the invoicee (NAD+IV)');
        }
        if ($supplier !== [] && !Text::isSet($invoice->supplier->vatId) && !Text::isSet($invoice->supplier->taxNumber)) {
            $p->add('ITEK 4.2 needs the VAT id or the tax number of the supplier');
        }
        array_push(
            $s,
            ...$reference,
            ...$supplier,
            ...$invoicee,
            ...InvoicSegments::party('WS', $invoice->buyer, null, $p, false),
            ...InvoicSegments::party('AB', $invoice->centralPayer, null, $p, false),
            ...InvoicSegments::party('ST', $invoice->shipTo, null, $p, false),
            ...InvoicSegments::party('PW', $invoice->despatchFrom, null, $p, false),
        );
        // No. 25 SG6 TAX: the rates used in this invoice
        if ($invoice->taxes === []) {
            $p->add('ITEK 4.2 needs at least one tax line');
        }
        foreach ($invoice->taxes as $tax) {
            $s[] = InvoicSegments::tax('tax rate', $tax->rate, $tax->category, $p);
        }
        // No. 26 SG7 CUX, mandatory
        $s[] = Segment::of('CUX', ['2', $p->required('currency', $invoice->currency, 3)]);
        // No. 27-33 SG8 PAT payment terms
        array_push($s, ...InvoicSegments::paymentTerms($invoice, $p));
        // No. 34-62 SG25 lines
        if ($invoice->lines === []) {
            $p->add('an invoice needs at least one line');
        }
        foreach ($invoice->lines as $line) {
            array_push($s, ...self::line($line, $invoice, $p));
        }
        // No. 63 UNS, No. 64 SG48 MOA totals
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
            ...InvoicSegments::moa('56', 'goods value', $invoice->goodsValue, $p),
            ...InvoicSegments::moa('125', 'taxable amount', $invoice->taxableAmount, $p),
            // not mandatory in the guide; the GC validator wants 79, 56, 125, 124 and 9 exactly once each
            ...InvoicSegments::moa('124', 'tax amount', $invoice->taxAmount, $p),
            ...InvoicSegments::moa('9', 'payable amount', $invoice->payableAmount, $p),
            // not mandatory in the guide; the GSH validator wants it as soon as there is a cash discount (PAT+22)
            ...InvoicSegments::moa('109', 'cash discountable amount', $invoice->cashDiscountableAmount, $p),
        );
        // No. 65-67 SG50 TAX with taxable amount and tax amount
        foreach ($invoice->taxes as $tax) {
            $s[] = InvoicSegments::tax('tax rate', $tax->rate, $tax->category, $p);
            // With one rate the invoice's taxable amount is that rate's; with several each rate needs its own.
            $taxable = InvoicSegments::moa('125', 'taxable amount', $tax->taxableAmount ?? (count($invoice->taxes) === 1 ? $invoice->taxableAmount : null), $p);
            $amount = InvoicSegments::moa('124', 'tax amount', $tax->amount, $p);
            if ($taxable === [] || $amount === []) {
                $p->add(sprintf('ITEK 4.2 needs the taxable amount and the tax amount for the rate %s', $tax->rate));
            }
            array_push($s, ...$taxable, ...$amount);
        }
        // No. 68-69 SG51 ALC charges on the whole invoice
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

        // No. 34 LIN
        $number = $p->required('line number', $line->number, 6);
        if ($number !== '' && preg_match('/^\d{1,6}\z/', $number) !== 1) {
            $p->add("$label the line number must be numeric in ITEK 4.2");
        }
        $article = $p->id("$label article number", $line->articleNumber, 35);
        $s = [Segment::of('LIN', $number, $line->notBonusEligible ? '5' : '', $article === null ? '' : [$article, Segments::articleType($label, $line->articleNumberType, $p)])];
        // No. 35 PIA GTIN
        if (($gtin = $p->id("$label GTIN", $line->gtin, 35)) !== null) {
            $s[] = Segment::of('PIA', '1', [$gtin, 'EN']);
        }
        // No. 36-38 IMD article text (mandatory), additional text
        if (!Text::isSet($line->specification)) {
            $p->add("$label ITEK 4.2 needs the article text (specification)");
        }
        array_push($s, ...Segments::lineTexts($line->specification, $line->texts, '', false));
        // No. 39 QTY
        $unit = $p->id("$label unit", $line->unit, 3) ?? 'PCE';
        $s[] = Segment::of('QTY', ['12', Num::toEdi("$label quantity", $line->quantity, $p), $unit]);
        // No. 41 DTM actual delivery date, mandatory; the invoice's is used when the line has none
        if ($line->deliveryDate !== null) {
            $s[] = Segments::dayDtm('35', "$label delivery date", $line->deliveryDate, $p);
        } elseif ($invoice->deliveryDate !== null) {
            $s[] = Segments::dtm('35', $invoice->deliveryDate);     // its precision is a problem of the invoice, once
        }
        // No. 43 FTX invoice text, No. 45 MOA line amount (mandatory), No. 46 PAT no cash discount
        $amount = InvoicSegments::moa('203', "$label line amount", $line->lineAmount, $p);
        if ($amount === []) {
            $p->add("$label ITEK 4.2 needs the line amount");
        }
        array_push($s, ...Segments::ftx('INV', $line->note), ...$amount);
        if ($line->noCashDiscount) {
            $s[] = Segment::of('PAT', 'NSF');
        }
        // No. 47 SG28 PRI (1 to 2)
        if ($line->prices === []) {
            $p->add("$label ITEK 4.2 needs a price");
        }
        array_push(
            $s,
            ...InvoicSegments::prices($line, $label, $unit, false, $p),
            // No. 48-51 SG29 references to order and delivery note
            ...self::reference('ON', "$label order number", $line->orderNumber, $line->orderLineNumber, $line->orderDate, $p),
            ...self::reference('AAJ', "$label delivery note number", $line->deliveryNoteNumber, $line->deliveryNoteLineNumber, $line->deliveryNoteDate, $p),
        );
        // No. 55-56 SG33 TAX with MOA+124
        if (Text::isSet($line->taxRate)) {
            $s[] = InvoicSegments::tax("$label tax rate", $line->taxRate, $line->taxCategory, $p);
            array_push($s, ...InvoicSegments::moa('124', "$label tax amount", $line->taxAmount, $p));
        }
        // No. 57-58 SG38 multiplier, No. 59-62 further allowances/charges
        array_push($s, ...InvoicSegments::multiplier($line, $label, false, $p));
        if (count($line->allowances) > 30) {
            $p->add("$label ITEK 4.2 allows at most 30 allowances/charges");
        }
        foreach ($line->allowances as $allowance) {
            array_push($s, ...Segments::allowance($allowance, $p));
        }

        return $s;
    }

    /**
     * FTX+OSI with a text reference (HAE, ROU).
     *
     * @return list<Segment>
     */
    private static function legalText(string $reference, ?string $text): array
    {
        $lines = Text::wrap($text ?? '', 70, 5);

        return $lines === [] ? [] : [Segment::of('FTX', 'OSI', '', $reference, $lines)];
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

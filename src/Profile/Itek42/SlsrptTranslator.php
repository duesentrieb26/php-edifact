<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Profile\Itek42;

use Duesentrieb26\PhpEdifact\Document\ArticleNumberType;
use Duesentrieb26\PhpEdifact\Document\PartyIdType;
use Duesentrieb26\PhpEdifact\Document\Sale;
use Duesentrieb26\PhpEdifact\Document\SalesLine;
use Duesentrieb26\PhpEdifact\Document\SalesLocation;
use Duesentrieb26\PhpEdifact\Document\SalesReport;
use Duesentrieb26\PhpEdifact\Document\SalesReportFunction;
use Duesentrieb26\PhpEdifact\Document\SalesReportType;
use Duesentrieb26\PhpEdifact\Exception\EdifactException;
use Duesentrieb26\PhpEdifact\MessageTranslator;
use Duesentrieb26\PhpEdifact\Problems;
use Duesentrieb26\PhpEdifact\Profile\Itek\Num;
use Duesentrieb26\PhpEdifact\Profile\Itek\Segments;
use Duesentrieb26\PhpEdifact\Profile\Itek\Text;
use Duesentrieb26\PhpEdifact\Syntax\Segment;

/**
 * SLSRPT (sales report, wholesaler to manufacturer) in ITEK/EDITEC 4.2 (UN/EDIFACT D.07B).
 *
 * Source: docs/specs/itek-4.2/SLSRPT_4_2_DE.pdf. "No." below is the running segment number in that guide.
 * Segments are written in the order of the guide. There is no ITEK 3.5 counterpart, so reading lives here too.
 * The version is the one in the page header of the guide; its UNH table is empty.
 *
 * Where the guide leaves a choice:
 * - The example shows a bare UNS; UNS+S is written, as everywhere else.
 * - The customer of a sale (NAD+BY): the guide lists neither an agency code for its id nor a contact, and its
 *   example sends the bare id. So the type of the id is not transmitted and a contact is a problem. A partner
 *   that sends either anyway is read.
 * - A sale refers to at most two of quote, delivery note, process and invoice (RFF twice at most). All four are
 *   read. The numbers have up to 70 characters here.
 * - Revenue and sales volume are one field each, for the line (MOA "up to 5 times", two qualifiers) as for the
 *   report (MOA "up to 9 times", two qualifiers).
 * - The line number is conditional in the guide; it is mandatory here, so that a problem can name its line.
 * - More than 200000 locations, or lines of a location, are a problem and are not translated at all: that
 *   would only cost memory.
 * - The id of a sales location is marked 9 or ZZZ, as in a NAD. Read as GLN are 9, 14 (as INVRPT marks a
 *   location) and no code.
 * - Reading follows the sections: the header ends at the first LOC or LIN, a location at the next LOC, a line at
 *   the next LIN, a sale at the next QTY; behind UNS only the totals are read. PIA and MOA of a line are read
 *   between its LIN and its first QTY only. A QTY that is no sale (not 153) is skipped together with what follows
 *   it. Where a segment comes more often than the guide allows, the first one counts.
 * - Lines without a sales location of their own (no LOC+162 before them) are kept in a location without id.
 *   The guide says the location is the wholesaler "in any case", so a partner may well leave it out, and the
 *   lines must not be lost. Such a report cannot be written again before the location has its id.
 */
final class SlsrptTranslator implements MessageTranslator
{
    private const MAX_GROUPS = 200000;

    public function messageType(): string
    {
        return 'SLSRPT';
    }

    public function version(): string
    {
        return 'D:07B:UN';
    }

    public function documentClass(): string
    {
        return SalesReport::class;
    }

    public function toSegments(object $document): array
    {
        \assert($document instanceof SalesReport);
        $report = $document;
        $p = new Problems();

        // No. 4 BGM
        $name = Text::cut($report->name, 35);
        if ($name === '') {
            $p->add('the name of the sales report is required');
        }
        $s = [Segment::of(
            'BGM',
            [$report->type->value, '', '', $name],
            $p->required('sales report number', $report->number, 35),
            $report->function->value,
        )];
        // No. 5 DTM document date, No. 6 DTM reporting period
        $s[] = Segments::dayDtm('137', 'document date', $report->date, $p);
        array_push($s, ...Segments::reportingPeriod('', $report->periodFrom, $report->periodTo, $p));
        // No. 7-12 SG2 NAD with SG3 CTA/COM: manufacturer, wholesaler
        array_push(
            $s,
            ...Segments::requiredParty('SU', 'supplier', $report->supplier, $p),
            ...Segments::requiredParty('WS', 'buyer', $report->buyer, $p),
        );
        // No. 13-22 SG6 sales locations with their lines
        if (count($report->locations) > self::MAX_GROUPS) {
            $p->add(sprintf('ITEK 4.2 allows at most %d sales locations', self::MAX_GROUPS));
        } else {
            foreach (array_values($report->locations) as $i => $location) {
                \assert($location instanceof SalesLocation);
                $label = sprintf('location %d:', $i + 1);
                // No. 13 LOC
                $s[] = Segment::of('LOC', '162', [
                    $p->required("$label id", $location->id, 35),
                    '',
                    $location->idType->value,
                    Text::cut($location->name, 256),
                ]);
                // No. 14-22 SG8 lines
                if (count($location->lines) > self::MAX_GROUPS) {
                    $p->add(sprintf('%s ITEK 4.2 allows at most %d lines in a sales location', $label, self::MAX_GROUPS));

                    continue;
                }
                foreach ($location->lines as $line) {
                    array_push($s, ...self::line($line, $label, $p));
                }
            }
        }
        // No. 23 UNS, No. 24 MOA totals
        $s[] = Segment::of('UNS', 'S');
        array_push($s, ...self::amounts([
            '39' => ['total revenue', $report->totalRevenue],
            '122' => ['total sales volume', $report->totalSalesVolume],
        ], $p));

        $p->throwIfAny();

        return $s;
    }

    /** @return list<Segment> */
    private static function line(SalesLine $line, string $location, Problems $p): array
    {
        $label = sprintf('%s line %s:', $location, trim($line->number));

        // No. 14 LIN: the number is an..6 here, so it is not checked for digits
        $number = $p->required("$location line number", $line->number, 6);
        $article = $p->required("$label article number", $line->articleNumber, 35);
        $type = Segments::articleType($label, $line->articleNumberType, $p, ArticleNumberType::Buyer, ArticleNumberType::ProductGroup);
        $s = [Segment::of('LIN', $number, '', [$article, $type])];
        // No. 15 PIA wholesaler's article number and GTIN: the parts that are set
        $parts = [];
        $numbers = ['BP' => ["wholesaler's article number", $line->buyerArticleNumber], 'EN' => ['GTIN', $line->gtin]];
        foreach ($numbers as $code => [$name, $value]) {
            if (($value = $p->id("$label $name", $value, 35)) !== null) {
                $parts[] = [$value, $code];
            }
        }
        if ($parts !== []) {
            $s[] = Segment::of('PIA', '1', ...$parts);
        }
        // No. 16 PIA batch and serial numbers: 9998 segments of five
        array_push($s, ...Segments::batchesAndSerials($line->batchNumbers, $line->serialNumbers, [], $label, '', 49990, $p));
        // No. 17 PIA product group
        if (($group = $p->id("$label product group", $line->productGroup, 35)) !== null) {
            $s[] = Segment::of('PIA', '1', [$group, 'CG']);
        }
        // No. 18 MOA revenue and sales volume
        array_push($s, ...self::amounts([
            '38' => ["$label revenue", $line->revenue],
            '121' => ["$label sales volume", $line->salesVolume],
        ], $p));
        // No. 19-22 SG10 sales (max 999)
        if (count($line->sales) > 999) {
            $p->add("$label ITEK 4.2 allows at most 999 sales in a line");
        }
        foreach (array_values($line->sales) as $i => $sale) {
            array_push($s, ...self::sale($sale, sprintf('%s sale %d:', $label, $i + 1), $p));
        }

        return $s;
    }

    /** @return list<Segment> */
    private static function sale(Sale $sale, string $label, Problems $p): array
    {
        // No. 19 QTY
        $s = [Segment::of('QTY', ['153', Num::toEdi("$label quantity", $sale->quantity, $p), $p->id("$label unit", $sale->unit, 8) ?? 'PCE'])];
        // No. 20 NAD customer: the id without its agency code, no CTA/COM
        $customer = $sale->customer === null ? [] : Segments::party('BY', $sale->customer, $p, false, $label);
        if (count($customer) > 1) {
            $p->add("$label the customer of a sale carries no contact");
        }
        if ($customer !== []) {
            $s[] = new Segment('NAD', [['BY'], [$customer[0]->get(1)], ...array_slice($customer[0]->elements, 2)]);
        }
        // No. 21 DTM delivery note date, invoice date
        if ($sale->deliveryNoteDate !== null) {
            $s[] = Segments::dayDtm('22', "$label delivery note date", $sale->deliveryNoteDate, $p, true);
        }
        if ($sale->invoiceDate !== null) {
            $s[] = Segments::dayDtm('149', "$label invoice date", $sale->invoiceDate, $p, true);
        }
        // No. 22 RFF (max 2)
        $references = [];
        $numbers = [
            'AAG' => ['quote number', $sale->quoteNumber],
            'AAJ' => ['delivery note number', $sale->deliveryNoteNumber],
            'ACE' => ['process number of the supplier', $sale->supplierProcessNumber],
            'AFL' => ['invoice number', $sale->invoiceNumber],
        ];
        foreach ($numbers as $code => [$name, $value]) {
            if (($value = $p->id("$label $name", $value, 70)) !== null) {
                $references[] = Segment::of('RFF', [$code, $value]);
            }
        }
        if (count($references) > 2) {
            $p->add("$label ITEK 4.2 allows at most 2 of quote, delivery note, process and invoice number");
        }

        return [...$s, ...$references];
    }

    /**
     * MOA for each amount that is set.
     *
     * @param array<int|string, array{0: string, 1: ?string}> $amounts qualifier => label and decimal string
     *
     * @return list<Segment>
     */
    private static function amounts(array $amounts, Problems $p): array
    {
        $s = [];
        foreach ($amounts as $qualifier => [$label, $amount]) {
            if (Text::isSet($amount)) {
                $s[] = Segment::of('MOA', [(string) $qualifier, Num::toEdi($label, $amount, $p)]);
            }
        }

        return $s;
    }

    public function fromSegments(array $segments): object
    {
        $header = [];
        $totals = [];
        $locations = [];
        $section = 'header';    // 'header' until the first LOC or LIN, then 'lines', and 'summary' behind UNS
        $location = null;       // the sales location the next line belongs to; null after a LOC of another kind
        $line = null;
        $inLineHead = false;    // between a LIN and its first QTY: where PIA and MOA of the line belong
        $sale = null;           // the sale whose details follow; null after a LIN and after a QTY that is no sale
        $party = null;

        foreach ($segments as $segment) {
            if (!in_array($segment->tag, ['CTA', 'COM'], true)) {
                $party = $segment->tag === 'NAD' ? Segments::readParty($segment) : null;
            }
            $qualifier = $segment->get(0);

            if ($section === 'summary') {
                $field = ['39' => 'totalRevenue', '122' => 'totalSalesVolume'][$qualifier] ?? null;
                if ($segment->tag === 'MOA' && $field !== null) {
                    $totals[$field] ??= Num::fromEdi($segment->get(0, 1));
                }

                continue;
            }

            switch ($segment->tag) {
                case 'BGM':
                    if (!isset($header['type'])) {
                        $header['type'] = SalesReportType::tryFrom($qualifier)
                            ?? throw new EdifactException(sprintf("Unknown sales report type '%s' in BGM", $qualifier));
                        $header['name'] = $segment->get(0, 3);
                        $header['number'] = $segment->get(1);
                        $function = $segment->get(2);
                        $header['function'] = $function === '' ? SalesReportFunction::Original : (SalesReportFunction::tryFrom($function)
                            ?? throw new EdifactException(sprintf("Unknown function '%s' in BGM", $function)));
                    }
                    break;
                case 'DTM':
                    if ($section === 'header') {
                        $field = ['137' => 'date', '90' => 'periodFrom', '91' => 'periodTo'][$qualifier] ?? null;
                        if ($field !== null) {
                            $header[$field] ??= Segments::date($segment);
                        }
                    } elseif ($sale !== null) {
                        $field = ['22' => 'deliveryNoteDate', '149' => 'invoiceDate'][$qualifier] ?? null;
                        if ($field !== null) {
                            $sale->$field ??= Segments::date($segment);
                        }
                    }
                    break;
                case 'NAD':
                    if ($section === 'header') {
                        $field = ['SU' => 'supplier', 'WS' => 'buyer'][$qualifier] ?? null;
                        if ($field !== null && Segments::noParty($header[$field] ?? null)) {
                            $header[$field] = $party;
                        }
                    } elseif ($sale !== null && $qualifier === 'BY' && Segments::noParty($sale->customer)) {
                        $sale->customer = $party;
                    }
                    break;
                case 'CTA':
                case 'COM':
                    if ($party !== null) {
                        Segments::readContact($party, $segment);
                    }
                    break;
                case 'LOC':
                    $section = 'lines';
                    $location = null;
                    $line = null;
                    $inLineHead = false;
                    $sale = null;
                    if ($qualifier === '162') {
                        $isGln = in_array($segment->get(1, 2), ['', '9', '14'], true);
                        $locations[] = $location = new SalesLocation(
                            Text::opt($segment->get(1)),
                            Text::opt($segment->get(1, 3)),
                            $isGln ? PartyIdType::Gln : PartyIdType::Bilateral,
                        );
                    }
                    break;
                case 'LIN':
                    $section = 'lines';
                    if ($location === null) {
                        $locations[] = $location = new SalesLocation();
                    }
                    $location->lines[] = $line = new SalesLine(
                        number: $qualifier,
                        articleNumber: Text::opt($segment->get(2)),
                        articleNumberType: Segments::readArticleType($segment),
                    );
                    $inLineHead = true;
                    $sale = null;
                    break;
                case 'PIA':
                    if (!$inLineHead) {
                        break;
                    }
                    foreach (array_slice($segment->elements, 1) as $part) {
                        $field = ['BP' => 'buyerArticleNumber', 'EN' => 'gtin', 'CG' => 'productGroup'][$part[1] ?? ''] ?? null;
                        if ($field !== null) {
                            $line->$field ??= Text::opt($part[0] ?? '');
                        }
                    }
                    $ranges = [];       // SLSRPT knows no ranges of serial numbers
                    Segments::readBatchesAndSerials($segment, $line->batchNumbers, $line->serialNumbers, $ranges);
                    break;
                case 'MOA':
                    $field = ['38' => 'revenue', '121' => 'salesVolume'][$qualifier] ?? null;
                    if ($inLineHead && $field !== null) {
                        $line->$field ??= Num::fromEdi($segment->get(0, 1));
                    }
                    break;
                case 'QTY':
                    $inLineHead = false;
                    $sale = null;
                    if ($line !== null && $qualifier === '153') {
                        $line->sales[] = $sale = new Sale(Num::fromEdi($segment->get(0, 1)), $segment->get(0, 2) ?: 'PCE');
                    }
                    break;
                case 'RFF':
                    $field = [
                        'AAG' => 'quoteNumber',
                        'AAJ' => 'deliveryNoteNumber',
                        'ACE' => 'supplierProcessNumber',
                        'AFL' => 'invoiceNumber',
                    ][$qualifier] ?? null;
                    if ($sale !== null && $field !== null) {
                        $sale->$field ??= Text::opt($segment->get(0, 1));
                    }
                    break;
                case 'UNS':
                    if ($qualifier !== 'D') {       // UNS+D would separate header and lines
                        $section = 'summary';
                    }
                    break;
            }
        }

        if (!isset($header['type'], $header['date'])) {
            throw new EdifactException('SLSRPT needs a BGM and a document date (DTM+137)');
        }

        return new SalesReport(...$header, ...$totals, locations: $locations);
    }
}

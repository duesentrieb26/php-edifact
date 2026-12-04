<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Profile\Itek42;

use Duesentrieb26\PhpEdifact\Document\Date;
use Duesentrieb26\PhpEdifact\Document\DatePrecision;
use Duesentrieb26\PhpEdifact\Document\ProductDateKind;
use Duesentrieb26\PhpEdifact\Document\ReturnRequest;
use Duesentrieb26\PhpEdifact\Document\ReturnRequestLine;
use Duesentrieb26\PhpEdifact\Exception\EdifactException;
use Duesentrieb26\PhpEdifact\MessageTranslator;
use Duesentrieb26\PhpEdifact\Problems;
use Duesentrieb26\PhpEdifact\Profile\Itek\Num;
use Duesentrieb26\PhpEdifact\Profile\Itek\Segments;
use Duesentrieb26\PhpEdifact\Profile\Itek\Text;
use Duesentrieb26\PhpEdifact\Syntax\Segment;

/**
 * RETANN (request to return goods, wholesaler to manufacturer) in ITEK/EDITEC 4.2 (UN/EDIFACT D.07B).
 *
 * Source: docs/specs/itek-4.2/RETANN_4_2_DE.pdf. "No." below is the running segment number in that guide.
 * Segments are written in the order of the guide. There is no ITEK 3.5 counterpart, so reading lives here too.
 *
 * Where the guide contradicts itself:
 * - The return reason (CDI) is a string, not an enum: the list has 63I twice with two meanings, and the text
 *   names 60I, which the list does not have.
 * - The product date is written as a day (102) or a year (602), whichever the document holds; the guide gives
 *   602 for the year built and shows 102 in its example. Both are read.
 * - The pickup address is an id or a full address (the guide's hint), not always a full address (its table).
 * - Reference numbers may have 70 characters in the guide; the lib keeps its 35, as everywhere else.
 */
final class RetannTranslator implements MessageTranslator
{
    public function messageType(): string
    {
        return 'RETANN';
    }

    public function version(): string
    {
        return 'D:07B:UN';
    }

    public function documentClass(): string
    {
        return ReturnRequest::class;
    }

    public function toSegments(object $document): array
    {
        \assert($document instanceof ReturnRequest);
        $request = $document;
        $p = new Problems();

        // No. 4 BGM, No. 5 DTM document date
        $s = [Segment::of('BGM', '70E', $p->required('return request number', $request->number, 35), '9')];
        $s[] = Segments::dayDtm('137', 'document date', $request->date, $p);
        // No. 6-14 SG3 NAD with SG5 CTA/COM
        array_push(
            $s,
            ...Segments::requiredParty('SU', 'supplier', $request->supplier, $p),
            ...Segments::requiredParty('WS', 'buyer', $request->buyer, $p),
            ...ReturnSegments::pickupAddress($request->pickupAddress, $p),
        );
        // No. 15-23 SG11 lines
        if ($request->lines === []) {
            $p->add('a return request needs at least one line');
        }
        foreach ($request->lines as $line) {
            array_push($s, ...self::line($line, $p));
        }
        // No. 24 UNS
        $s[] = Segment::of('UNS', 'S');

        $p->throwIfAny();

        return $s;
    }

    /** @return list<Segment> */
    private static function line(ReturnRequestLine $line, Problems $p): array
    {
        $label = sprintf('line %s:', trim($line->number));

        // No. 15 LIN, No. 16 PIA batch and serial numbers, No. 17 IMD specification
        $s = ReturnSegments::lineHead($line, $label, $p);
        // No. 18 DTM expiry date, calibration year or year built
        if (($line->productDate === null) !== ($line->productDateKind === null)) {
            $p->add("$label the product date and its kind belong together");
        } elseif ($line->productDate !== null) {
            if (!in_array($line->productDate->precision, [DatePrecision::Day, DatePrecision::Year], true)) {
                $p->add("$label the product date is a day or a year");
            }
            $s[] = Segments::dtm($line->productDateKind->value, $line->productDate);
        }
        // No. 19 FTX
        array_push($s, ...Segments::ftx('AAI', $line->text));
        // No. 20 QTY quantity to be returned
        if (Text::isSet($line->quantity)) {
            $s[] = Segment::of('QTY', ['61', Num::toEdi("$label quantity", $line->quantity, $p), $p->id("$label unit", $line->unit, 3) ?? 'PCE']);
        } else {
            $p->add("$label quantity is required");
        }
        // No. 21 CDI return reason
        $s[] = Segment::of('CDI', '3E', [$p->required("$label return reason", $line->reason, 3), '', '', Text::cut($line->reasonText, 70)]);
        // No. 22-23 SG15 RFF with DTM+171: delivery note and invoice
        array_push(
            $s,
            ...self::reference('AAJ', "$label delivery note", $line->deliveryNoteNumber, $line->deliveryNoteLineNumber, $line->deliveryNoteDate, $p),
            ...self::reference('AFL', "$label invoice", $line->invoiceNumber, $line->invoiceLineNumber, $line->invoiceDate, $p),
        );

        return $s;
    }

    /**
     * RFF with the line in the referenced document, followed by that document's date.
     *
     * @return list<Segment>
     */
    private static function reference(string $qualifier, string $label, ?string $number, ?string $lineNumber, ?Date $date, Problems $p): array
    {
        $s = Segments::rff($qualifier, "$label number", $number, $p, $lineNumber);
        if (Text::isSet($lineNumber) && preg_match('/^\d+\z/', trim($lineNumber)) !== 1) {
            $p->add("$label line must be numeric");
        }
        if ($s === [] && ($date !== null || Text::isSet($lineNumber))) {
            $p->add("$label: a line or a date cannot be sent without the number");
        } elseif ($date !== null) {
            $s[] = Segments::dayDtm('171', "$label date", $date, $p, true);
        }

        return $s;
    }

    public function fromSegments(array $segments): object
    {
        $header = [];
        $lines = [];
        $line = null;
        $party = null;
        $specification = [];
        $reference = null;      // 'deliveryNote' or 'invoice' while the segment before was that RFF
        $closeLine = static function () use (&$line, &$lines, &$specification): void {
            if ($line !== null) {
                if ($line->quantity === '') {
                    throw new EdifactException(sprintf('Line %s has no quantity (QTY+61)', $line->number));
                }
                $line->specification = $specification === [] ? null : implode(' ', $specification);
                $lines[] = $line;
            }
            $specification = [];
        };

        foreach ($segments as $segment) {
            if ($segment->tag === 'UNS' && $segment->get(0) !== 'D') {
                break;      // UNS+D would separate header and lines; any other UNS ends the lines
            }
            if ($segment->tag !== 'CTA' && $segment->tag !== 'COM') {
                $party = $segment->tag === 'NAD' ? Segments::readParty($segment) : null;
            }
            $dated = $segment->tag === 'DTM' ? $reference : null;
            $reference = null;
            $qualifier = $segment->get(0);

            switch ($segment->tag) {
                case 'BGM':
                    if (isset($header['number'])) {
                        break;
                    }
                    if ($qualifier !== '70E') {
                        throw new EdifactException(sprintf("Unknown return request type '%s' in BGM", $qualifier));
                    }
                    $header['number'] = $segment->get(1);
                    break;
                case 'DTM':
                    if ($line === null) {
                        if ($qualifier === '137') {
                            $header['date'] ??= Segments::date($segment);
                        }
                    } elseif ($qualifier === '171') {
                        if ($dated !== null) {      // without a reference right before it, it belongs to nothing
                            $line->{$dated . 'Date'} = Segments::date($segment);
                        }
                    } elseif (($kind = ProductDateKind::tryFrom($qualifier)) !== null) {
                        $line->productDate = Segments::date($segment);
                        $line->productDateKind = $kind;
                    }
                    break;
                case 'NAD':
                    $field = ['SU' => 'supplier', 'WS' => 'buyer', 'SF' => 'pickupAddress'][$qualifier] ?? null;
                    if ($line === null && $field !== null && Segments::noParty($header[$field] ?? null)) {
                        $header[$field] = $party;
                    }
                    break;
                case 'CTA':
                case 'COM':
                    if ($party !== null) {
                        Segments::readContact($party, $segment);
                    }
                    break;
                case 'LIN':
                    $closeLine();
                    $line = new ReturnRequestLine(
                        number: $qualifier,
                        quantity: '',
                        articleNumber: Text::opt($segment->get(2)),
                        articleNumberType: Segments::readArticleType($segment),
                    );
                    break;
                case 'PIA':
                    if ($line !== null) {
                        Segments::readBatchesAndSerials($segment, $line->batchNumbers, $line->serialNumbers, $line->serialNumberRanges);
                    }
                    break;
                case 'IMD':
                    if ($line !== null && $segment->get(2) === 'SP') {
                        $specification[] = Segments::imdText($segment);
                    }
                    break;
                case 'FTX':
                    if ($line !== null && $qualifier === 'AAI') {
                        $line->text = Segments::readFtx($segment);
                    }
                    break;
                case 'QTY':
                    if ($line !== null && $qualifier === '61') {
                        $line->quantity = Num::fromEdi($segment->get(0, 1));
                        $line->unit = $segment->get(0, 2) ?: 'PCE';
                    }
                    break;
                case 'CDI':
                    // The first CDI is the reason. A further one (60I: in original packaging) is not taken for it.
                    if ($line !== null && $line->reason === null) {
                        $line->reason = Text::opt($segment->get(1));
                        $line->reasonText = Text::opt($segment->get(1, 3));
                    }
                    break;
                case 'RFF':
                    $field = ['AAJ' => 'deliveryNote', 'AFL' => 'invoice'][$qualifier] ?? null;
                    // The document holds one delivery note and one invoice per line: of several, the first counts.
                    if ($line !== null && $field !== null && $line->{$field . 'Number'} === null) {
                        $line->{$field . 'Number'} = Text::opt($segment->get(0, 1));
                        $line->{$field . 'LineNumber'} = Text::opt($segment->get(0, 2));
                        $reference = $field;
                    }
                    break;
            }
        }
        $closeLine();

        if (!isset($header['number'], $header['date'])) {
            throw new EdifactException('RETANN needs a BGM and a document date (DTM+137)');
        }

        return new ReturnRequest(...$header, lines: $lines);
    }
}

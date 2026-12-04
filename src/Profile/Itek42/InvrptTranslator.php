<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Profile\Itek42;

use Duesentrieb26\PhpEdifact\Document\InventoryArticleKind;
use Duesentrieb26\PhpEdifact\Document\InventoryDirection;
use Duesentrieb26\PhpEdifact\Document\InventoryLine;
use Duesentrieb26\PhpEdifact\Document\InventoryLocation;
use Duesentrieb26\PhpEdifact\Document\InventoryOrder;
use Duesentrieb26\PhpEdifact\Document\InventoryQuantity;
use Duesentrieb26\PhpEdifact\Document\InventoryQuantityKind;
use Duesentrieb26\PhpEdifact\Document\InventoryReferenceType;
use Duesentrieb26\PhpEdifact\Document\InventoryReport;
use Duesentrieb26\PhpEdifact\Document\InventoryReportType;
use Duesentrieb26\PhpEdifact\Document\PartyIdType;
use Duesentrieb26\PhpEdifact\Exception\EdifactException;
use Duesentrieb26\PhpEdifact\MessageTranslator;
use Duesentrieb26\PhpEdifact\Problems;
use Duesentrieb26\PhpEdifact\Profile\Itek\Num;
use Duesentrieb26\PhpEdifact\Profile\Itek\Segments;
use Duesentrieb26\PhpEdifact\Profile\Itek\Text;
use Duesentrieb26\PhpEdifact\Syntax\Segment;

/**
 * INVRPT (inventory report, wholesaler to manufacturer; with type 35E manufacturer to wholesaler) in
 * ITEK/EDITEC 4.2 (UN/EDIFACT D.96B).
 *
 * Source: docs/specs/itek-4.2/INVRPT_4_2_DE.pdf. "No." below is the running segment number in that guide.
 * Segments are written in the order of the guide. There is no ITEK 3.5 counterpart, so reading lives here too.
 * The message has no UNS.
 *
 * Where the guide leaves a choice:
 * - It describes four groups of quantities; in UN/EDIFACT they are one group (SG11). Quantities are written in
 *   the order of the document. The limit of 999 holds per group of the guide.
 * - Reporting period of goods received and sold: the guide lists its DTM as mandatory, twice at most, and its
 *   example sends the start only. One of the two ends is enough.
 * - The direction of a transfer (INV) is a field of its own and is not derived from the kind of quantity:
 *   the example combines 48Z (incoming) with INV+1 (outgoing).
 * - PIA: its first part is mandatory and carries the wholesaler's article number (BP), so storage location,
 *   storage bin and GTIN need it.
 * - The id of a transfer location is a GLN with code 14 here, not 9 as in a NAD. Read as GLN are 14, 9 and no code.
 * - Details that do not belong to a kind of quantity are a problem when writing. When reading they stay with
 *   the quantity (e.g. a location behind a stock quantity): what can be assigned is not thrown away.
 * - Reading follows the sections: the header ends at the first LIN, a line at the next LIN, a quantity at the
 *   next QTY, and a date (DTM+137) belongs to the order (RFF+ON) right before it. PIA and the reference of a
 *   line (RFF+CO/VN) are read between its LIN and its first QTY only. A quantity of a kind the
 *   guide does not know is skipped together with what follows it. Where a segment comes more often than the
 *   guide allows, the first one counts.
 */
final class InvrptTranslator implements MessageTranslator
{
    public function messageType(): string
    {
        return 'INVRPT';
    }

    public function version(): string
    {
        return 'D:96B:UN';
    }

    public function documentClass(): string
    {
        return InventoryReport::class;
    }

    public function toSegments(object $document): array
    {
        \assert($document instanceof InventoryReport);
        $report = $document;
        $p = new Problems();

        // No. 4 BGM, No. 5 DTM document date
        $s = [Segment::of('BGM', $report->type->value, $p->required('inventory report number', $report->number, 35))];
        $s[] = Segments::dayDtm('137', 'document date', $report->date, $p);
        // No. 6 SG1 RFF+ACE (max 10)
        if (count($report->buyerProcessNumbers) > 10) {
            $p->add('ITEK 4.2 allows at most 10 process numbers of the wholesaler');
        }
        foreach ($report->buyerProcessNumbers as $number) {
            array_push($s, ...Segments::rff('ACE', 'process number of the wholesaler', $number, $p));
        }
        // No. 7-12 SG2 NAD with SG4 CTA/COM: wholesaler, manufacturer
        array_push(
            $s,
            ...Segments::requiredParty('WS', 'buyer', $report->buyer, $p),
            ...Segments::requiredParty('SU', 'supplier', $report->supplier, $p),
        );
        // No. 13-15 consignee: id, name and full address are mandatory
        $consignee = $report->consignee === null ? [] : Segments::party('DP', $report->consignee, $p, false);
        if ($consignee !== []) {
            Segments::requireParty('consignee', $report->consignee, true, true, $p);
        }
        array_push($s, ...$consignee);
        // No. 16-28 SG9 lines (max 9999)
        if (count($report->lines) > 9999) {
            $p->add('ITEK 4.2 allows at most 9999 lines in an inventory report');
        }
        foreach ($report->lines as $line) {
            array_push($s, ...self::line($line, $p));
        }

        $p->throwIfAny();

        return $s;
    }

    /** @return list<Segment> */
    private static function line(InventoryLine $line, Problems $p): array
    {
        $label = sprintf('line %s:', trim($line->number));

        // No. 16 LIN: the line number is numeric, article kind and article number are mandatory
        $number = $p->required('line number', $line->number, 6);
        if ($number !== '' && preg_match('/^\d{1,6}\z/', $number) !== 1) {
            $p->add("$label the line number must be numeric in ITEK 4.2");
        }
        $article = $p->required("$label article number", $line->articleNumber, 35);
        $s = [Segment::of('LIN', $number, $line->articleKind->value, [$article, Segments::articleType($label, $line->articleNumberType, $p)])];
        // No. 17 PIA: the parts that are set, in the order of the guide
        $parts = [];
        $numbers = [
            'BP' => ["wholesaler's article number", $line->buyerArticleNumber],
            'XLO' => ['storage location', $line->storageLocation],
            'XLP' => ['storage bin', $line->storageBin],
            'EN' => ['GTIN', $line->gtin],
        ];
        foreach ($numbers as $code => [$name, $value]) {
            if (($value = $p->id("$label $name", $value, 35)) !== null) {
                $parts[] = [$value, $code];
            }
        }
        if ($parts !== []) {
            if ($parts[0][1] !== 'BP') {
                $p->add("$label storage location, storage bin and GTIN need the wholesaler's article number");
            }
            $s[] = Segment::of('PIA', '1', ...$parts);
        }
        // No. 18 SG10 RFF project or order, with its line
        if (Text::isSet($line->referenceNumber) !== Text::isSet($line->referenceLineNumber)) {
            $p->add("$label a reference needs its number and its line number");
        }
        array_push($s, ...Segments::rff($line->referenceType->value, "$label reference", $line->referenceNumber, $p, $line->referenceLineNumber));
        // No. 19-28 SG11 quantities (max 999 per group of the guide)
        $counts = [];
        foreach ($line->quantities as $quantity) {
            $group = self::group($quantity->kind);
            $counts[$group] = ($counts[$group] ?? 0) + 1;
            array_push($s, ...self::quantity($quantity, $group, sprintf('%s quantity %s', $label, $quantity->kind->value), $p));
        }
        foreach ($counts as $group => $count) {
            if ($count > 999) {
                $p->add("$label ITEK 4.2 allows at most 999 quantities of the group \"$group\"");
            }
        }

        return $s;
    }

    /** The four groups of quantities the guide describes; each has details of its own. */
    private static function group(InventoryQuantityKind $kind): string
    {
        return match ($kind) {
            InventoryQuantityKind::OpenOrders => 'open orders',
            InventoryQuantityKind::GoodsReceived, InventoryQuantityKind::Sold => 'goods received and sold',
            InventoryQuantityKind::PlannedTransferOut, InventoryQuantityKind::PlannedTransferIn,
            InventoryQuantityKind::TransferOut, InventoryQuantityKind::TransferIn => 'transfer',
            default => 'plain',
        };
    }

    /** @return list<Segment> */
    private static function quantity(InventoryQuantity $quantity, string $group, string $label, Problems $p): array
    {
        // No. 19, 20, 23, 25 QTY
        $s = [Segment::of('QTY', [$quantity->kind->value, Num::toEdi($label, $quantity->quantity, $p), $p->id("$label unit", $quantity->unit, 3) ?? 'PCE'])];
        $foreign = array_keys(array_filter([
            'orders' => $group !== 'open orders' && $quantity->orders !== [],
            'reporting period' => $group !== 'goods received and sold' && ($quantity->periodFrom !== null || $quantity->periodTo !== null),
            'direction, locations or movement date' => $group !== 'transfer'
                && ($quantity->direction !== null || $quantity->locations !== [] || $quantity->movementDate !== null),
        ]));
        if ($foreign !== []) {
            $p->add(sprintf('%s: this kind of quantity carries no %s', $label, implode(' and no ', $foreign)));
        }

        if ($group === 'open orders') {
            // No. 21 SG14 RFF+ON (max 10), No. 22 DTM order date
            if (count($quantity->orders) > 10) {
                $p->add("$label: ITEK 4.2 allows at most 10 open orders");
            }
            foreach ($quantity->orders as $order) {
                \assert($order instanceof InventoryOrder);
                $s[] = Segment::of('RFF', ['ON', $p->required("$label: order number", $order->number, 35), $p->id("$label: order line", $order->lineNumber, 6) ?? '']);
                if ($order->date !== null) {
                    $s[] = Segments::dayDtm('137', "$label: order date", $order->date, $p);
                }
            }
        } elseif ($group === 'goods received and sold') {
            // No. 24 DTM start and end of the reporting period, at least one of them
            if ($quantity->periodFrom === null && $quantity->periodTo === null) {
                $p->add("$label: the reporting period (periodFrom or periodTo) is required");
            }
            array_push($s, ...Segments::reportingPeriod("$label: ", $quantity->periodFrom, $quantity->periodTo, $p));
        } elseif ($group === 'transfer') {
            // No. 26 INV direction
            if ($quantity->direction === null) {
                $p->add("$label: a transfer needs its direction");
            } else {
                $s[] = Segment::of('INV', $quantity->direction->value);
            }
            // No. 27 LOC (1 to 5)
            if ($quantity->locations === [] || count($quantity->locations) > 5) {
                $p->add("$label: a transfer needs 1 to 5 locations");
            }
            foreach ($quantity->locations as $location) {
                \assert($location instanceof InventoryLocation);
                $name = Text::cut($location->name, 70);
                if ($name === '') {
                    $p->add("$label: location name is required");
                }
                $s[] = Segment::of('LOC', '249', [
                    $p->required("$label: location id", $location->id, 25),
                    '',
                    $location->idType === PartyIdType::Gln ? '14' : 'ZZZ',
                    $name,
                ]);
            }
            // No. 28 DTM date of the movement
            if ($quantity->movementDate === null) {
                $p->add("$label: a transfer needs its movement date");
            } else {
                $s[] = Segments::dayDtm('50', "$label: movement date", $quantity->movementDate, $p);
            }
        }

        return $s;
    }

    public function fromSegments(array $segments): object
    {
        $header = [];
        $processNumbers = [];
        $lines = [];
        $line = null;
        $inLineHead = false;    // between a LIN and its first QTY: where PIA and the line's reference belong
        $quantity = null;   // the quantity whose details follow; null after a LIN and after a QTY of an unknown kind
        $order = null;      // the open order whose date may follow
        $party = null;

        foreach ($segments as $segment) {
            if (!in_array($segment->tag, ['CTA', 'COM'], true)) {
                $party = $segment->tag === 'NAD' ? Segments::readParty($segment) : null;
            }
            $qualifier = $segment->get(0);

            switch ($segment->tag) {
                case 'BGM':
                    if (!isset($header['type'])) {
                        $header['type'] = InventoryReportType::tryFrom($qualifier)
                            ?? throw new EdifactException(sprintf("Unknown inventory report type '%s' in BGM", $qualifier));
                        $header['number'] = $segment->get(1);
                    }
                    break;
                case 'DTM':
                    if ($line === null) {
                        if ($qualifier === '137') {
                            $header['date'] ??= Segments::date($segment);
                        }
                    } elseif ($qualifier === '137') {
                        if ($order !== null) {
                            $order->date ??= Segments::date($segment);
                        }
                    } elseif ($quantity !== null) {
                        $field = ['90' => 'periodFrom', '91' => 'periodTo', '50' => 'movementDate'][$qualifier] ?? null;
                        if ($field !== null) {
                            $quantity->$field ??= Segments::date($segment);
                        }
                    }
                    break;
                case 'RFF':
                    $order = null;
                    $number = Text::opt($segment->get(0, 1));
                    if ($number === null) {
                        break;
                    }
                    if ($line === null) {
                        if ($qualifier === 'ACE') {
                            $processNumbers[] = $number;
                        }
                    } elseif ($qualifier === 'ON') {
                        if ($quantity !== null) {
                            $quantity->orders[] = $order = new InventoryOrder($number, Text::opt($segment->get(0, 2)));
                        }
                    } elseif ($inLineHead && $line->referenceNumber === null && ($type = InventoryReferenceType::tryFrom($qualifier)) !== null) {
                        $line->referenceType = $type;
                        $line->referenceNumber = $number;
                        $line->referenceLineNumber = Text::opt($segment->get(0, 2));
                    }
                    break;
                case 'NAD':
                    $field = ['WS' => 'buyer', 'SU' => 'supplier', 'DP' => 'consignee'][$qualifier] ?? null;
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
                    $kind = $segment->get(1);
                    $lines[] = $line = new InventoryLine(
                        number: $qualifier,
                        articleKind: InventoryArticleKind::tryFrom($kind)
                            ?? throw new EdifactException(sprintf("Line %s: unknown article kind '%s' in LIN", $qualifier, $kind)),
                        articleNumber: Text::opt($segment->get(2)),
                        articleNumberType: Segments::readArticleType($segment),
                    );
                    $inLineHead = true;
                    $quantity = null;
                    $order = null;
                    break;
                case 'PIA':
                    if (!$inLineHead) {
                        break;
                    }
                    foreach (array_slice($segment->elements, 1) as $part) {
                        $field = ['BP' => 'buyerArticleNumber', 'XLO' => 'storageLocation', 'XLP' => 'storageBin', 'EN' => 'gtin'][$part[1] ?? ''] ?? null;
                        if ($field !== null) {
                            $line->$field ??= Text::opt($part[0] ?? '');
                        }
                    }
                    break;
                case 'QTY':
                    $inLineHead = false;
                    $quantity = null;
                    $order = null;
                    if ($line !== null && ($kind = InventoryQuantityKind::tryFrom($qualifier)) !== null) {
                        $line->quantities[] = $quantity = new InventoryQuantity($kind, Num::fromEdi($segment->get(0, 1)), $segment->get(0, 2) ?: 'PCE');
                    }
                    break;
                case 'INV':
                    if ($quantity !== null) {
                        $quantity->direction ??= InventoryDirection::tryFrom($qualifier)
                            ?? throw new EdifactException(sprintf("Line %s: unknown direction '%s' in INV", $line->number, $qualifier));
                    }
                    break;
                case 'LOC':
                    $id = Text::opt($segment->get(1));
                    $name = Text::opt($segment->get(1, 3));
                    if ($quantity !== null && $qualifier === '249' && ($id !== null || $name !== null)) {
                        $isGln = in_array($segment->get(1, 2), ['', '14', '9'], true);
                        $quantity->locations[] = new InventoryLocation($id, $name, $isGln ? PartyIdType::Gln : PartyIdType::Bilateral);
                    }
                    break;
            }
        }

        if (!isset($header['type'], $header['date'])) {
            throw new EdifactException('INVRPT needs a BGM and a document date (DTM+137)');
        }

        return new InventoryReport(...$header, buyerProcessNumbers: $processNumbers, lines: $lines);
    }
}

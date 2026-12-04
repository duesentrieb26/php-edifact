<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Profile\Itek42;

use Duesentrieb26\PhpEdifact\Document\ReturnAction;
use Duesentrieb26\PhpEdifact\Document\ReturnActionKind;
use Duesentrieb26\PhpEdifact\Document\ReturnInstruction;
use Duesentrieb26\PhpEdifact\Document\ReturnInstructionLine;
use Duesentrieb26\PhpEdifact\Document\ReturnRejection;
use Duesentrieb26\PhpEdifact\Exception\EdifactException;
use Duesentrieb26\PhpEdifact\MessageTranslator;
use Duesentrieb26\PhpEdifact\Problems;
use Duesentrieb26\PhpEdifact\Profile\Itek\Num;
use Duesentrieb26\PhpEdifact\Profile\Itek\Segments;
use Duesentrieb26\PhpEdifact\Profile\Itek\Text;
use Duesentrieb26\PhpEdifact\Syntax\Segment;

/**
 * RETINS (instruction for returning goods, manufacturer to wholesaler) in ITEK/EDITEC 4.2 (UN/EDIFACT D.07B).
 *
 * Source: docs/specs/itek-4.2/RETINS_4_2_DE.pdf. "No." below is the running segment number in that guide.
 * Segments are written in the order of the guide. There is no ITEK 3.5 counterpart, so reading lives here too.
 * The message has no UNS.
 *
 * Where the guide leaves a choice:
 * - Its table for UNH is empty. The version D.07B is taken from the header line of its pages.
 * - It lists the date of the request (DTM+171) as mandatory and repeatable 9 times. One is written; of
 *   several, the first is read.
 * - Both the rejection and an action start with CDI+3E; the code behind it tells them apart.
 * - The pickup address is an id or a full address, as in RETANN (whose guide says so in a hint); the field
 *   table here asks for the full address in every case.
 * - Reference numbers may have 70 characters in the guide; the lib keeps its 35, as everywhere else.
 */
final class RetinsTranslator implements MessageTranslator
{
    public function messageType(): string
    {
        return 'RETINS';
    }

    public function version(): string
    {
        return 'D:07B:UN';
    }

    public function documentClass(): string
    {
        return ReturnInstruction::class;
    }

    public function toSegments(object $document): array
    {
        \assert($document instanceof ReturnInstruction);
        $instruction = $document;
        $p = new Problems();

        // No. 4 BGM (the number is optional), No. 5 DTM document date
        $s = [Segment::of('BGM', '71E', $p->id('return instruction number', $instruction->number, 35) ?? '', '9')];
        $s[] = Segments::dayDtm('137', 'document date', $instruction->date, $p);
        // No. 6 FTX text, No. 7 FTX legal text
        array_push($s, ...Segments::ftx('ORI', $instruction->text), ...Segments::ftx('OSI', $instruction->legalText));
        // No. 8-16 SG3 NAD with SG5 CTA/COM: manufacturer, wholesaler, pickup address
        array_push(
            $s,
            ...Segments::requiredParty('SU', 'supplier', $instruction->supplier, $p),
            ...Segments::requiredParty('WS', 'buyer', $instruction->buyer, $p),
            ...ReturnSegments::pickupAddress($instruction->pickupAddress, $p),
        );
        // No. 17-20 carrier with SG4 RFF+API right after the NAD
        $carrier = $instruction->carrier === null ? [] : Segments::party('CA', $instruction->carrier, $p, false);
        if ($carrier !== []) {
            array_splice($carrier, 1, 0, Segments::rff('API', 'carrier additional id', $instruction->carrier->additionalId, $p));
        } elseif (Text::isSet($instruction->carrier?->additionalId)) {
            $p->add('the carrier needs an id or a name: its additional id cannot stand alone');
        }
        // No. 21-23 return address: name and full address are mandatory
        $returnAddress = $instruction->returnAddress === null ? [] : Segments::party('ST', $instruction->returnAddress, $p, false);
        if ($returnAddress !== []) {
            Segments::requireParty('return address', $instruction->returnAddress, false, true, $p);
        }
        array_push($s, ...$carrier, ...$returnAddress);
        // No. 24-34 SG11 lines
        if ($instruction->lines === []) {
            $p->add('a return instruction needs at least one line');
        }
        foreach ($instruction->lines as $line) {
            array_push($s, ...self::line($line, $p));
        }

        $p->throwIfAny();

        return $s;
    }

    /** @return list<Segment> */
    private static function line(ReturnInstructionLine $line, Problems $p): array
    {
        $label = sprintf('line %s:', trim($line->number));

        // No. 24 LIN, No. 25 PIA batch and serial numbers, No. 26 IMD specification
        $s = ReturnSegments::lineHead($line, $label, $p);
        // No. 27 QTY quantity to be returned
        if (Text::isSet($line->quantity)) {
            $s[] = Segment::of('QTY', ['61', Num::toEdi("$label quantity", $line->quantity, $p), $p->id("$label unit", $line->unit, 3) ?? 'PCE']);
        } else {
            $p->add("$label quantity is required");
        }
        // No. 28 SG13 RFF+70E the request and its line, No. 29 DTM+171 the request's date; all mandatory
        $s[] = Segment::of('RFF', [
            '70E',
            $p->required("$label return request number", $line->requestNumber, 35),
            $p->required("$label return request line", $line->requestLineNumber, 6),
        ]);
        if (Text::isSet($line->requestLineNumber) && preg_match('/^\d+\z/', trim($line->requestLineNumber)) !== 1) {
            $p->add("$label return request line must be numeric");
        }
        if ($line->requestDate === null) {
            $p->add("$label return request date is required");
        } else {
            $s[] = Segments::dayDtm('171', "$label return request date", $line->requestDate, $p, true);
        }
        // No. 30 SG18 CDI rejection, No. 31 FTX+NAI
        if ($line->rejection !== null) {
            $s[] = Segment::of('CDI', '3E', [$line->rejection->value, '', '', Text::cut($line->rejectionReason, 70)]);
            array_push($s, ...Segments::ftx('NAI', $line->rejectionText));
        } elseif (Text::isSet($line->rejectionReason) || Text::isSet($line->rejectionText)) {
            $p->add("$label a rejection reason or text needs the rejection");
        }
        // No. 32-34 SG18 actions (max 5): CDI, up to 2 DTM, FTX+AAI
        if (count($line->actions) > 5) {
            $p->add("$label ITEK 4.2 allows at most 5 actions");
        }
        foreach ($line->actions as $action) {
            \assert($action instanceof ReturnAction);
            $s[] = Segment::of('CDI', '3E', [$action->kind->value, '', '', Text::cut($action->description, 70)]);
            $dates = array_filter([
                '200' => ['pickup date', $action->pickupDate],
                '64' => ['return from', $action->returnFrom],
                '63' => ['return until', $action->returnUntil],
            ], static fn (array $date): bool => $date[1] !== null);
            if (count($dates) > 2) {
                $p->add("$label an action carries at most 2 of pickup date, return from and return until");
            }
            foreach ($dates as $qualifier => [$name, $date]) {
                $s[] = Segments::dayDtm((string) $qualifier, "$label $name", $date, $p, true);
            }
            array_push($s, ...Segments::ftx('AAI', $action->text));
        }

        return $s;
    }

    public function fromSegments(array $segments): object
    {
        $header = [];
        $hasBgm = false;
        $lines = [];
        $line = null;
        $action = null;     // the action whose DTM and FTX+AAI follow
        $inRequest = false; // right behind RFF+70E, DTMs included: where the date of the request stands
        $party = null;
        $specification = [];
        $closeLine = static function () use (&$line, &$lines, &$specification, &$action): void {
            if ($line !== null) {
                if ($line->quantity === '') {
                    throw new EdifactException(sprintf('Line %s has no quantity (QTY+61)', $line->number));
                }
                $line->specification = $specification === [] ? null : implode(' ', $specification);
                $lines[] = $line;
            }
            $specification = [];
            $action = null;
        };

        foreach ($segments as $segment) {
            if (!in_array($segment->tag, ['CTA', 'COM', 'RFF'], true)) {
                $party = $segment->tag === 'NAD' ? Segments::readParty($segment) : null;
            }
            if ($segment->tag !== 'DTM') {
                $inRequest = false;
            }
            $qualifier = $segment->get(0);

            switch ($segment->tag) {
                case 'BGM':
                    if ($hasBgm) {
                        break;
                    }
                    if ($qualifier !== '71E') {
                        throw new EdifactException(sprintf("Unknown return instruction type '%s' in BGM", $qualifier));
                    }
                    $hasBgm = true;
                    $header['number'] = Text::opt($segment->get(1));
                    break;
                case 'DTM':
                    if ($line === null) {
                        if ($qualifier === '137') {
                            $header['date'] ??= Segments::date($segment);
                        }
                    } elseif ($qualifier === '171') {
                        // belongs to the RFF+70E right before it; the guide allows several, the first one counts
                        if ($inRequest && $line->requestDate === null) {
                            $line->requestDate = Segments::date($segment);
                        }
                    } elseif ($action !== null) {
                        match ($qualifier) {
                            '200' => $action->pickupDate = Segments::date($segment),
                            '64' => $action->returnFrom = Segments::date($segment),
                            '63' => $action->returnUntil = Segments::date($segment),
                            default => null,
                        };
                    }
                    break;
                case 'FTX':
                    if ($line === null) {
                        $field = ['ORI' => 'text', 'OSI' => 'legalText'][$qualifier] ?? null;
                        if ($field !== null) {
                            $header[$field] = Segments::readFtx($segment);
                        }
                    } elseif ($qualifier === 'NAI' && $line->rejection !== null) {
                        $line->rejectionText = Segments::readFtx($segment);
                    } elseif ($qualifier === 'AAI' && $action !== null) {
                        $action->text = Segments::readFtx($segment);
                    }
                    break;
                case 'NAD':
                    $field = ['SU' => 'supplier', 'WS' => 'buyer', 'SF' => 'pickupAddress', 'CA' => 'carrier', 'ST' => 'returnAddress'][$qualifier] ?? null;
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
                    $line = new ReturnInstructionLine(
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
                case 'QTY':
                    if ($line !== null && $qualifier === '61') {
                        $line->quantity = Num::fromEdi($segment->get(0, 1));
                        $line->unit = $segment->get(0, 2) ?: 'PCE';
                    }
                    break;
                case 'RFF':
                    if ($line !== null && $qualifier === '70E') {
                        if ($line->requestNumber === null) {    // the first request with a number counts, with its line and date
                            $line->requestNumber = Text::opt($segment->get(0, 1));
                            $line->requestLineNumber = Text::opt($segment->get(0, 2));
                            $inRequest = $line->requestNumber !== null;
                        }
                    } elseif ($line === null && $qualifier === 'API' && $party !== null) {
                        $party->additionalId = Text::opt($segment->get(0, 1));
                    }
                    break;
                case 'CDI':
                    if ($line === null) {
                        break;
                    }
                    $code = $segment->get(1);
                    $description = Text::opt($segment->get(1, 3));
                    if (($rejection = ReturnRejection::tryFrom($code)) !== null) {
                        $line->rejection = $rejection;
                        $line->rejectionReason = $description;
                        $action = null;
                    } elseif (($kind = ReturnActionKind::tryFrom($code)) !== null) {
                        $line->actions[] = $action = new ReturnAction($kind, $description);
                    } else {
                        throw new EdifactException(sprintf("Line %s: unknown return status '%s' in CDI", $line->number, $code));
                    }
                    break;
            }
        }
        $closeLine();

        if (!$hasBgm || !isset($header['date'])) {
            throw new EdifactException('RETINS needs a BGM and a document date (DTM+137)');
        }

        return new ReturnInstruction(...$header, lines: $lines);
    }
}

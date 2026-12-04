<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Profile\Itek42;

use Duesentrieb26\PhpEdifact\Document\Party;
use Duesentrieb26\PhpEdifact\Document\ReturnInstructionLine;
use Duesentrieb26\PhpEdifact\Document\ReturnRequestLine;
use Duesentrieb26\PhpEdifact\Problems;
use Duesentrieb26\PhpEdifact\Profile\Itek\Segments;
use Duesentrieb26\PhpEdifact\Profile\Itek\Text;
use Duesentrieb26\PhpEdifact\Syntax\Segment;

/** What RETANN and RETINS of ITEK 4.2 write and read in the same way. */
final class ReturnSegments
{
    /**
     * NAD+SF with CTA/COM. A hint in the RETANN guide knows two forms: the id of a warehouse, or the full
     * address of e.g. a building site. The field tables of both guides ask for the address in every case;
     * the hint is followed, for RETINS too.
     *
     * @return list<Segment>
     */
    public static function pickupAddress(?Party $party, Problems $p): array
    {
        if ($party === null) {
            return [];
        }
        $segments = Segments::party('SF', $party, $p, false);
        // without id and name Segments::party() has reported it already: one problem, not two
        if ($segments !== [] && !Text::isSet($party->id) && array_filter($party->names, Text::isSet(...)) !== []) {
            Segments::requireParty('pickup address without an id', $party, false, true, $p);
        }

        return $segments;
    }

    /**
     * LIN, PIA and IMD of a return line.
     *
     * @return list<Segment>
     */
    public static function lineHead(ReturnRequestLine|ReturnInstructionLine $line, string $label, Problems $p): array
    {
        // The line number is numeric and the article number mandatory in both guides.
        $number = $p->required('line number', $line->number, 6);
        if ($number !== '' && preg_match('/^\d{1,6}\z/', $number) !== 1) {
            $p->add("$label the line number must be numeric in ITEK 4.2");
        }
        $article = $p->required("$label article number", $line->articleNumber, 35);
        $s = [Segment::of('LIN', $number, '', [$article, Segments::articleType($label, $line->articleNumberType, $p)])];
        // at most 9 PIA with 5 numbers each
        array_push($s, ...Segments::batchesAndSerials($line->batchNumbers, $line->serialNumbers, $line->serialNumberRanges, $label, '', 45, $p));
        // the specification is one component of 40 characters here, in up to 2 IMD
        foreach (Text::wrap($line->specification ?? '', 40, 2) as $text) {
            $s[] = Segments::imd('SP', [$text], '');
        }

        return $s;
    }
}

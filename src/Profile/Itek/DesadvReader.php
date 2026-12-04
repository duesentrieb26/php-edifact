<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Profile\Itek;

use Duesentrieb26\PhpEdifact\Document\ArticleNumberType;
use Duesentrieb26\PhpEdifact\Document\DeliveryDate;
use Duesentrieb26\PhpEdifact\Document\DeliveryDateKind;
use Duesentrieb26\PhpEdifact\Document\DespatchAdvice;
use Duesentrieb26\PhpEdifact\Document\DespatchAdviceType;
use Duesentrieb26\PhpEdifact\Document\DespatchLine;
use Duesentrieb26\PhpEdifact\Document\Measurement;
use Duesentrieb26\PhpEdifact\Document\Package;
use Duesentrieb26\PhpEdifact\Document\PackageIdType;
use Duesentrieb26\PhpEdifact\Document\QuantityVariance;
use Duesentrieb26\PhpEdifact\Document\VarianceReason;
use Duesentrieb26\PhpEdifact\Exception\EdifactException;
use Duesentrieb26\PhpEdifact\Syntax\Segment;

/**
 * Reads an ITEK DESADV body into a DespatchAdvice.
 *
 * One reader serves ITEK 3.5 and 4.2 and accepts the forms of both (despatch date as DTM+11 or DTM+133,
 * order reference as RFF+VN/RFF+LI or RFF+ON with the line as third component). Segments the guides do
 * not know are skipped.
 */
final class DesadvReader
{
    /** @param list<Segment> $segments the message body without UNH/UNT */
    public static function read(array $segments): DespatchAdvice
    {
        $header = [];
        $top = [];                  // packages without a (known) parent
        $byNumber = [];             // CPS number => Package
        $package = null;            // the level being read; null while in the header
        $line = null;
        $party = null;              // the party the next RFF/CTA/COM belong to
        $referenceDate = null;      // line field a DTM+171 right after an RFF fills
        $specification = [];
        $variance = null;           // [quantity, reason, backorder date] of the line

        $closeLine = static function () use (&$line, &$specification, &$variance): void {
            if ($line !== null) {
                if ($line->quantity === '') {
                    throw new EdifactException(sprintf('Line %s has no quantity (QTY)', $line->number));
                }
                $line->specification = $specification === [] ? null : implode(' ', $specification);
                $line->variance = $variance === null ? null : new QuantityVariance(...$variance);
            }
            $line = null;
            $specification = [];
            $variance = null;
        };

        foreach ($segments as $segment) {
            if (!in_array($segment->tag, ['CTA', 'COM', 'RFF'], true)) {
                $party = $segment->tag === 'NAD' ? Segments::readParty($segment) : null;
            }
            $dateField = $segment->tag === 'DTM' ? $referenceDate : null;
            $referenceDate = null;
            $qualifier = $segment->get(0);

            switch ($segment->tag) {
                case 'BGM':
                    $header['type'] = DespatchAdviceType::tryFrom($qualifier)
                        ?? throw new EdifactException(sprintf("Unknown despatch advice type '%s' in BGM", $qualifier));
                    $header['number'] = $segment->get(1);
                    break;
                case 'DTM':
                    if ($line === null) {
                        $kind = $qualifier === '11' ? DeliveryDateKind::Despatch : DeliveryDateKind::tryFrom($qualifier);
                        if ($qualifier === '137') {
                            $header['date'] = Segments::date($segment);
                        } elseif ($kind !== null && $package === null) {
                            $header['deliveryDates'][] = new DeliveryDate(Segments::date($segment), $kind);
                        }
                    } elseif ($qualifier === '171') {
                        if ($dateField !== null) {
                            $line->{$dateField} = Segments::date($segment);
                        }
                    } elseif ($qualifier === '58E') {
                        if ($variance !== null) {
                            $variance[2] = Segments::date($segment);
                        }
                    } elseif ($qualifier === '2') {
                        $line->deliveryDate = Segments::date($segment);
                    }
                    break;
                case 'NAD':
                    $role = ['SU' => 'supplier', 'WS' => 'buyer', 'ST' => 'shipTo', 'DP' => 'consignee', 'CA' => 'carrier'][$qualifier] ?? null;
                    if ($package === null && $role !== null) {
                        $header[$role] = $party;
                    }
                    break;
                case 'RFF':
                    $value = $segment->get(0, 1);
                    if ($line !== null) {
                        if ($qualifier === 'VN' || $qualifier === 'ON') {
                            $line->orderNumber = $value;
                            $line->orderLineNumber = Text::opt($segment->get(0, 2)) ?? $line->orderLineNumber;
                            $referenceDate = 'orderDate';
                        } elseif ($qualifier === 'LI') {
                            $line->orderLineNumber = $value;
                        } elseif ($qualifier === 'AAJ') {
                            $line->deliveryNoteNumber = $value;
                            $line->deliveryNoteLineNumber = Text::opt($segment->get(0, 2)) ?? $line->deliveryNoteLineNumber;
                            $referenceDate = 'deliveryNoteDate';
                        } elseif ($qualifier === 'FI') {
                            $line->deliveryNoteLineNumber = $value;
                        }
                    } elseif ($party !== null && $qualifier === 'API') {
                        $party->additionalId = $value;
                    } elseif ($party !== null && $party === ($header['supplier'] ?? null) && $qualifier === 'XA') {
                        $header['supplierRegistrationNumber'] = $value;
                    }
                    break;
                case 'CTA':
                case 'COM':
                    if ($party !== null) {
                        Segments::readContact($party, $segment);
                    }
                    break;
                case 'TOD':
                    $header['deliveryTerms'] = Text::opt($segment->get(2));
                    break;
                case 'TDT':
                    $header['shipmentNumber'] = Text::opt($segment->get(1));
                    $header['transportMode'] = Text::opt($segment->get(2));
                    $header['transportMeans'] = Text::opt($segment->get(3));
                    break;
                case 'CPS':
                    $closeLine();
                    $package = new Package();
                    $parent = $byNumber[$segment->get(1)] ?? null;
                    if ($parent !== null) {
                        $parent->packages[] = $package;
                    } else {
                        $top[] = $package;      // no parent given, or one that does not exist: keep it at the top
                    }
                    $byNumber[$qualifier] = $package;
                    break;
                case 'PAC':
                    $closeLine();
                    if ($package !== null && ($package->quantity !== null || $package->type !== null)) {
                        // A second PAC in the same CPS level (pallet, then the cartons on it): a package inside this one.
                        $child = new Package();
                        $package->packages[] = $child;
                        $package = $child;
                    }
                    if ($package !== null) {
                        $package->quantity = $qualifier === '' ? null : $qualifier;
                        $package->type = Text::opt($segment->get(2));
                        $package->returnable = $segment->get(4, 1) === '3';
                    }
                    break;
                case 'MEA':
                    if ($package !== null && $line === null) {
                        $package->measurements[] = new Measurement($segment->get(1), Num::fromEdi($segment->get(2, 1)), $segment->get(2));
                    }
                    break;
                case 'GIN':
                    $idType = PackageIdType::tryFrom($qualifier);
                    if ($package !== null && $line === null && $idType !== null) {
                        $package->identifier = Text::opt($segment->get(1));
                        $package->identifierType = $idType;
                    }
                    break;
                case 'LIN':
                    $closeLine();
                    if ($package === null) {
                        $top[] = $package = new Package();     // lines before any CPS: an implicit level
                    }
                    $typeCode = $segment->get(2, 1);
                    $line = new DespatchLine(
                        number: $qualifier,
                        quantity: '',
                        articleNumber: $segment->get(2) === '' ? null : $segment->get(2),
                        articleNumberType: $typeCode === '' ? ArticleNumberType::Manufacturer : (ArticleNumberType::tryFrom($typeCode)
                            ?? throw new EdifactException(sprintf("Line %s: unknown article number type '%s'", $qualifier, $typeCode))),
                    );
                    $package->lines[] = $line;
                    break;
                case 'PIA':
                    foreach ($line === null ? [] : array_slice($segment->elements, 1) as $number) {
                        match ($number[1] ?? '') {
                            'NB' => $line->batchNumbers[] = $number[0],
                            'SN' => $line->serialNumbers[] = $number[0],
                            default => null,
                        };
                    }
                    break;
                case 'IMD':
                    if ($line !== null && $segment->get(2) === 'ZU') {
                        $line->texts[] = Segments::imdText($segment);
                    } elseif ($line !== null && $segment->get(2) === 'SP') {
                        $specification[] = Segments::imdText($segment);
                    }
                    break;
                case 'QTY':
                    // 12 is the delivered quantity; others (e.g. 21 ordered) are skipped
                    if ($line !== null && $qualifier === '12') {
                        $line->quantity = Num::fromEdi($segment->get(0, 1));
                        $line->unit = $segment->get(0, 2) ?: 'PCE';
                    }
                    break;
                case 'QVR':
                    // A reason the guides do not know is skipped like an unknown segment.
                    if ($line !== null && ($reason = VarianceReason::tryFrom($segment->get(1))) !== null) {
                        $variance = [Num::fromEdi($qualifier), $reason, null];
                    }
                    break;
            }
        }
        $closeLine();

        if (!isset($header['type'], $header['date'])) {
            throw new EdifactException('DESADV needs a BGM and a document date (DTM+137)');
        }

        return new DespatchAdvice(...$header, packages: $top);
    }
}

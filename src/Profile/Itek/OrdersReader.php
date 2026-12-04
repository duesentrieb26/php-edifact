<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Profile\Itek;

use Duesentrieb26\PhpEdifact\Document\ArticleNumberType;
use Duesentrieb26\PhpEdifact\Document\DeliveryDate;
use Duesentrieb26\PhpEdifact\Document\DeliveryDateKind;
use Duesentrieb26\PhpEdifact\Document\DeliveryMode;
use Duesentrieb26\PhpEdifact\Document\Order;
use Duesentrieb26\PhpEdifact\Document\OrderLine;
use Duesentrieb26\PhpEdifact\Document\OrderType;
use Duesentrieb26\PhpEdifact\Document\Price;
use Duesentrieb26\PhpEdifact\Document\PriceType;
use Duesentrieb26\PhpEdifact\Exception\EdifactException;
use Duesentrieb26\PhpEdifact\Syntax\Segment;

/**
 * Reads an ITEK ORDERS body into an Order.
 *
 * One reader serves ITEK 3.5 and 4.2: it accepts the forms of both versions, so a partner that
 * sends 4.2 content under a 3.5 application code (or the reverse) is still understood. Segments
 * the guides do not know are skipped.
 */
final class OrdersReader
{
    /** @param list<Segment> $segments the message body without UNH/UNT */
    public static function read(array $segments): Order
    {
        $header = [];
        $projectName = ['AFO' => '', 'AFP' => ''];
        $lines = [];
        $line = null;           // the line being read; null while in the header
        $party = null;          // the party the next CTA/COM belong to
        $allowance = [];        // an ALC with the PCD/MOA that follow it
        $specification = [];

        $closeAllowance = static function () use (&$allowance, &$line, &$header): void {
            if ($allowance === []) {
                return;
            }
            if ($line === null) {
                $header['allowances'][] = Segments::readAllowance($allowance);
            } else {
                $line->allowances[] = Segments::readAllowance($allowance);
            }
            $allowance = [];
        };
        $closeLine = static function () use (&$line, &$lines, &$specification): void {
            if ($line !== null) {
                if ($line->quantity === '') {
                    throw new EdifactException(sprintf('Line %s has no quantity (QTY)', $line->number));
                }
                $line->specification = $specification === [] ? null : implode(' ', $specification);
                $lines[] = $line;
            }
            $specification = [];
        };

        foreach ($segments as $segment) {
            if ($allowance !== [] && ($segment->tag === 'PCD' || $segment->tag === 'MOA')) {
                $allowance[] = $segment;
                continue;
            }
            $closeAllowance();
            if ($segment->tag === 'UNS') {
                break;          // the summary section carries nothing an order needs
            }
            if ($segment->tag !== 'CTA' && $segment->tag !== 'COM') {
                $party = $segment->tag === 'NAD' ? Segments::readParty($segment) : null;
            }
            $qualifier = $segment->get(0);

            switch ($segment->tag) {
                case 'BGM':
                    $header['type'] = OrderType::tryFrom($qualifier)
                        ?? throw new EdifactException(sprintf("Unknown order type '%s' in BGM", $qualifier));
                    $header['number'] = $segment->get(1);
                    break;
                case 'DTM':
                    $kind = DeliveryDateKind::tryFrom($qualifier);
                    if ($line === null && ($qualifier === '4' || $qualifier === '137')) {
                        $header['date'] = Segments::date($segment);
                    } elseif ($kind !== null && $line === null) {
                        $header['deliveryDates'][] = new DeliveryDate(Segments::date($segment), $kind);
                    } elseif ($kind !== null) {
                        $line->deliveryDates[] = new DeliveryDate(Segments::date($segment), $kind);
                    }
                    break;
                case 'IMD':
                    $code = $segment->get(2);
                    if ($line === null) {
                        $header['deliveryMode'] = DeliveryMode::tryFrom($code);
                    } elseif ($code === 'ZU') {
                        $line->texts[] = Segments::imdText($segment);
                    } elseif ($code === 'SP') {
                        $specification[] = Segments::imdText($segment);
                    } elseif ($code === 'GAT') {
                        $line->generatedText .= $segment->get(2, 3) . $segment->get(2, 4);     // positional by definition
                    } elseif ($code === 'M') {
                        $line->features[$segment->get(2, 3)] = $segment->get(2, 4);
                    }
                    break;
                case 'FTX':
                    if ($line === null && $qualifier === 'ORI') {
                        $header['text'] = Segments::readFtx($segment);
                    } elseif ($line === null && $qualifier === 'DIN') {
                        $header['carrierNote'] = Segments::readFtx($segment);
                    }
                    break;
                case 'RFF':
                    $value = $segment->get(0, 1);
                    if ($line === null) {
                        match ($qualifier) {
                            'ACE' => $header['supplierProcessNumber'] = $value,
                            'AEP' => $header['projectNumber'] = $value,
                            'AFO', 'AFP' => $projectName[$qualifier] = $value,
                            'AAS' => $header['branchNumber'] = $value,
                            'CO' => $header['callOffOrderNumber'] = $value,
                            'ACD' => $header['collectiveOrderNumber'] = $value,
                            'ZZZ' => [$header['alreadyTransmitted'], $header['alreadyTransmittedReference']] = [true, Text::opt($value)],
                            default => null,
                        };
                    } else {
                        match ($qualifier) {
                            'LI' => $line->supplierLineNumber = $value,
                            'CO' => $line->callOffOrderNumber = $value,
                            'AAG' => $line->quoteNumber = $value,
                            'ACE' => [$line->supplierProcessNumber, $line->supplierProcessLine]
                                = [$value, Text::opt($segment->get(0, 2))],
                            default => null,
                        };
                    }
                    break;
                case 'NAD':
                    $role = ['SU' => 'supplier', 'WS' => 'buyer', 'ST' => 'shipTo', 'DP' => 'consignee'][$qualifier] ?? null;
                    if ($line === null && $role !== null) {
                        $header[$role] = $party;
                    }
                    break;
                case 'CTA':
                case 'COM':
                    if ($party !== null) {
                        Segments::readContact($party, $segment);
                    }
                    break;
                case 'CUX':
                    $header['currency'] = Text::opt($segment->get(0, 1));
                    break;
                case 'TDT':
                    $header['transportMode'] = Text::opt($segment->get(2));
                    break;
                case 'TOD':
                    $header['deliveryTerms'] = Text::opt($segment->get(2));
                    break;
                case 'ALC':
                    $allowance = [$segment];
                    break;
                case 'LIN':
                    $closeLine();
                    // No type code: manufacturer's number. An unknown code (e.g. the buyer's own number) is not guessed.
                    $typeCode = $segment->get(2, 1);
                    $line = new OrderLine(
                        number: $qualifier,
                        quantity: '',
                        articleNumber: $segment->get(2) === '' ? null : $segment->get(2),
                        articleNumberType: $typeCode === '' ? ArticleNumberType::Manufacturer : (ArticleNumberType::tryFrom($typeCode)
                            ?? throw new EdifactException(sprintf("Line %s: unknown article number type '%s'", $qualifier, $typeCode))),
                    );
                    break;
                case 'PIA':
                    if ($line !== null) {
                        $parts = array_filter(array_slice($segment->elements, 1), static fn (array $part): bool => ($part[1] ?? '') === 'GA');
                        $line->variantArticleNumber = Text::opt(implode('', array_column($parts, 0))) ?? $line->variantArticleNumber;
                    }
                    break;
                case 'QTY':
                    if ($line !== null) {
                        $line->quantity = Num::fromEdi($segment->get(0, 1));
                        $line->unit = $segment->get(0, 2) ?: 'PCE';
                    }
                    break;
                case 'PRI':
                    // A price with a qualifier the guides do not know is skipped like an unknown segment.
                    if ($line !== null && ($priceType = PriceType::tryFrom($qualifier)) !== null) {
                        $line->price = new Price(
                            amount: Num::fromEdi($segment->get(0, 1)),
                            type: $priceType,
                            basis: $segment->get(0, 4) ?: '1',
                            unit: Text::opt($segment->get(0, 5)),
                        );
                    }
                    break;
            }
        }
        $closeAllowance();
        $closeLine();

        if (!isset($header['type'], $header['date'])) {
            throw new EdifactException('ORDERS needs a BGM and an order date (DTM+4 or DTM+137)');
        }
        if ($projectName['AFO'] . $projectName['AFP'] !== '') {
            // AFO holds characters 1-30, AFP 31-60. A short AFO means the sender split by words instead.
            $glue = $projectName['AFP'] !== '' && mb_strlen($projectName['AFO']) < 30 ? ' ' : '';
            $header['projectName'] = $projectName['AFO'] . $glue . $projectName['AFP'];
        }

        return new Order(...$header, lines: $lines);
    }
}

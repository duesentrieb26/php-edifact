<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Profile\Itek;

use Duesentrieb26\PhpEdifact\Document\ArticleNumberType;
use Duesentrieb26\PhpEdifact\Document\DeliveryDate;
use Duesentrieb26\PhpEdifact\Document\DeliveryDateKind;
use Duesentrieb26\PhpEdifact\Document\DeliveryMode;
use Duesentrieb26\PhpEdifact\Document\LineAction;
use Duesentrieb26\PhpEdifact\Document\OrderResponse;
use Duesentrieb26\PhpEdifact\Document\OrderResponseLine;
use Duesentrieb26\PhpEdifact\Document\OrderResponseType;
use Duesentrieb26\PhpEdifact\Document\Price;
use Duesentrieb26\PhpEdifact\Document\PriceType;
use Duesentrieb26\PhpEdifact\Document\ScheduledDelivery;
use Duesentrieb26\PhpEdifact\Exception\EdifactException;
use Duesentrieb26\PhpEdifact\Syntax\Segment;

/**
 * Reads an ITEK ORDRSP body into an OrderResponse.
 *
 * One reader serves ITEK 3.5 and 4.2 and accepts the forms of both (order number as RFF+VN or RFF+ON,
 * document date as DTM+4 or DTM+137). Segments the guides do not know are skipped.
 */
final class OrdrspReader
{
    /** Header RFF qualifier => [number field, field for a DTM+171 that follows it]. */
    private const HEADER_REFERENCES = [
        'VN' => ['orderNumber', 'orderDate'],
        'ON' => ['orderNumber', 'orderDate'],
        'ACE' => ['supplierProcessNumber', 'supplierProcessDate'],
        'AEP' => ['projectNumber', 'projectDate'],
        'AAS' => ['branchNumber', null],
        'CO' => ['callOffOrderNumber', null],
        'ACD' => ['collectiveOrderNumber', null],
    ];

    /** @param list<Segment> $segments the message body without UNH/UNT */
    public static function read(array $segments): OrderResponse
    {
        $header = [];
        $projectName = ['AFO' => '', 'AFP' => ''];
        $lines = [];
        $line = null;               // the line being read; null while in the header
        $party = null;              // the party the next RFF+XA/CTA/COM belong to
        $referenceDate = null;      // header field a DTM+171 right after an RFF fills
        $allowance = [];            // an ALC with the PCD/MOA that follow it
        $specification = [];
        $inSchedule = false;        // after SCC: QTY/DTM pairs are partial deliveries
        $scheduled = null;          // [quantity, unit] waiting for its DTM

        $closeAllowance = static function () use (&$allowance, &$line, &$header): void {
            if ($allowance === []) {
                return;
            }
            $multiplier = Segments::readMultiplier($allowance);
            if ($line === null) {
                $header['allowances'][] = Segments::readAllowance($allowance);
            } elseif ($multiplier !== null) {
                $line->netMultiplier = $multiplier[0];      // the multiplier is a line value, not an allowance
            } else {
                $line->allowances[] = Segments::readAllowance($allowance);
            }
            $allowance = [];
        };
        $closeLine = static function () use (&$line, &$lines, &$specification): void {
            if ($line !== null) {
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
                break;
            }
            if (!in_array($segment->tag, ['CTA', 'COM', 'RFF'], true)) {
                $party = $segment->tag === 'NAD' ? Segments::readParty($segment) : null;
            }
            $dateField = $segment->tag === 'DTM' ? $referenceDate : null;
            $referenceDate = null;
            $qualifier = $segment->get(0);

            switch ($segment->tag) {
                case 'BGM':
                    $header['type'] = OrderResponseType::tryFrom($qualifier)
                        ?? throw new EdifactException(sprintf("Unknown order response type '%s' in BGM", $qualifier));
                    $header['number'] = $segment->get(1);
                    $header['isChange'] = $segment->get(2) === '4';
                    break;
                case 'DTM':
                    $kind = DeliveryDateKind::tryFrom($qualifier);
                    if ($qualifier === '171') {
                        if ($dateField !== null) {
                            $header[$dateField] = Segments::date($segment);
                        }
                    } elseif ($qualifier === '999') {
                        if ($line !== null) {
                            $line->deliveryDateUnknown = true;      // carries no date
                        } else {
                            $header['deliveryDateUnknown'] = true;
                        }
                    } elseif ($line === null && ($qualifier === '4' || $qualifier === '137')) {
                        $header['date'] = Segments::date($segment);
                    } elseif ($line === null && $kind !== null) {
                        $header['deliveryDates'][] = new DeliveryDate(Segments::date($segment), $kind);
                    } elseif ($line !== null && ($inSchedule || $scheduled !== null)) {
                        // Dates after SCC belong to the schedule, never to the line. Only delivery and despatch
                        // dates are known there; another qualifier is skipped, not guessed.
                        if ($scheduled !== null && ($kind === DeliveryDateKind::Requested || $kind === DeliveryDateKind::Despatch)) {
                            $line->schedule[] = new ScheduledDelivery($scheduled[0], $scheduled[1], new DeliveryDate(Segments::date($segment), $kind));
                            $scheduled = null;
                        }
                    } elseif ($line !== null && $qualifier === '4') {
                        $line->orderDate = Segments::date($segment);
                    } elseif ($line !== null && $kind !== null) {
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
                    }
                    break;
                case 'FTX':
                    $field = ['ORI' => 'text', 'DIN' => 'carrierNote', 'OSI' => 'legalText'][$qualifier] ?? null;
                    if ($line === null && $field !== null) {
                        $header[$field] = Segments::readFtx($segment);
                    }
                    break;
                case 'RFF':
                    $value = $segment->get(0, 1);
                    if ($line !== null) {
                        if ($qualifier === 'VN' || $qualifier === 'ON') {
                            $line->orderNumber = $value;
                            $line->orderLineNumber = Text::opt($segment->get(0, 2)) ?? $line->orderLineNumber;
                        } elseif ($qualifier === 'LI') {
                            $line->orderLineNumber = $value;
                        }
                    } elseif ($qualifier === 'XA') {
                        if ($party !== null && $party === ($header['supplier'] ?? null)) {     // another party's is not the supplier's
                            $header['supplierRegistrationNumber'] = $value;
                        }
                    } elseif ($qualifier === 'AFO' || $qualifier === 'AFP') {
                        $projectName[$qualifier] = $value;
                    } elseif (isset(self::HEADER_REFERENCES[$qualifier])) {
                        [$field, $referenceDate] = self::HEADER_REFERENCES[$qualifier];
                        $header[$field] = $value;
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
                    $inSchedule = false;
                    $scheduled = null;
                    $action = $segment->get(1);
                    $typeCode = $segment->get(2, 1);
                    $line = new OrderResponseLine(
                        number: $qualifier,
                        articleNumber: $segment->get(2) === '' ? null : $segment->get(2),
                        articleNumberType: $typeCode === '' ? ArticleNumberType::Manufacturer : (ArticleNumberType::tryFrom($typeCode)
                            ?? throw new EdifactException(sprintf("Line %s: unknown article number type '%s'", $qualifier, $typeCode))),
                        action: $action === '' ? null : (LineAction::tryFrom($action)
                            ?? throw new EdifactException(sprintf("Line %s: unknown action code '%s' in LIN", $qualifier, $action))),
                    );
                    break;
                case 'SCC':
                    $inSchedule = $line !== null;
                    break;
                case 'QTY':
                    // 12 is the confirmed quantity, 11 a partial quantity of the schedule; others (e.g. 21 ordered) are skipped
                    if ($line !== null && $qualifier === '11') {
                        $scheduled = [Num::fromEdi($segment->get(0, 1)), $segment->get(0, 2) ?: 'PCE'];
                    } elseif ($line !== null && $qualifier === '12' && !$inSchedule) {
                        $line->quantity = Num::fromEdi($segment->get(0, 1));
                        $line->unit = $segment->get(0, 2) ?: 'PCE';
                    }
                    break;
                case 'PRI':
                    if ($line !== null && ($priceType = PriceType::tryFrom($qualifier)) !== null) {
                        $line->prices[] = new Price(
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
            throw new EdifactException('ORDRSP needs a BGM and a document date (DTM+4 or DTM+137)');
        }
        if ($projectName['AFO'] . $projectName['AFP'] !== '') {
            // AFO holds characters 1-30, AFP 31-60. A short AFO means the sender split by words instead.
            $glue = $projectName['AFP'] !== '' && mb_strlen($projectName['AFO']) < 30 ? ' ' : '';
            $header['projectName'] = $projectName['AFO'] . $glue . $projectName['AFP'];
        }

        return new OrderResponse(...$header, lines: $lines);
    }
}

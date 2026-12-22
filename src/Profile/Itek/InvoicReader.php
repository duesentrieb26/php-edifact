<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Profile\Itek;

use Duesentrieb26\PhpEdifact\Document\ArticleNumberType;
use Duesentrieb26\PhpEdifact\Document\CashDiscount;
use Duesentrieb26\PhpEdifact\Document\Invoice;
use Duesentrieb26\PhpEdifact\Document\InvoiceFunction;
use Duesentrieb26\PhpEdifact\Document\InvoiceLine;
use Duesentrieb26\PhpEdifact\Document\InvoiceType;
use Duesentrieb26\PhpEdifact\Document\Price;
use Duesentrieb26\PhpEdifact\Document\PriceType;
use Duesentrieb26\PhpEdifact\Document\TaxLine;
use Duesentrieb26\PhpEdifact\Exception\EdifactException;
use Duesentrieb26\PhpEdifact\Syntax\Segment;

/**
 * Reads an ITEK INVOIC body into an Invoice.
 *
 * One reader serves ITEK 3.5 and 4.2 and accepts the forms of both. The message has three parts:
 * header, lines (from the first LIN) and summary (after UNS). Segments the guides do not know are skipped.
 */
final class InvoicReader
{
    /** @param list<Segment> $segments the message body without UNH/UNT */
    public static function read(array $segments): Invoice
    {
        $header = [];
        $lines = [];
        $line = null;               // the line being read
        $summary = false;           // true after UNS
        $party = null;              // the party the next RFF/CTA/COM belong to
        $referenceDate = null;      // field a date right after an RFF fills
        $allowance = [];            // an ALC with the PCD/MOA that follow it
        $specification = [];
        $discounts = [];            // cash discounts: [until, percent, days]
        $taxes = [];                // summary taxes: [rate, amount, taxable amount, category]
        $lineTax = false;           // a TAX was read in the current line
        $contactSeen = false;       // the current party's CTA/COM were read: later RFFs are not the party's
        $netTermSeen = false;

        $closeAllowance = static function () use (&$allowance, &$line, &$header): void {
            if ($allowance === []) {
                return;
            }
            $multiplier = Segments::readMultiplier($allowance);
            if ($line === null) {
                $header['charges'][] = Segments::readAllowance($allowance);
            } elseif ($multiplier !== null) {
                [$line->netMultiplier, $line->discountAmount] = $multiplier;    // line values, not an allowance
            } else {
                $line->allowances[] = Segments::readAllowance($allowance);
            }
            $allowance = [];
        };
        $closeLine = static function () use (&$line, &$lines, &$specification, &$lineTax): void {
            if ($line !== null) {
                if ($line->quantity === '') {
                    throw new EdifactException(sprintf('Line %s has no quantity (QTY)', $line->number));
                }
                $line->specification = $specification === [] ? null : implode(' ', $specification);
                $lines[] = $line;
            }
            $line = null;
            $specification = [];
            $lineTax = false;
        };

        foreach ($segments as $segment) {
            $qualifier = $segment->get(0);
            if ($allowance !== [] && ($segment->tag === 'PCD' || ($segment->tag === 'MOA' && in_array($qualifier, ['8', '25'], true)))) {
                $allowance[] = $segment;
                continue;
            }
            $closeAllowance();
            if (!in_array($segment->tag, ['CTA', 'COM', 'RFF'], true)) {
                $party = $segment->tag === 'NAD' ? Segments::readParty($segment) : null;
                $contactSeen = false;
            }
            $dateField = $segment->tag === 'DTM' ? $referenceDate : null;
            $referenceDate = null;

            switch ($segment->tag) {
                case 'BGM':
                    $header['type'] = InvoiceType::tryFrom($qualifier)
                        ?? throw new EdifactException(sprintf("Unknown invoice type '%s' in BGM", $qualifier));
                    $header['number'] = $segment->get(1);
                    $function = $segment->get(2);
                    $header['function'] = $function === '' ? InvoiceFunction::Original : (InvoiceFunction::tryFrom($function)
                        ?? throw new EdifactException(sprintf("Unknown message function '%s' in BGM", $function)));
                    break;
                case 'DTM':
                    if ($dateField === 'referencedInvoiceDate' && $qualifier === '3') {
                        $header[$dateField] = Segments::date($segment);
                    } elseif ($line !== null) {
                        $field = ['35' => 'deliveryDate', '4' => 'orderDate', '2' => 'deliveryNoteDate', '171' => $dateField][$qualifier] ?? null;
                        if ($field !== null) {
                            $line->{$field} = Segments::date($segment);
                        }
                    } elseif ($qualifier === '343') {
                        if ($discounts !== []) {
                            $discounts[array_key_last($discounts)][0] = Segments::date($segment);
                        }
                    } elseif (!$summary) {
                        $field = ['3' => 'date', '35' => 'deliveryDate', '137' => 'messageDate', '12' => 'valueDate', '13' => 'netDueDate'][$qualifier] ?? null;
                        if ($field !== null) {
                            $header[$field] = Segments::date($segment);
                        }
                    }
                    break;
                case 'FTX':
                    if ($line !== null) {
                        if ($qualifier === 'INV') {
                            $line->note = Segments::readFtx($segment);
                        }
                    } elseif (!$summary) {
                        $field = $qualifier === 'INV' ? 'text' : ($qualifier !== 'OSI' ? null
                            : (['HAE' => 'feeReductionNote', 'ROU' => 'taxExemptionNote', '' => 'legalText'][$segment->get(2)] ?? null));
                        if ($field !== null) {
                            $header[$field] = Segments::readFtx($segment);
                        }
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
                    } elseif ($party !== null && !$contactSeen) {
                        // After the contact an RFF no longer belongs to the party (the fork writes document-level
                        // references there); whose it is cannot be told, so it is skipped rather than guessed.
                        match ($qualifier) {
                            'VA' => $party->vatId = $value,
                            'FC' => $party->taxNumber = $value,
                            'XA' => $party === ($header['supplier'] ?? null) ? $header['supplierRegistrationNumber'] = $value : null,
                            default => null,
                        };
                    } elseif ($qualifier === 'AFL' && !$summary) {
                        $header['referencedInvoiceNumber'] = $value;
                        $referenceDate = 'referencedInvoiceDate';
                    }
                    break;
                case 'NAD':
                    $role = ['SU' => 'supplier', 'WS' => 'buyer', 'AB' => 'centralPayer', 'ST' => 'shipTo', 'IV' => 'invoicee', 'PW' => 'despatchFrom'][$qualifier] ?? null;
                    if ($line === null && !$summary && $role !== null) {
                        $header[$role] = $party;
                    }
                    break;
                case 'CTA':
                case 'COM':
                    if ($party !== null) {
                        Segments::readContact($party, $segment);
                        $contactSeen = true;
                    }
                    break;
                case 'CUX':
                    $header['currency'] = Text::opt($segment->get(0, 1));
                    break;
                case 'PAT':
                    if ($line !== null) {
                        $line->noCashDiscount = $line->noCashDiscount || $qualifier === 'NSF';
                    } elseif ($qualifier === '22') {
                        $discounts[] = [null, null, Text::opt($segment->get(2, 3))];
                    } elseif ($qualifier === 'ZZZ') {
                        if ($netTermSeen) {
                            throw new EdifactException('Several net payment terms (PAT+ZZZ) in one invoice are not supported');
                        }
                        $netTermSeen = true;
                        $header['netDays'] = Text::opt($segment->get(2, 3));
                    }
                    break;
                case 'PCD':
                    // the 4.2 guide names the qualifier 22 in its text and 12 in its examples
                    if ($line === null && in_array($qualifier, ['12', '22'], true) && $discounts !== []) {
                        $discounts[array_key_last($discounts)][1] = Num::fromEdi($segment->get(0, 1));
                    }
                    break;
                case 'LIN':
                    $closeLine();
                    $typeCode = $segment->get(2, 1);
                    $line = new InvoiceLine(
                        number: $qualifier,
                        quantity: '',
                        articleNumber: $segment->get(2) === '' ? null : $segment->get(2),
                        articleNumberType: $typeCode === '' ? ArticleNumberType::Manufacturer : (ArticleNumberType::tryFrom($typeCode)
                            ?? throw new EdifactException(sprintf("Line %s: unknown article number type '%s'", $qualifier, $typeCode))),
                        notBonusEligible: $segment->get(1) === '5',
                    );
                    break;
                case 'PIA':
                    foreach ($line === null ? [] : array_slice($segment->elements, 1) as $number) {
                        if (($number[1] ?? '') === 'EN') {
                            $line->gtin = $number[0];
                        }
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
                    if ($line !== null && ($qualifier === '12' || $qualifier === '47')) {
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
                case 'TAX':
                    $rate = Num::fromEdi($segment->get(4, 3));
                    if ($summary) {
                        $taxes[] = [$rate, null, null, $segment->get(5) ?: 'S'];
                    } elseif ($line !== null) {
                        $line->taxRate = $rate;
                        $line->taxCategory = $segment->get(5) ?: 'S';
                        $lineTax = true;
                    }
                    break;
                case 'MOA':
                    $amount = Num::fromEdi($segment->get(0, 1));
                    if ($line !== null) {
                        if ($qualifier === '203') {
                            $line->lineAmount = $amount;
                        } elseif ($qualifier === '124' && $lineTax) {
                            $line->taxAmount = $amount;
                        }
                    } elseif ($summary && $taxes !== [] && in_array($qualifier, ['150', '124', '125'], true)) {
                        // after a TAX in the summary these amounts belong to that tax rate
                        $taxes[array_key_last($taxes)][$qualifier === '125' ? 2 : 1] = $amount;
                    } elseif ($summary) {
                        $field = ['79' => 'lineTotal', '56' => 'goodsValue', '125' => 'taxableAmount', '124' => 'taxAmount', '9' => 'payableAmount', '109' => 'cashDiscountableAmount'][$qualifier] ?? null;
                        if ($field !== null) {
                            $header[$field] = $amount;
                        }
                    }
                    break;
                case 'ALC':
                    $allowance = [$segment];
                    break;
                case 'UNS':
                    $closeLine();
                    $summary = true;
                    break;
            }
        }
        $closeAllowance();
        $closeLine();

        if (!isset($header['type'], $header['date'])) {
            throw new EdifactException('INVOIC needs a BGM and an invoice date (DTM+3)');
        }

        return new Invoice(
            ...$header,
            cashDiscounts: array_map(
                static fn (array $d): CashDiscount => new CashDiscount($d[0], $d[1], $d[2]),
                array_values(array_filter($discounts, static fn (array $d): bool => $d[1] !== null)),
            ),
            lines: $lines,
            taxes: array_map(static fn (array $t): TaxLine => new TaxLine(...$t), $taxes),
        );
    }
}

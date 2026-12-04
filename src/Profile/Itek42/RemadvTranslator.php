<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Profile\Itek42;

use Duesentrieb26\PhpEdifact\Document\AdjustmentReferenceType;
use Duesentrieb26\PhpEdifact\Document\BankAccount;
use Duesentrieb26\PhpEdifact\Document\Date;
use Duesentrieb26\PhpEdifact\Document\DatePrecision;
use Duesentrieb26\PhpEdifact\Document\InvoiceFunction;
use Duesentrieb26\PhpEdifact\Document\Party;
use Duesentrieb26\PhpEdifact\Document\PaymentMeans;
use Duesentrieb26\PhpEdifact\Document\RemittanceAdvice;
use Duesentrieb26\PhpEdifact\Document\RemittanceDocumentType;
use Duesentrieb26\PhpEdifact\Document\RemittanceLine;
use Duesentrieb26\PhpEdifact\Exception\EdifactException;
use Duesentrieb26\PhpEdifact\MessageTranslator;
use Duesentrieb26\PhpEdifact\Problems;
use Duesentrieb26\PhpEdifact\Profile\Itek\Num;
use Duesentrieb26\PhpEdifact\Profile\Itek\Segments;
use Duesentrieb26\PhpEdifact\Profile\Itek\Text;
use Duesentrieb26\PhpEdifact\Syntax\Segment;

/**
 * REMADV (remittance advice, wholesaler or central payer to supplier) in ITEK/EDITEC 4.2 (UN/EDIFACT D.96B).
 *
 * Source: docs/specs/itek-4.2/REMADV_4_2_DE.pdf. "No." below is the running segment number in that guide.
 * Segments are written in the order of the guide. There is no ITEK 3.5 counterpart, so reading lives here too.
 *
 * Where the guide leaves a choice:
 * - Billing period (DTM+263): a hint asks for format 711, the example shows 102. Written is 711; read are
 *   both, a single day being a period of one day.
 * - The guide names format 711 "JJJJMMTT-JJJJMMTT" and shows no example. UN/EDIFACT defines the code as given
 *   "without hyphen", so none is written. Read are both forms, also under 718, which has the same layout.
 * - Its NAD carries nothing but the id of a party: name and address are not transmitted, and a party
 *   without an id is a problem.
 * - Writing needs date, period, currency and total, and per paid document its type, its number and one
 *   amount. Reading accepts a message without period, currency or total.
 * - The amounts of a document are written as 77, 52, 265, 143; the guide sets no order.
 * - RFF in SG6 lists ON twice (the buyer's and the supplier's order number): it is one code.
 * - The adjustment reason (AJT) is a string, because the list contains ZZZ (agreed bilaterally).
 * - The example shows a bare UNS; UNS+S is written, as everywhere else.
 * - Reading assigns by tag, qualifier and section: the header ends at the first DOC, a document at the next
 *   DOC or at UNS, and adjusted amount, reference and texts belong to the AJT before them. Where a segment
 *   comes more often than the guide allows, the first one counts; a further AJT of a document is skipped
 *   together with what follows it. Lists (RFF+API, FTX+AAI) keep every entry.
 */
final class RemadvTranslator implements MessageTranslator
{
    public function messageType(): string
    {
        return 'REMADV';
    }

    public function version(): string
    {
        return 'D:96B:UN';
    }

    public function documentClass(): string
    {
        return RemittanceAdvice::class;
    }

    public function toSegments(object $document): array
    {
        \assert($document instanceof RemittanceAdvice);
        $advice = $document;
        $p = new Problems();

        // No. 4 BGM (the number is optional), No. 5 DTM document date
        $s = [Segment::of('BGM', '481', $p->id('remittance advice number', $advice->number, 35) ?? '', $advice->function->value)];
        $s[] = Segments::dayDtm('137', 'document date', $advice->date, $p);
        array_push(
            $s,
            // No. 6 DTM billing period
            ...self::period($advice->periodFrom, $advice->periodTo, $p),
            // No. 7 FII paying and receiving bank
            ...self::bank('PB', 'payer bank', $advice->payerBank, $p),
            ...self::bank('RB', 'payee bank', $advice->payeeBank, $p),
        );
        // No. 8 PAI
        if ($advice->paymentMeans !== null) {
            $s[] = Segment::of('PAI', ['', '', $advice->paymentMeans->value]);
        }
        // No. 9-20 SG1 NAD with SG2 CTA/COM
        array_push(
            $s,
            ...self::party('PE', 'payee', $advice->payee, $p),
            ...self::party('PR', 'payer', $advice->payer, $p),
            ...self::party('BY', 'buyer', $advice->buyer, $p),
            ...self::party('SU', 'supplier', $advice->supplier, $p),
        );
        // No. 21 SG3 CUX
        $s[] = Segment::of('CUX', ['2', $p->required('currency', $advice->currency, 3)]);
        // No. 22-29 SG4 paid documents (max 9999)
        if (count($advice->lines) > 9999) {
            $p->add('ITEK 4.2 allows at most 9999 documents in a remittance advice');
        }
        foreach (array_values($advice->lines) as $i => $line) {
            array_push($s, ...self::line($line, sprintf('document %d:', $i + 1), $p));
        }
        // No. 30 UNS, No. 31 MOA total
        $s[] = Segment::of('UNS', 'S');
        if (Text::isSet($advice->totalAmount)) {
            $s[] = Segment::of('MOA', ['128', Num::toEdi('total amount', $advice->totalAmount, $p)]);
        } else {
            $p->add('total amount is required');
        }

        $p->throwIfAny();

        return $s;
    }

    /** @return list<Segment> */
    private static function period(?Date $from, ?Date $to, Problems $p): array
    {
        if ($from === null || $to === null) {
            $p->add('the billing period (periodFrom and periodTo) is required');

            return [];
        }
        if ($from->precision !== DatePrecision::Day || $to->precision !== DatePrecision::Day) {
            $p->add('the billing period needs two days (Date::day)');

            return [];
        }
        // by calendar day: two days built in different time zones are not compared as instants
        if ($from->value->format('Ymd') > $to->value->format('Ymd')) {
            $p->add('the billing period ends before it starts');
        }

        return [Segment::of('DTM', ['263', $from->value->format('Ymd') . $to->value->format('Ymd'), '711'])];
    }

    /**
     * FII with account and holder, the bank's id, or both; nothing for a bank without any of them.
     *
     * @return list<Segment>
     */
    private static function bank(string $role, string $label, ?BankAccount $bank, Problems $p): array
    {
        if ($bank === null) {
            return [];
        }
        $account = $p->id("$label account number", $bank->accountNumber, 35);
        $holder = Text::wrap($bank->holder ?? '', 35, 2);
        $bankId = $p->id("$label id", $bank->bankId, 11);
        if (($account === null) !== ($holder === [])) {
            $p->add("the $label needs account number and holder together");
        }
        if ($account === null && $holder === [] && $bankId === null) {
            return [];
        }

        return [Segment::of('FII', $role, $account === null ? [] : [$account, ...$holder], $bankId === null ? [] : [$bankId, '25', '5'])];
    }

    /**
     * NAD with the id only, followed by CTA/COM.
     *
     * @return list<Segment>
     */
    private static function party(string $role, string $label, ?Party $party, Problems $p): array
    {
        // the throwaway Problems only serves to learn whether the party is set at all
        if ($party === null || Segments::party($role, $party, new Problems(), false) === []) {
            return [];
        }
        if (!Text::isSet($party->id)) {
            $p->add("the $label needs an id: a remittance advice carries no name or address");

            return [];
        }

        return Segments::party($role, new Party($party->id, $party->idType, contact: $party->contact), $p, false);
    }

    /** @return list<Segment> */
    private static function line(RemittanceLine $line, string $label, Problems $p): array
    {
        // No. 22 DOC; the number is the supplier's and goes out unchanged
        $s = [Segment::of('DOC', $line->type->value, $p->required("$label document number", $line->number, 35))];
        // No. 23 MOA, at least one
        $amounts = [
            '77' => ['invoice amount', $line->invoiceAmount],
            '52' => ['cash discount', $line->cashDiscount],
            '265' => ['commission', $line->commission],
            '143' => ['remitted amount', $line->remittedAmount],
        ];
        foreach ($amounts as $qualifier => [$name, $amount]) {
            if (Text::isSet($amount)) {
                $s[] = Segment::of('MOA', [(string) $qualifier, Num::toEdi("$label $name", $amount, $p)]);
            }
        }
        if (count($s) === 1) {
            $p->add("$label at least one amount is required");
        }
        // No. 24 DTM document date
        if ($line->date !== null) {
            $s[] = Segments::dayDtm('137', "$label date", $line->date, $p);
        }
        // No. 25 RFF+API (max 5)
        $buyerIds = array_filter($line->buyerIds, Text::isSet(...));
        if (count($buyerIds) > 5) {
            $p->add("$label ITEK 4.2 allows at most 5 buyer ids");
        }
        foreach ($buyerIds as $id) {
            array_push($s, ...Segments::rff('API', "$label buyer id", $id, $p));
        }
        // No. 26 SG6 AJT; without a reason there is no adjustment
        $texts = array_values(array_filter($line->adjustmentTexts, Text::isSet(...)));
        $reason = $p->id("$label adjustment reason", $line->adjustmentReason, 3);
        if ($reason === null) {
            if (Text::isSet($line->adjustedAmount) || Text::isSet($line->adjustmentReferenceNumber) || $texts !== []) {
                $p->add("$label an adjusted amount, reference or text needs the adjustment reason");
            }

            return $s;
        }
        $s[] = Segment::of('AJT', $reason);
        // No. 27 MOA adjusted amount
        if (Text::isSet($line->adjustedAmount)) {
            $s[] = Segment::of('MOA', ['5', Num::toEdi("$label adjusted amount", $line->adjustedAmount, $p)]);
        }
        // No. 28 RFF
        array_push($s, ...Segments::rff($line->adjustmentReferenceType->value, "$label adjustment reference", $line->adjustmentReferenceNumber, $p));
        // No. 29 FTX (max 10)
        if (count($texts) > 10) {
            $p->add("$label ITEK 4.2 allows at most 10 adjustment texts");
        }
        foreach ($texts as $text) {
            array_push($s, ...Segments::ftx('AAI', $text));
        }

        return $s;
    }

    public function fromSegments(array $segments): object
    {
        $header = [];
        $hasBgm = false;
        $lines = [];
        $line = null;
        $inAdjustment = null;   // null: the document has no AJT yet; true: in its first one; false: in a further one
        $party = null;

        foreach ($segments as $segment) {
            if (!in_array($segment->tag, ['CTA', 'COM'], true)) {
                $party = $segment->tag === 'NAD' ? Segments::readParty($segment) : null;
            }
            $qualifier = $segment->get(0);

            switch ($segment->tag) {
                case 'BGM':
                    if ($hasBgm) {
                        break;
                    }
                    if ($qualifier !== '481') {
                        throw new EdifactException(sprintf("Unknown remittance advice type '%s' in BGM", $qualifier));
                    }
                    $hasBgm = true;
                    $header['number'] = Text::opt($segment->get(1));
                    $function = $segment->get(2);
                    $header['function'] = $function === '' ? InvoiceFunction::Original : (InvoiceFunction::tryFrom($function)
                        ?? throw new EdifactException(sprintf("Unknown function '%s' in BGM", $function)));
                    break;
                case 'DTM':
                    if ($qualifier === '137' && $line !== null) {
                        $line->date ??= Segments::date($segment);
                    } elseif ($lines !== []) {
                        break;      // after the UNS, or a period inside a document
                    } elseif ($qualifier === '137') {
                        $header['date'] ??= Segments::date($segment);
                    } elseif ($qualifier === '263' && !isset($header['periodFrom'])) {
                        [$header['periodFrom'], $header['periodTo']] = self::readPeriod($segment);
                    }
                    break;
                case 'FII':
                    $field = ['PB' => 'payerBank', 'RB' => 'payeeBank'][$qualifier] ?? null;
                    $bank = new BankAccount(
                        Text::opt($segment->get(1)),
                        Text::opt(implode(' ', array_filter([$segment->get(1, 1), $segment->get(1, 2)], Text::isSet(...)))),
                        Text::opt($segment->get(2)),
                    );
                    // an empty FII is no bank and does not stand in the way of a filled one
                    if ($lines === [] && $field !== null && $bank != new BankAccount()) {
                        $header[$field] ??= $bank;
                    }
                    break;
                case 'PAI':
                    if ($lines === []) {
                        $header['paymentMeans'] ??= PaymentMeans::tryFrom($segment->get(0, 2))
                            ?? throw new EdifactException(sprintf("Unknown payment means '%s' in PAI", $segment->get(0, 2)));
                    }
                    break;
                case 'NAD':
                    $field = ['PE' => 'payee', 'PR' => 'payer', 'BY' => 'buyer', 'SU' => 'supplier'][$qualifier] ?? null;
                    if ($lines === [] && $field !== null && Segments::noParty($header[$field] ?? null)) {
                        $header[$field] = $party;
                    }
                    break;
                case 'CTA':
                case 'COM':
                    if ($party !== null) {
                        Segments::readContact($party, $segment);
                    }
                    break;
                case 'CUX':
                    // 2 is the reference currency, the only one of the guide; without a qualifier it can be no other
                    if ($lines === [] && in_array($qualifier, ['2', ''], true)) {
                        $header['currency'] ??= Text::opt($segment->get(0, 1));
                    }
                    break;
                case 'DOC':
                    $number = trim($segment->get(1));
                    if ($number === '') {
                        throw new EdifactException('A paid document (DOC) has no number');
                    }
                    $lines[] = $line = new RemittanceLine(
                        RemittanceDocumentType::tryFrom($qualifier)
                            ?? throw new EdifactException(sprintf("Document %s: unknown document type '%s' in DOC", $number, $qualifier)),
                        $number,
                    );
                    $inAdjustment = null;
                    break;
                case 'UNS':
                    if ($qualifier !== 'D') {       // UNS+D would separate header and documents
                        $line = null;
                    }
                    break;
                case 'MOA':
                    if ($qualifier === '128') {
                        $header['totalAmount'] ??= Num::fromEdi($segment->get(0, 1));
                        break;
                    }
                    $field = ['77' => 'invoiceAmount', '52' => 'cashDiscount', '265' => 'commission', '143' => 'remittedAmount', '5' => 'adjustedAmount'][$qualifier] ?? null;
                    if ($line !== null && $field !== null && ($qualifier !== '5' || $inAdjustment === true)) {
                        $line->$field ??= Num::fromEdi($segment->get(0, 1));
                    }
                    break;
                case 'RFF':
                    $number = Text::opt($segment->get(0, 1));
                    if ($line === null || $number === null) {
                        break;
                    }
                    if ($qualifier === 'API') {
                        $line->buyerIds[] = $number;
                    } elseif ($inAdjustment === true && $line->adjustmentReferenceNumber === null && ($type = AdjustmentReferenceType::tryFrom($qualifier)) !== null) {
                        $line->adjustmentReferenceType = $type;
                        $line->adjustmentReferenceNumber = $number;
                    }
                    break;
                case 'AJT':
                    if ($line !== null) {
                        $inAdjustment = $inAdjustment === null;
                        if ($inAdjustment) {
                            $line->adjustmentReason = Text::opt(trim($qualifier));
                        }
                    }
                    break;
                case 'FTX':
                    if ($line !== null && $inAdjustment === true && $qualifier === 'AAI' && ($text = Segments::readFtx($segment)) !== '') {
                        $line->adjustmentTexts[] = $text;
                    }
                    break;
            }
        }

        if (!$hasBgm || !isset($header['date'])) {
            throw new EdifactException('REMADV needs a BGM and a document date (DTM+137)');
        }

        return new RemittanceAdvice(...$header, lines: $lines);
    }

    /**
     * @return array{0: Date, 1: Date} first and last day
     *
     * @throws EdifactException when the value is no period
     */
    private static function readPeriod(Segment $dtm): array
    {
        $value = $dtm->get(0, 1);
        $format = $dtm->get(0, 2);
        if ($format === '102') {
            $day = Segments::date($dtm);

            return [$day, $day];
        }
        if (in_array($format, ['711', '718'], true) && preg_match('/^(\d{8})-?(\d{8})\z/', $value, $m) === 1) {
            return [Segments::date(Segment::of('DTM', ['263', $m[1], '102'])), Segments::date(Segment::of('DTM', ['263', $m[2], '102']))];
        }

        throw new EdifactException(sprintf('DTM+263 "%s" in format "%s" is not a valid period', $value, $format));
    }
}

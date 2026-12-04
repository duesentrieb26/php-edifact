<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Profile\Itek;

use Duesentrieb26\PhpEdifact\Document\AllowanceCharge;
use Duesentrieb26\PhpEdifact\Document\ArticleNumberType;
use Duesentrieb26\PhpEdifact\Document\Contact;
use Duesentrieb26\PhpEdifact\Document\Date;
use Duesentrieb26\PhpEdifact\Document\DatePrecision;
use Duesentrieb26\PhpEdifact\Document\Party;
use Duesentrieb26\PhpEdifact\Document\PartyIdType;
use Duesentrieb26\PhpEdifact\Exception\EdifactException;
use Duesentrieb26\PhpEdifact\Problems;
use Duesentrieb26\PhpEdifact\Syntax\Segment;

/** Segments that look the same in every ITEK message and version. */
final class Segments
{
    public static function dtm(string $qualifier, Date $date): Segment
    {
        [$value, $format] = match ($date->precision) {
            DatePrecision::Day => [$date->value->format('Ymd'), '102'],
            DatePrecision::Minute => [$date->value->format('YmdHi'), '203'],
            DatePrecision::Week => [$date->value->format('oW'), '616'],
            DatePrecision::Year => [$date->value->format('Y'), '602'],
        };

        return Segment::of('DTM', [$qualifier, $value, $format]);
    }

    /**
     * DTM for a date a guide wants as a day (format 102); $minute and $week add what it lists besides (203, 616).
     * Another precision is a problem.
     */
    public static function dayDtm(string $qualifier, string $label, Date $date, Problems $problems, bool $minute = false, bool $week = false): Segment
    {
        $allowed = [DatePrecision::Day, ...($week ? [DatePrecision::Week] : []), ...($minute ? [DatePrecision::Minute] : [])];
        if (!in_array($date->precision, $allowed, true)) {
            $names = array_map(static fn (DatePrecision $precision): string => strtolower($precision->name), $allowed);
            $dates = 'Date::' . implode(', Date::', $names);
            $last = array_pop($names);
            $problems->add(sprintf('%s must be %sa %s (%s)', $label, $names === [] ? '' : 'a ' . implode(', a ', $names) . ' or ', $last, $dates));
        }

        return self::dtm($qualifier, $date);
    }

    /**
     * DTM+90 and DTM+91 of a reporting period: two days, the end not before the start. $prefix leads every problem.
     *
     * @return list<Segment>
     */
    public static function reportingPeriod(string $prefix, ?Date $from, ?Date $to, Problems $problems): array
    {
        $s = [];
        if ($from !== null) {
            $s[] = self::dayDtm('90', $prefix . 'start of the reporting period', $from, $problems);
        }
        if ($to !== null) {
            $s[] = self::dayDtm('91', $prefix . 'end of the reporting period', $to, $problems);
        }
        // by calendar day, and only between two days: a date of another precision is reported already
        if ($from?->precision === DatePrecision::Day && $to?->precision === DatePrecision::Day
            && $from->value->format('Ymd') > $to->value->format('Ymd')) {
            $problems->add($prefix . 'the reporting period ends before it starts');
        }

        return $s;
    }

    /** @throws EdifactException on an unknown format or a date that does not exist */
    public static function date(Segment $dtm): Date
    {
        $value = $dtm->get(0, 1);
        $format = $dtm->get(0, 2);
        $date = match (true) {
            $format === '102' && ($parsed = \DateTimeImmutable::createFromFormat('!Ymd', $value)) !== false
                && $parsed->format('Ymd') === $value => Date::day($parsed),
            $format === '203' && ($parsed = \DateTimeImmutable::createFromFormat('!YmdHi', $value)) !== false
                && $parsed->format('YmdHi') === $value => Date::minute($parsed),
            $format === '616' && preg_match('/^(\d{4})(\d{2})$/', $value, $m) === 1
                && ($week = Date::week((int) $m[1], (int) $m[2]))->value->format('oW') === $value => $week,
            $format === '602' && preg_match('/^\d{4}$/', $value) === 1 => Date::year((int) $value),
            default => null,
        };

        return $date ?? throw new EdifactException(sprintf('DTM "%s" in format "%s" is not a valid date', $value, $format));
    }

    /** The article number type of a LIN. Every message carries MF and EN; $also names what this one carries besides. */
    public static function articleType(string $label, ArticleNumberType $type, Problems $problems, ArticleNumberType ...$also): string
    {
        if (!in_array($type, [ArticleNumberType::Manufacturer, ArticleNumberType::Gtin, ...$also], true)) {
            $problems->add($type === ArticleNumberType::Base
                ? "$label base article numbers (BA) exist only in ORDERS of ITEK 4.2"
                : "$label article number type {$type->value} exists only in SLSRPT of ITEK 4.2");
        }

        return $type->value;
    }

    /** @throws EdifactException on an article number type the lib does not know */
    public static function readArticleType(Segment $lin): ArticleNumberType
    {
        $code = $lin->get(2, 1);

        return $code === '' ? ArticleNumberType::Manufacturer : (ArticleNumberType::tryFrom($code)
            ?? throw new EdifactException(sprintf("Line %s: unknown article number type '%s'", $lin->get(0), $code)));
    }

    /**
     * NAD, followed by CTA and COM (order EM, TE, FX, AH) when a contact is given.
     *
     * @param string $label where the party stands when it is not a party of the header, e.g. 'line 1: sale 2:'
     *
     * @return list<Segment>
     */
    public static function party(string $role, Party $party, Problems $problems, bool $withWeb, string $label = ''): array
    {
        $who = ltrim("$label party $role");
        $id = $problems->id("$who id", $party->id, 35);
        $names = array_map(
            static fn (string $name): string => Text::cut($name, 35),
            array_slice(array_values(array_filter($party->names, Text::isSet(...))), 0, 3),
        );
        $address = [
            Text::wrap($party->street ?? '', 35, 4),    // a long street is wrapped, as the fork does, not cut
            Text::cut($party->city, 35),
            '',
            $problems->id("$who postcode", $party->postcode, 9) ?? '',
            $problems->id("$who country", $party->country, 3) ?? '',
        ];
        $contact = $party->contact;
        $contactName = Text::cut($contact?->name, 35);
        $channels = $contact === null ? [] : array_filter([
            'EM' => $problems->id("$who e-mail", $contact->email, 512),
            'TE' => $problems->id("$who phone", $contact->phone, 512),
            'FX' => $problems->id("$who fax", $contact->fax, 512),
            'AH' => $withWeb ? $problems->id("$who web address", $contact->web, 512) : null,
        ], static fn (?string $number): bool => $number !== null);      // a '0' is a number
        $hasContact = $contactName !== '' || $channels !== [];

        if ($id === null && $names === [] && array_filter($address, static fn (array|string $part): bool => $part !== [] && $part !== '') === [] && !$hasContact) {
            return [];          // an empty Party object means "not set"
        }
        if ($id === null && $names === []) {
            $problems->add("$who needs an id or a name");
        }
        $segments = [Segment::of('NAD', $role, $id === null ? '' : [$id, '', $party->idType->value], '', $names, ...$address)];

        if ($hasContact) {
            if ($contactName === '') {
                $problems->add("$who: a contact needs a name");
            }
            $segments[] = Segment::of('CTA', '', ['', $contactName]);
            foreach ($channels as $code => $number) {
                $segments[] = Segment::of('COM', [$number, $code]);
            }
        }

        return $segments;
    }

    /** Reports what the ITEK 4.2 guides make mandatory for a party: its id, its name and full address, or both. */
    public static function requireParty(string $label, ?Party $party, bool $id, bool $address, Problems $p): void
    {
        if ($party === null) {
            return;
        }
        $missing = array_keys(array_filter([
            'id' => $id && !Text::isSet($party->id),
            'name' => $address && array_filter($party->names, Text::isSet(...)) === [],
            'street' => $address && !Text::isSet($party->street),
            'city' => $address && !Text::isSet($party->city),
            'postcode' => $address && !Text::isSet($party->postcode),
            'country' => $address && !Text::isSet($party->country),
        ]));
        if ($missing !== []) {
            $p->add(sprintf('ITEK 4.2: the %s needs %s', $label, implode(', ', $missing)));
        }
    }

    /**
     * NAD with CTA/COM for a party the guide makes mandatory, together with its id (manufacturer, wholesaler).
     *
     * @return list<Segment>
     */
    public static function requiredParty(string $role, string $label, ?Party $party, Problems $p): array
    {
        $segments = $party === null ? [] : self::party($role, $party, $p, false);
        if ($segments === []) {
            $p->add("the $label (NAD+$role) is required");
        } else {
            self::requireParty($label, $party, true, false, $p);
        }

        return $segments;
    }

    public static function readParty(Segment $nad): Party
    {
        return new Party(
            id: Text::opt($nad->get(1)),
            // No agency code: GLN, as ITEK partners send it. An unknown code is not a GLN.
            idType: $nad->get(1, 2) === '' ? PartyIdType::Gln : (PartyIdType::tryFrom($nad->get(1, 2)) ?? PartyIdType::Bilateral),
            names: array_values(array_filter(array_map(trim(...), $nad->elements[3] ?? []), Text::isSet(...))),
            street: Text::opt(implode(' ', array_filter(array_map(trim(...), $nad->elements[4] ?? []), Text::isSet(...)))),
            city: Text::opt($nad->get(5)),
            postcode: Text::opt($nad->get(7)),
            country: Text::opt($nad->get(8)),
        );
    }

    /** No party, or what an empty NAD leaves: at most the agency code of an id that is missing. A later NAD takes its place. */
    public static function noParty(?Party $party): bool
    {
        return $party === null || $party == new Party(idType: $party->idType);
    }

    /** Adds a CTA or COM that follows a NAD to that party's contact. */
    public static function readContact(Party $party, Segment $ctaOrCom): void
    {
        $contact = $party->contact ??= new Contact();
        if ($ctaOrCom->tag === 'CTA') {
            $contact->name = Text::opt($ctaOrCom->get(1, 1));

            return;
        }
        $number = $ctaOrCom->get(0);
        match ($ctaOrCom->get(0, 1)) {
            'EM' => $contact->email = $number,
            'TE' => $contact->phone = $number,
            'FX' => $contact->fax = $number,
            'AH' => $contact->web = $number,
            default => null,
        };
    }

    /**
     * RFF with one reference number; nothing when the value is unset.
     *
     * @return list<Segment>
     */
    public static function rff(string $qualifier, string $label, ?string $value, Problems $problems, ?string $line = null): array
    {
        $value = $problems->id($label, $value, 35);
        $line = $problems->id("$label line", $line, 6);

        return $value === null ? [] : [Segment::of('RFF', [$qualifier, $value, $line ?? ''])];
    }

    /**
     * RFF+AFO (characters 1-30) and RFF+AFP (31-60) for a project name. It is text, so it is cut, not rejected.
     *
     * @return list<Segment>
     */
    public static function projectName(?string $name): array
    {
        $chunks = Text::chunks(Text::cut($name, 60), 30, 30);

        return array_map(
            static fn (string $qualifier, string $chunk): Segment => Segment::of('RFF', [$qualifier, $chunk]),
            array_slice(['AFO', 'AFP'], 0, count($chunks)),
            $chunks,
        );
    }

    /**
     * FTX with up to five lines of 70 characters, wrapped at word boundaries; nothing when the text is unset.
     *
     * @return list<Segment>
     */
    public static function ftx(string $qualifier, ?string $text): array
    {
        $lines = Text::wrap($text ?? '', 70, 5);

        return $lines === [] ? [] : [Segment::of('FTX', $qualifier, '', '', $lines)];
    }

    /** Joins the lines of an FTX back into one text. */
    public static function readFtx(Segment $ftx): string
    {
        return implode(' ', array_filter($ftx->elements[3] ?? [], Text::isSet(...)));
    }

    /**
     * IMD with a description code and up to two text components.
     *
     * @param list<string> $texts
     * @param string       $agency '89' (ITEK) up to version 3.5, '' from 4.2 on
     */
    public static function imd(string $code, array $texts, string $agency): Segment
    {
        return Segment::of('IMD', '', '', [$code, '', $agency, ...$texts]);
    }

    /**
     * The text of a line IMD (SP, ZU). Its two components are either positions 1-35 and 36-40 of one
     * text (guide) or two parts split at a word boundary (fork and most senders): a first component
     * shorter than 35 characters cannot be the positional form, so the parts are joined with a space.
     */
    public static function imdText(Segment $imd): string
    {
        $first = $imd->get(2, 3);
        $second = $imd->get(2, 4);
        if ($second === '') {
            return $first;
        }

        return mb_strlen($first) < 35 ? rtrim($first) . ' ' . ltrim($second) : $first . $second;
    }

    /**
     * IMD segments for the specification (2 x 40 characters) and the additional texts (8 x 40) of a line.
     *
     * @param list<string> $texts
     * @param string       $agency       '89' (ITEK) where the profile wants it, '' otherwise
     * @param bool         $splitAtWords true: two components split at a word boundary, as the fork writes;
     *                                   false: characters 1-35 and 36-40, as the guides define
     *
     * @return list<Segment>
     */
    public static function lineTexts(?string $specification, array $texts, string $agency, bool $splitAtWords): array
    {
        $components = static fn (string $line): array => $splitAtWords ? Text::wrap($line, 35, 2) : Text::chunks($line, 35, 5);
        $s = [];
        foreach (Text::wrap($specification ?? '', 40, 2) as $line) {
            $s[] = self::imd('SP', $components($line), $agency);
        }
        $lines = array_merge(...array_map(static fn (string $text): array => Text::wrap($text, 40, 8), array_values($texts)));
        foreach (array_slice($lines, 0, 8) as $line) {
            $s[] = self::imd('ZU', $components($line), $agency);
        }

        return $s;
    }

    /**
     * PIA with the generated number of a variant article, in up to five parts of 35 characters.
     *
     * @param string $agency '89' (ITEK) up to version 3.5, '' from 4.2 on
     *
     * @return list<Segment>
     */
    public static function pia(string $label, ?string $variantArticleNumber, string $agency, Problems $problems): array
    {
        $number = trim($variantArticleNumber ?? '');
        if ($number === '') {
            return [];
        }
        if (mb_strlen($number) > 175) {
            $problems->add(sprintf('%s is longer than 175 characters', $label));
        }

        return [Segment::of('PIA', '1', ...array_map(
            static fn (string $part): array => [$part, 'GA', '', $agency],
            Text::chunks($number, 35, 35, 35, 35, 35),
        ))];
    }

    /**
     * PIA with batch numbers (NB), serial numbers (SN) and ranges of serial numbers (SNe first, SNl last),
     * five numbers per segment.
     *
     * @param list<string>                       $batchNumbers
     * @param list<string>                       $serialNumbers
     * @param list<array{0: string, 1: string}>  $serialNumberRanges first and last serial number
     * @param string                             $agency '89' (ITEK) up to version 3.5, '' from 4.2 on
     * @param int                                $max    how many numbers the message type can carry
     *
     * @return list<Segment>
     */
    public static function batchesAndSerials(array $batchNumbers, array $serialNumbers, array $serialNumberRanges, string $label, string $agency, int $max, Problems $p): array
    {
        $coded = [];
        foreach ($batchNumbers as $number) {
            $coded[] = [$number, 'NB'];
        }
        foreach ($serialNumbers as $number) {
            $coded[] = [$number, 'SN'];
        }
        foreach ($serialNumberRanges as $range) {
            if (!Text::isSet($range[0] ?? null) || !Text::isSet($range[1] ?? null)) {
                $p->add("$label a range of serial numbers needs a first and a last number");
            }
            $coded[] = [$range[0] ?? null, 'SNe'];
            $coded[] = [$range[1] ?? null, 'SNl'];
        }
        $numbers = [];
        foreach ($coded as [$number, $code]) {
            if (($number = $p->id("$label batch/serial number", $number, 35)) !== null) {
                $numbers[] = [$number, $code, '', $agency];
            }
        }
        if (count($numbers) > $max) {
            $p->add("$label at most $max batch and serial numbers can be sent");
        }

        return array_map(
            static fn (array $chunk): Segment => Segment::of('PIA', '1', ...$chunk),
            array_chunk($numbers, 5),
        );
    }

    /**
     * Adds the batch and serial numbers of a PIA to the three lists; other numbers and empty ones are skipped.
     * A last serial number (SNl) closes the range the latest first serial number (SNe) opened.
     *
     * @param list<string>                      $batchNumbers
     * @param list<string>                      $serialNumbers
     * @param list<array{0: string, 1: string}> $serialNumberRanges
     */
    public static function readBatchesAndSerials(Segment $pia, array &$batchNumbers, array &$serialNumbers, array &$serialNumberRanges): void
    {
        foreach (array_slice($pia->elements, 1) as $number) {
            if (($number[0] ?? '') === '') {
                continue;
            }
            $last = array_key_last($serialNumberRanges);
            match ($number[1] ?? '') {
                'NB' => $batchNumbers[] = $number[0],
                'SN' => $serialNumbers[] = $number[0],
                'SNe' => $serialNumberRanges[] = [$number[0], ''],
                'SNl' => $last !== null && $serialNumberRanges[$last][1] === ''
                    ? $serialNumberRanges[$last][1] = $number[0]
                    : $serialNumberRanges[] = ['', $number[0]],
                default => null,
            };
        }
    }

    /**
     * ALC, followed by PCD and/or MOA.
     *
     * @return list<Segment>
     */
    public static function allowance(AllowanceCharge $allowance, Problems $problems): array
    {
        $hasPercent = Text::isSet($allowance->percent);
        $hasAmount = Text::isSet($allowance->amount);
        if (!$hasPercent && !$hasAmount) {
            $problems->add('allowance/charge needs a percentage or an amount');

            return [];
        }

        $code = $problems->id('allowance/charge code', $allowance->code, 3) ?? ($hasPercent ? 'RAA' : 'FI');
        $segments = [Segment::of('ALC', $allowance->isCharge ? 'C' : 'A', '', '', '', [$code, '', '', Text::cut($allowance->description, 35)])];
        if ($hasPercent) {
            $segments[] = Segment::of('PCD', ['3', Num::toEdi('allowance/charge percentage', $allowance->percent, $problems)]);
        }
        if ($hasAmount) {
            $segments[] = Segment::of('MOA', ['8', Num::toEdi('allowance/charge amount', $allowance->amount, $problems)]);
        }

        return $segments;
    }

    /**
     * The net multiplier of an ALC group and its money value, or null when the group is not a multiplier.
     * What makes it one is PCD+1, not the code SF: the fork also writes plain discounts with code SF.
     *
     * @param list<Segment> $group an ALC with the PCD/MOA that follow it
     *
     * @return array{0: string, 1: ?string}|null
     */
    public static function readMultiplier(array $group): ?array
    {
        $multiplier = null;
        $amount = null;
        foreach ($group as $segment) {
            if ($segment->tag === 'PCD' && $segment->get(0) === '1') {
                $multiplier = Num::fromEdi($segment->get(0, 1));
            } elseif ($segment->tag === 'MOA' && $segment->get(0) === '8') {
                $amount = Num::fromEdi($segment->get(0, 1));
            }
        }

        return $multiplier === null ? null : [$multiplier, $amount];
    }

    /** @param list<Segment> $group an ALC with the PCD/MOA that follow it */
    public static function readAllowance(array $group): AllowanceCharge
    {
        $allowance = new AllowanceCharge();
        foreach ($group as $segment) {
            match ($segment->tag) {
                'ALC' => [$allowance->isCharge, $allowance->code, $allowance->description]
                    = [$segment->get(0) === 'C', Text::opt($segment->get(4)), Text::opt($segment->get(4, 3))],
                // PCD+3 is the percentage, MOA+8 the amount. Others (PCD+1 multiplier, MOA+25 basis) are not the value.
                'PCD' => $segment->get(0) === '3' ? $allowance->percent = Num::fromEdi($segment->get(0, 1)) : null,
                'MOA' => $segment->get(0) === '8' ? $allowance->amount = Num::fromEdi($segment->get(0, 1)) : null,
                default => null,
            };
        }
        // Keep the code only when writing would not derive the same one.
        if ($allowance->code === ($allowance->percent !== null ? 'RAA' : 'FI')) {
            $allowance->code = null;
        }

        return $allowance;
    }
}

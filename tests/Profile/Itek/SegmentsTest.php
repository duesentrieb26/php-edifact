<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Tests\Profile\Itek;

use Duesentrieb26\PhpEdifact\Document\AllowanceCharge;
use Duesentrieb26\PhpEdifact\Document\ArticleNumberType;
use Duesentrieb26\PhpEdifact\Document\Contact;
use Duesentrieb26\PhpEdifact\Document\Date;
use Duesentrieb26\PhpEdifact\Document\Party;
use Duesentrieb26\PhpEdifact\Exception\EdifactException;
use Duesentrieb26\PhpEdifact\Exception\ValidationException;
use Duesentrieb26\PhpEdifact\Problems;
use Duesentrieb26\PhpEdifact\Profile\Itek\Segments;
use Duesentrieb26\PhpEdifact\Syntax\Segment;
use Duesentrieb26\PhpEdifact\Syntax\Tokenizer;
use PHPUnit\Framework\TestCase;

final class SegmentsTest extends TestCase
{
    public function testDtmFormats(): void
    {
        self::assertSame("DTM+4:20261125:102'", Tokenizer::format([Segments::dtm('4', Date::day(new \DateTimeImmutable('2026-11-25 13:00')))]));
        self::assertSame("DTM+2:202611250830:203'", Tokenizer::format([Segments::dtm('2', Date::minute(new \DateTimeImmutable('2026-11-25 08:30:59')))]));
        self::assertSame("DTM+2:202648:616'", Tokenizer::format([Segments::dtm('2', Date::week(2026, 48))]));
        self::assertSame("DTM+2:202101:616'", Tokenizer::format([Segments::dtm('2', Date::week(2021, 1))]));
    }

    public function testDtmReadsBack(): void
    {
        self::assertEquals(Date::week(2026, 48), Segments::date(Segment::of('DTM', ['2', '202648', '616'])));
        self::assertEquals(Date::day(new \DateTimeImmutable('2026-11-25')), Segments::date(Segment::of('DTM', ['4', '20261125', '102'])));
        self::assertEquals(Date::minute(new \DateTimeImmutable('2026-11-25 08:30')), Segments::date(Segment::of('DTM', ['2', '202611250830', '203'])));
    }

    public function testInvalidDateThrows(): void
    {
        $this->expectException(EdifactException::class);
        Segments::date(Segment::of('DTM', ['2', '201410000000', '203']));   // day 00, as printed in the 4.2 guide
    }

    public function testUnknownDateFormatThrows(): void
    {
        $this->expectException(EdifactException::class);
        Segments::date(Segment::of('DTM', ['2', '2026', '718']));
    }

    public function testPartyWithIdAndContact(): void
    {
        $p = new Problems();
        $party = new Party('4012345300017', contact: new Contact('Muster, Max', 'max@example.com', '+49 (0123) 4567'));
        self::assertSame(
            "NAD+WS+4012345300017::9'CTA++:Muster, Max'COM+max@example.com:EM'COM+?+49 (0123) 4567:TE'",
            Tokenizer::format(Segments::party('WS', $party, $p, true)),
        );
        $p->throwIfAny();
    }

    public function testWebAddressIsOnlyWrittenWhenAllowed(): void
    {
        $p = new Problems();
        $party = new Party('1', contact: new Contact('X', fax: '0123', web: 'example.com'));
        self::assertSame("NAD+SU+1::9'CTA++:X'COM+0123:FX'COM+example.com:AH'", Tokenizer::format(Segments::party('SU', $party, $p, true)));
        self::assertSame("NAD+SU+1::9'CTA++:X'COM+0123:FX'", Tokenizer::format(Segments::party('SU', $party, $p, false)));
    }

    public function testAZeroIsWrittenAsAValueNotAsNothing(): void
    {
        $p = new Problems();
        self::assertSame("NAD+SU+1::9'CTA++:X'COM+0:TE'", Tokenizer::format(Segments::party('SU', new Party('1', contact: new Contact('X', phone: '0')), $p, false)));
        self::assertSame("NAD+SU+++++0'", Tokenizer::format(Segments::party('SU', new Party(city: '0'), $p, false)));
        try {
            $p->throwIfAny();
            self::fail('a party of nothing but a city has no id and no name');
        } catch (ValidationException $e) {
            self::assertSame(['party SU needs an id or a name'], $e->problems);
        }
    }

    public function testPartyWithoutIdCutsNamesButRejectsLongId(): void
    {
        $p = new Problems();
        $party = new Party(names: [str_repeat('ä', 40), 'zwei'], street: 'Musterweg 55a', city: 'Musterstadt', postcode: '12345', country: 'DE');
        self::assertSame(
            'NAD+ST+++' . str_repeat('ä', 35) . ":zwei+Musterweg 55a+Musterstadt++12345+DE'",
            Tokenizer::format(Segments::party('ST', $party, $p, false)),
        );
        Segments::party('SU', new Party(str_repeat('9', 36)), $p, false);
        $this->expectException(ValidationException::class);
        $p->throwIfAny();
    }

    public function testEmptyPartyProducesNothing(): void
    {
        $p = new Problems();
        self::assertSame([], Segments::party('ST', new Party('', names: [''], street: ' ', contact: new Contact('')), $p, false));
        $p->throwIfAny();
    }

    public function testPartyNeedsIdOrNameAndContactNeedsName(): void
    {
        $p = new Problems();
        Segments::party('ST', new Party(street: 'Musterweg 1'), $p, false);
        Segments::party('WS', new Party('1', contact: new Contact(email: 'a@b.de')), $p, false);
        try {
            $p->throwIfAny();
            self::fail('expected ValidationException');
        } catch (ValidationException $e) {
            self::assertCount(2, $e->problems, $e->getMessage());
        }
    }

    public function testUnknownIdAgencyReadsAsBilateralNotAsGln(): void
    {
        self::assertSame(
            \Duesentrieb26\PhpEdifact\Document\PartyIdType::Bilateral,
            Segments::readParty(Segment::of('NAD', 'WS', ['4711', '', '91']))->idType,
        );
    }

    public function testLongStreetIsWrappedNotCutAndReadBack(): void
    {
        $p = new Problems();
        $party = new Party('1', street: 'Gewerbegebiet Sued, Carl-Friedrich-Gauss-Strasse 127');
        $segments = Segments::party('ST', $party, $p, false);
        self::assertSame("NAD+ST+1::9+++Gewerbegebiet Sued,:Carl-Friedrich-Gauss-Strasse 127'", Tokenizer::format($segments));
        self::assertSame('Gewerbegebiet Sued, Carl-Friedrich-Gauss-Strasse 127', Segments::readParty($segments[0])->street);
    }

    public function testReadPartyAndContact(): void
    {
        $party = Segments::readParty(Segment::of('NAD', 'ST', '', '', ['A', 'B'], 'Musterweg 55a', 'Musterstadt', '', '12345', 'DE'));
        Segments::readContact($party, Segment::of('CTA', '', ['', 'Test']));
        Segments::readContact($party, Segment::of('COM', ['+49 123', 'TE']));
        self::assertEquals(
            new Party(names: ['A', 'B'], street: 'Musterweg 55a', city: 'Musterstadt', postcode: '12345', country: 'DE', contact: new Contact('Test', phone: '+49 123')),
            $party,
        );
    }

    public function testReadPartyWithBilateralId(): void
    {
        $party = Segments::readParty(Segment::of('NAD', 'SU', ['4711', '', 'ZZZ']));
        self::assertEquals(new Party('4711', \Duesentrieb26\PhpEdifact\Document\PartyIdType::Bilateral), $party);
    }

    public function testAllowanceRateAndMoney(): void
    {
        $p = new Problems();
        self::assertSame("ALC+A++++RAA'PCD+3:10,00'", Tokenizer::format(Segments::allowance(new AllowanceCharge(percent: '10.00'), $p)));
        self::assertSame("ALC+C++++FI'MOA+8:10,50'", Tokenizer::format(Segments::allowance(new AllowanceCharge(true, amount: '10.50'), $p)));
        self::assertSame("ALC+A++++RAA'PCD+3:3'MOA+8:9'", Tokenizer::format(Segments::allowance(new AllowanceCharge(percent: '3', amount: '9'), $p)));
        $p->throwIfAny();
        self::assertEquals(
            new AllowanceCharge(percent: '10.00'),
            Segments::readAllowance([Segment::of('ALC', 'A', '', '', '', 'RAA'), Segment::of('PCD', ['3', '10.00'])]),
        );
        self::assertEquals(
            new AllowanceCharge(true, amount: '10.50'),
            Segments::readAllowance([Segment::of('ALC', 'C', '', '', '', 'FI'), Segment::of('MOA', ['8', '10,50'])]),
        );
    }

    public function testAllowanceWithoutValueIsAProblem(): void
    {
        $p = new Problems();
        Segments::allowance(new AllowanceCharge(), $p);
        $this->expectException(ValidationException::class);
        $p->throwIfAny();
    }

    public function testYearDate(): void
    {
        self::assertSame("DTM+94:2024:602'", Tokenizer::format([Segments::dtm('94', Date::year(2024))]));
        self::assertEquals(Date::year(2024), Segments::date(Segment::of('DTM', ['94', '2024', '602'])));
    }

    public function testYearDateNeedsFourDigits(): void
    {
        $this->expectException(EdifactException::class);
        Segments::date(Segment::of('DTM', ['94', '24', '602']));
    }

    public function testBatchesAndSerialsFivePerPia(): void
    {
        $p = new Problems();
        $s = Segments::batchesAndSerials(['C1'], ['S1', 'S2', 'S3'], [['S10', 'S19']], 'line 1:', '', 45, $p);
        self::assertSame("PIA+1+C1:NB+S1:SN+S2:SN+S3:SN+S10:SNe'PIA+1+S19:SNl'", Tokenizer::format($s));
        $p->throwIfAny();

        // the range is split across the two PIA and must come back as one
        $batches = $serials = $ranges = [];
        foreach ($s as $pia) {
            Segments::readBatchesAndSerials($pia, $batches, $serials, $ranges);
        }
        self::assertSame([['C1'], ['S1', 'S2', 'S3'], [['S10', 'S19']]], [$batches, $serials, $ranges]);
    }

    public function testBatchesAndSerialsProblems(): void
    {
        $p = new Problems();
        Segments::batchesAndSerials(['C1', 'C2'], ['S1'], [['S10', '']], 'line 1:', '', 2, $p);   // 4 numbers > 2, open range
        try {
            $p->throwIfAny();
            self::fail('expected problems');
        } catch (ValidationException $e) {
            self::assertCount(2, $e->problems, $e->getMessage());
        }
    }

    public function testLastSerialWithoutFirstIsKept(): void
    {
        $batches = $serials = $ranges = [];
        Segments::readBatchesAndSerials(Segment::of('PIA', '1', ['S19', 'SNl'], ['X', 'GA']), $batches, $serials, $ranges);
        self::assertSame([['', 'S19']], $ranges);
    }

    public function testRequiredPartyNeedsThePartyAndItsId(): void
    {
        $p = new Problems();
        self::assertSame([], Segments::requiredParty('SU', 'supplier', null, $p));
        self::assertCount(1, Segments::requiredParty('WS', 'buyer', new Party(names: ['Handel']), $p));
        try {
            $p->throwIfAny();
            self::fail('expected 2 problems');
        } catch (ValidationException $e) {
            self::assertCount(2, $e->problems, $e->getMessage());
        }

        $p = new Problems();
        $segments = Segments::requiredParty('WS', 'buyer', new Party('2'), $p);
        self::assertCount(1, $segments);
        self::assertSame(['NAD', 'WS', '2'], [$segments[0]->tag, $segments[0]->get(0), $segments[0]->get(1)]);
        $p->throwIfAny();
    }

    public function testReadArticleType(): void
    {
        self::assertSame(ArticleNumberType::Manufacturer, Segments::readArticleType(Segment::of('LIN', '1', '', ['A1'])));
        self::assertSame(ArticleNumberType::Gtin, Segments::readArticleType(Segment::of('LIN', '1', 'L', ['A1', 'EN'])));
        $this->expectException(EdifactException::class);
        Segments::readArticleType(Segment::of('LIN', '1', '', ['A1', 'XX']));
    }

    public function testArticleTypeRejectsWhatTheMessageDoesNotCarry(): void
    {
        $problems = static function (ArticleNumberType $type, ArticleNumberType ...$also): array {
            $p = new Problems();
            self::assertSame($type->value, Segments::articleType('line 1:', $type, $p, ...$also));
            try {
                $p->throwIfAny();

                return [];
            } catch (ValidationException $e) {
                return $e->problems;
            }
        };
        $ba = ['line 1: base article numbers (BA) exist only in ORDERS of ITEK 4.2'];
        self::assertSame([], $problems(ArticleNumberType::Manufacturer));
        self::assertSame([], $problems(ArticleNumberType::Gtin));
        self::assertSame($ba, $problems(ArticleNumberType::Base));
        self::assertSame(['line 1: article number type BP exists only in SLSRPT of ITEK 4.2'], $problems(ArticleNumberType::Buyer));
        // ORDERS 4.2 carries BA, SLSRPT carries BP and SG, and neither carries the other's
        self::assertSame([], $problems(ArticleNumberType::Base, ArticleNumberType::Base));
        self::assertSame(['line 1: article number type SG exists only in SLSRPT of ITEK 4.2'], $problems(ArticleNumberType::ProductGroup, ArticleNumberType::Base));
        self::assertSame([], $problems(ArticleNumberType::Buyer, ArticleNumberType::Buyer, ArticleNumberType::ProductGroup));
        self::assertSame($ba, $problems(ArticleNumberType::Base, ArticleNumberType::Buyer, ArticleNumberType::ProductGroup));
        // reading knows the new types
        self::assertSame(ArticleNumberType::Buyer, Segments::readArticleType(Segment::of('LIN', '1', '', ['A1', 'BP'])));
    }

    public function testDayDtmReportsAnotherPrecision(): void
    {
        $day = Date::day(new \DateTimeImmutable('2026-12-04'));
        $minute = Date::minute(new \DateTimeImmutable('2026-12-04 08:30'));
        $p = new Problems();
        self::assertSame("DTM+137:20261204:102'", Tokenizer::format([Segments::dayDtm('137', 'document date', $day, $p)]));
        self::assertSame("DTM+171:202612040830:203'", Tokenizer::format([Segments::dayDtm('171', 'reference date', $minute, $p, true)]));
        $p->throwIfAny();

        Segments::dayDtm('137', 'document date', $minute, $p);
        Segments::dayDtm('171', 'reference date', Date::week(2026, 49), $p, true);
        Segments::dayDtm('90', 'start', Date::year(2026), $p);
        try {
            $p->throwIfAny();
            self::fail('expected 3 problems');
        } catch (ValidationException $e) {
            self::assertSame([
                'document date must be a day (Date::day)',
                'reference date must be a day or a minute (Date::day, Date::minute)',
                'start must be a day (Date::day)',
            ], $e->problems);
        }
    }

    public function testEmptyBatchAndSerialNumbersAreNotRead(): void
    {
        $batches = $serials = $ranges = [];
        $pia = Segment::of('PIA', '1', ['', 'NB'], ['C1', 'NB'], ['', 'SN'], ['S1', 'SN'], ['', 'SNe'], ['S9', 'SNl']);
        Segments::readBatchesAndSerials($pia, $batches, $serials, $ranges);
        self::assertSame([['C1'], ['S1'], [['', 'S9']]], [$batches, $serials, $ranges]);
    }

    public function testZeroIsAnIdNotAMissingOne(): void
    {
        self::assertSame('0', Segments::readParty(Segment::of('NAD', 'SU', ['0', '', '9']))->id);
    }

    public function testDayDtmCanAllowAWeek(): void
    {
        $week = Date::week(2026, 49);
        $minute = Date::minute(new \DateTimeImmutable('2026-12-04 08:30'));
        $p = new Problems();
        self::assertSame("DTM+58E:202649:616'", Tokenizer::format([Segments::dayDtm('58E', 'backorder date', $week, $p, week: true)]));
        self::assertSame("DTM+2:202612040830:203'", Tokenizer::format([Segments::dayDtm('2', 'delivery date', $minute, $p, minute: true, week: true)]));
        self::assertSame("DTM+2:202649:616'", Tokenizer::format([Segments::dayDtm('2', 'delivery date', $week, $p, minute: true, week: true)]));
        $p->throwIfAny();

        Segments::dayDtm('58E', 'backorder date', $minute, $p, week: true);
        Segments::dayDtm('2', 'delivery date', Date::year(2026), $p, minute: true, week: true);
        Segments::dayDtm('171', 'reference date', $week, $p, minute: true);
        try {
            $p->throwIfAny();
            self::fail('expected 3 problems');
        } catch (ValidationException $e) {
            self::assertSame([
                'backorder date must be a day or a week (Date::day, Date::week)',
                'delivery date must be a day, a week or a minute (Date::day, Date::week, Date::minute)',
                'reference date must be a day or a minute (Date::day, Date::minute)',
            ], $e->problems);
        }
    }
}

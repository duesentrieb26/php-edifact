<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Profile\Itek;

use Duesentrieb26\PhpEdifact\Document\DespatchLine;
use Duesentrieb26\PhpEdifact\Document\Package;
use Duesentrieb26\PhpEdifact\Document\Party;
use Duesentrieb26\PhpEdifact\Document\QuantityVariance;
use Duesentrieb26\PhpEdifact\Problems;
use Duesentrieb26\PhpEdifact\Syntax\Segment;

/** DESADV segments that are the same in ITEK 3.5 and 4.2. */
final class DesadvSegments
{
    /**
     * NAD with the references that belong to the party (RFF+XA, RFF+API) and its contact.
     *
     * @return list<Segment>
     */
    public static function party(string $role, ?Party $party, ?string $registrationNumber, Problems $p, bool $withWeb): array
    {
        $segments = $party === null ? [] : Segments::party($role, $party, $p, $withWeb);
        if ($segments !== []) {
            array_splice($segments, 1, 0, [
                ...Segments::rff('XA', "party $role registration number", $registrationNumber, $p),
                ...Segments::rff('API', "party $role additional id", $party->additionalId, $p),
            ]);
        }

        return $segments;
    }

    /**
     * The packaging hierarchy, numbered depth-first: CPS+1, CPS+2+1, CPS+3+1, ...
     *
     * @param list<Package>                          $packages
     * @param callable(DespatchLine): list<Segment> $line         writes one line in the profile's form
     * @param bool                                  $typeRequired a PAC needs the type of package (ITEK 4.2)
     *
     * @return list<Segment>
     */
    public static function packages(array $packages, callable $line, Problems $p, bool $typeRequired = false): array
    {
        $segments = [];
        $next = 1;
        $walk = static function (Package $package, ?int $parent) use (&$walk, &$segments, &$next, $line, $p, $typeRequired): void {
            $id = $next++;
            array_push($segments, ...self::package($package, $id, $parent, $p, $typeRequired));
            foreach ($package->lines as $despatchLine) {
                array_push($segments, ...$line($despatchLine));
            }
            foreach ($package->packages as $child) {
                $walk($child, $id);
            }
        };
        foreach ($packages as $package) {
            $walk($package, null);
        }

        return $segments;
    }

    /**
     * CPS, PAC, MEA, PCI, GIN for one level.
     *
     * @return list<Segment>
     */
    private static function package(Package $package, int $id, ?int $parent, Problems $p, bool $typeRequired): array
    {
        $label = "package $id:";
        $s = [Segment::of('CPS', (string) $id, $parent === null ? '' : (string) $parent)];

        $type = $p->id("$label type", $package->type, 17);
        if ($type !== null || Text::isSet($package->quantity)) {
            if (preg_match('/^\d{1,8}\z/', trim($package->quantity ?? '')) !== 1) {
                $p->add("$label needs a whole number of packages");
            }
            if ($typeRequired && $type === null) {
                $p->add("$label the type of package is required");
            }
            $s[] = Segment::of('PAC', trim($package->quantity ?? ''), '', $type ?? '', '', $package->returnable ? ['', '3'] : '');
        }
        if (count($s) === 1 && ($package->measurements !== [] || Text::isSet($package->identifier))) {
            $p->add("$label measurements and an identifier need the number and type of packages");
        }
        if (count($package->measurements) > 5) {
            $p->add("$label at most 5 measurements can be sent");
        }
        foreach ($package->measurements as $measurement) {
            $s[] = Segment::of('MEA', 'AAE', $p->required("$label measurement dimension", $measurement->dimension, 3), [
                $p->required("$label measurement unit", $measurement->unit, 3),
                Num::toEdi("$label measurement", $measurement->value, $p),
            ]);
        }
        if (($identifier = $p->id("$label identifier", $package->identifier, 35)) !== null) {
            $s[] = Segment::of('PCI', $package->identifierType->marking());
            $s[] = Segment::of('GIN', $package->identifierType->value, $identifier);
        }

        return $s;
    }

    /**
     * QVR, followed by the date of the backorder when there is one.
     *
     * @param string $qualifier quantity qualifier: '21' in ITEK 3.5, '12' in ITEK 4.2
     *
     * @return list<Segment>
     */
    public static function variance(?QuantityVariance $variance, string $label, string $qualifier, Problems $p): array
    {
        if ($variance === null) {
            return [];
        }
        $s = [Segment::of('QVR', [Num::toEdi("$label quantity variance", $variance->quantity, $p), $qualifier], $variance->reason->value)];
        if ($variance->backorderDate !== null) {
            $s[] = Segments::dayDtm('58E', "$label backorder date", $variance->backorderDate, $p, week: true);
        }

        return $s;
    }

}

<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Document;

/**
 * A despatch advice / delivery note (DESADV), independent of the profile it is sent in.
 *
 * The goods are described as a tree of packages; every advice has at least one level. Totals such as the
 * number of packages or the gross weight of the shipment are not calculated: give them on the top package.
 */
final class DespatchAdvice
{
    /**
     * @param list<DeliveryDate> $deliveryDates              kinds Despatch, Fixed, Latest, Earliest
     * @param ?string            $supplierRegistrationNumber e.g. the WEEE registration number
     * @param ?Party             $consignee                  ITEK 4.2 only
     * @param ?string            $deliveryTerms              ITEK 3.5 only, code from the guide
     * @param ?string            $shipmentNumber             unique number of the shipment
     * @param ?string            $transportMode              code from the guide, e.g. '30' road
     * @param ?string            $transportMeans             code from the guide, e.g. '31' truck, '51' parcel service
     * @param list<Package>      $packages
     */
    public function __construct(
        public string $number,
        public Date $date,
        public DespatchAdviceType $type = DespatchAdviceType::DespatchAdvice,
        public array $deliveryDates = [],
        public ?Party $supplier = null,
        public ?string $supplierRegistrationNumber = null,
        public ?Party $buyer = null,
        public ?Party $shipTo = null,
        public ?Party $consignee = null,
        public ?Party $carrier = null,
        public ?string $deliveryTerms = null,
        public ?string $shipmentNumber = null,
        public ?string $transportMode = null,
        public ?string $transportMeans = null,
        public array $packages = [],
    ) {
    }
}

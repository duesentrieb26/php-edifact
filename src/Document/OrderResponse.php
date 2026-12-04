<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Document;

/**
 * An order confirmation (ORDRSP), independent of the profile it is sent in.
 *
 * It holds the fields of all supported profiles. A field the chosen profile cannot carry is left out
 * when writing; the README lists which profile carries what.
 */
final class OrderResponse
{
    /**
     * @param string                  $number                     the supplier's order number
     * @param bool                    $isChange                   corrects an earlier confirmation with the same number
     * @param ?string                 $orderNumber                the buyer's order number
     * @param ?Date                   $orderDate                  date of the buyer's order; ITEK 4.2 only in the header
     * @param list<DeliveryDate>      $deliveryDates              ITEK 3.5 only
     * @param bool                    $deliveryDateUnknown        no delivery date can be given yet; ITEK 3.5 only
     * @param ?string                 $legalText                  standard text required by law; ITEK 4.2 only
     * @param ?Date                   $supplierProcessDate        ITEK 4.2 only
     * @param ?Date                   $projectDate                ITEK 4.2 only
     * @param ?string                 $branchNumber               ITEK 3.5 only
     * @param ?string                 $callOffOrderNumber         ITEK 3.5 only
     * @param ?string                 $collectiveOrderNumber      ITEK 3.5 only
     * @param ?string                 $supplierRegistrationNumber the supplier's company registration number
     * @param ?Party                  $consignee                  ITEK 4.2 only
     * @param ?string                 $transportMode              ITEK 3.5 only, code from the guide
     * @param ?string                 $deliveryTerms              ITEK 3.5 only, code from the guide
     * @param list<AllowanceCharge>   $allowances
     * @param list<OrderResponseLine> $lines
     */
    public function __construct(
        public string $number,
        public Date $date,
        public OrderResponseType $type = OrderResponseType::Confirmation,
        public bool $isChange = false,
        public ?string $orderNumber = null,
        public ?Date $orderDate = null,
        public array $deliveryDates = [],
        public bool $deliveryDateUnknown = false,
        public ?DeliveryMode $deliveryMode = null,
        public ?string $text = null,
        public ?string $carrierNote = null,
        public ?string $legalText = null,
        public ?string $supplierProcessNumber = null,
        public ?Date $supplierProcessDate = null,
        public ?string $projectNumber = null,
        public ?Date $projectDate = null,
        public ?string $projectName = null,
        public ?string $branchNumber = null,
        public ?string $callOffOrderNumber = null,
        public ?string $collectiveOrderNumber = null,
        public ?Party $supplier = null,
        public ?string $supplierRegistrationNumber = null,
        public ?Party $buyer = null,
        public ?Party $shipTo = null,
        public ?Party $consignee = null,
        public ?string $currency = null,
        public ?string $transportMode = null,
        public ?string $deliveryTerms = null,
        public array $allowances = [],
        public array $lines = [],
    ) {
    }
}

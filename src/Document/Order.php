<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Document;

/**
 * A purchase order (ORDERS), independent of the profile it is sent in.
 *
 * It holds the fields of all supported profiles. A field the chosen profile cannot carry is left out
 * when writing; the README lists which profile carries what.
 */
final class Order
{
    /**
     * @param list<DeliveryDate>    $deliveryDates
     * @param ?string               $text                  free text for the order
     * @param ?string               $carrierNote           advice text for the carrier
     * @param ?string               $supplierProcessNumber the supplier's process/project/call-off number
     * @param ?string               $projectName           up to 60 characters
     * @param ?string               $branchNumber          ITEK 3.5 only
     * @param ?string               $callOffOrderNumber    ITEK 3.5 only
     * @param bool                  $alreadyTransmitted    ITEK 3.5 only: the order was already passed on by other means
     *                                                     (phone, fax); the receiver must not enter it twice
     * @param ?string               $alreadyTransmittedReference optional reference to that earlier transmission
     * @param ?Party                $shipTo                drop-shipment address
     * @param ?Party                $consignee             ITEK 4.2 only
     * @param ?string               $currency              ISO 4217 code
     * @param ?string               $transportMode         ITEK 3.5 only, code from the guide (e.g. '3' = road)
     * @param ?string               $deliveryTerms         ITEK 3.5 only, code from the guide (e.g. 'DDP')
     * @param list<AllowanceCharge> $allowances
     * @param list<OrderLine>       $lines
     */
    public function __construct(
        public string $number,
        public OrderType $type,
        public Date $date,
        public array $deliveryDates = [],
        public ?DeliveryMode $deliveryMode = null,
        public ?string $text = null,
        public ?string $carrierNote = null,
        public ?string $supplierProcessNumber = null,
        public ?string $projectNumber = null,
        public ?string $projectName = null,
        public ?string $branchNumber = null,
        public ?string $callOffOrderNumber = null,
        public ?string $collectiveOrderNumber = null,
        public bool $alreadyTransmitted = false,
        public ?string $alreadyTransmittedReference = null,
        public ?Party $supplier = null,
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

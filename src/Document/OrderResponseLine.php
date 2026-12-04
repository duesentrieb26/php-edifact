<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Document;

final class OrderResponseLine
{
    /**
     * @param ?string                 $quantity            confirmed quantity, decimal string
     * @param ?string                 $specification       describes the article when there is no article number
     * @param list<string>            $texts               additional text lines, up to 40 characters each
     * @param list<DeliveryDate>      $deliveryDates
     * @param bool                    $deliveryDateUnknown no delivery date can be given yet
     * @param list<Price>             $prices              at most two (net and gross)
     * @param ?string                 $orderNumber         the buyer's order number; the header's is used when unset
     * @param ?Date                   $orderDate           ITEK 3.5 only
     * @param ?string                 $orderLineNumber     the line in the buyer's order
     * @param ?string                 $netMultiplier       net multiplier with all allowances and charges included
     * @param list<AllowanceCharge>   $allowances
     * @param list<ScheduledDelivery> $schedule            partial deliveries, at most ten
     */
    public function __construct(
        public string $number,
        public ?string $quantity = null,
        public string $unit = 'PCE',
        public ?string $articleNumber = null,
        public ArticleNumberType $articleNumberType = ArticleNumberType::Manufacturer,
        public ?LineAction $action = null,
        public ?string $specification = null,
        public array $texts = [],
        public array $deliveryDates = [],
        public bool $deliveryDateUnknown = false,
        public array $prices = [],
        public ?string $orderNumber = null,
        public ?Date $orderDate = null,
        public ?string $orderLineNumber = null,
        public ?string $netMultiplier = null,
        public array $allowances = [],
        public array $schedule = [],
    ) {
    }
}

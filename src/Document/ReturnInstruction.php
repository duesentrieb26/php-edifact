<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Document;

/** Instruction for returning goods (RETINS): the manufacturer's answer to a ReturnRequest. ITEK 4.2 only. */
final class ReturnInstruction
{
    /**
     * @param ?string                     $number        the guide does not require one
     * @param ?string                     $legalText     standard text required by law
     * @param ?Party                      $supplier      the manufacturer
     * @param ?Party                      $buyer         the wholesaler
     * @param ?Party                      $pickupAddress where the goods are: an id or a full address
     * @param ?Party                      $carrier       its $additionalId is the sender's number at the carrier
     * @param ?Party                      $returnAddress where the goods are to be sent; needs name and full address
     * @param list<ReturnInstructionLine> $lines
     */
    public function __construct(
        public ?string $number,
        public Date $date,
        public ?string $text = null,
        public ?string $legalText = null,
        public ?Party $supplier = null,
        public ?Party $buyer = null,
        public ?Party $pickupAddress = null,
        public ?Party $carrier = null,
        public ?Party $returnAddress = null,
        public array $lines = [],
    ) {
    }
}

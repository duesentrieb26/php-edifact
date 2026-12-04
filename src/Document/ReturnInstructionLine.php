<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Document;

/** A line may carry a rejection, up to five actions, both (as the guide's example does) or neither. */
final class ReturnInstructionLine
{
    /**
     * @param string                            $quantity           quantity to be returned, decimal string
     * @param list<string>                      $batchNumbers
     * @param list<string>                      $serialNumbers
     * @param list<array{0: string, 1: string}> $serialNumberRanges first and last serial number of a sequence
     * @param ?string                           $specification      describes the article, up to 2 x 40 characters
     * @param ?string                           $requestNumber      number of the ReturnRequest this line answers
     * @param ?string                           $requestLineNumber  the line in that request
     * @param ?string                           $rejectionReason    up to 70 characters; needs $rejection
     * @param ?string                           $rejectionText      needs $rejection
     * @param list<ReturnAction>                $actions            at most 5
     */
    public function __construct(
        public string $number,
        public string $quantity,
        public string $unit = 'PCE',
        public ?string $articleNumber = null,
        public ArticleNumberType $articleNumberType = ArticleNumberType::Manufacturer,
        public array $batchNumbers = [],
        public array $serialNumbers = [],
        public array $serialNumberRanges = [],
        public ?string $specification = null,
        public ?string $requestNumber = null,
        public ?string $requestLineNumber = null,
        public ?Date $requestDate = null,
        public ?ReturnRejection $rejection = null,
        public ?string $rejectionReason = null,
        public ?string $rejectionText = null,
        public array $actions = [],
    ) {
    }
}

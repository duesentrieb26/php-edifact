<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Document;

/** A bank account of a remittance advice: account and holder, the bank's id, or both. */
final class BankAccount
{
    /**
     * @param ?string $accountNumber national account number or IBAN, up to 35 characters
     * @param ?string $holder        text, wrapped into 2 x 35 characters
     * @param ?string $bankId        national bank code (BLZ) or BIC, up to 11 characters
     */
    public function __construct(
        public ?string $accountNumber = null,
        public ?string $holder = null,
        public ?string $bankId = null,
    ) {
    }
}

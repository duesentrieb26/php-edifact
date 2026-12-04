<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Document;

/** One sale of a line: a quantity, and who bought it with which papers. At most two of the four numbers. */
final class Sale
{
    /**
     * @param string  $quantity              decimal string
     * @param ?Party  $customer              who bought from the wholesaler: id (its type is not transmitted), names and
     *                                       address; no contact
     * @param ?string $supplierProcessNumber the manufacturer's process, project or call-off order number
     */
    public function __construct(
        public string $quantity,
        public string $unit = 'PCE',
        public ?Party $customer = null,
        public ?Date $deliveryNoteDate = null,
        public ?Date $invoiceDate = null,
        public ?string $quoteNumber = null,
        public ?string $deliveryNoteNumber = null,
        public ?string $supplierProcessNumber = null,
        public ?string $invoiceNumber = null,
    ) {
    }
}

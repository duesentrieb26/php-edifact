# duesentrieb26/php-edifact

**English** · [Deutsch](README.de.md)

Generates and reads UN/EDIFACT messages from typed document objects. An ERP works with **one** set of documents; the industry profile a message is written in is a parameter per trading partner. When reading, the profile is detected from the message.

ITEK 3.5 and 4.2 are the EDITEC subsets of the HVAC and plumbing trade, published by ITEK.

| Message | ITEK 3.5 | ITEK 4.2 |
|---|---|---|
| ORDERS (`Order`) | write, read | write, read |
| ORDRSP (`OrderResponse`) | write, read | write, read |
| DESADV (`DespatchAdvice`) | write, read | write, read |
| INVOIC (`Invoice`) | write, read | write, read |
| RETANN (`ReturnRequest`) | – | write, read |
| RETINS (`ReturnInstruction`) | – | write, read |
| REMADV (`RemittanceAdvice`) | – | write, read |
| INVRPT (`InventoryReport`) | – | write, read |
| SLSRPT (`SalesReport`) | – | write, read |

Requirements: PHP 8.2 to 8.6 with `ext-mbstring`. No other dependencies.

## Writing an order

```php
use Duesentrieb26\PhpEdifact\Document\{Date, Order, OrderLine, OrderType, Party};
use Duesentrieb26\PhpEdifact\{Edifact, Envelope, Profile};

$order = new Order(
    number: '4711',
    type: OrderType::Stock,
    date: Date::day(new DateTimeImmutable('2026-12-01')),
    supplier: new Party('4012345100006'),
    buyer: new Party('4012345200010'),
    lines: [new OrderLine(number: '10', quantity: '5', articleNumber: '900109')],
);

$edifact = new Edifact();
$bytes = $edifact->write(
    [$order],                                   // one or more documents
    Profile::itek42(),                          // or Profile::itek35(), per trading partner
    new Envelope(sender: '4012345200003', recipient: '4012345100006', reference: '000123',
        senderQualifier: '14', recipientQualifier: '14'),
);
```

- Amounts, quantities and percentages are decimal strings with a point (`'12.50'`), never `float`. They are written with a comma; digits are neither added nor rounded.
- `null`, `''` and nothing but whitespace mean "not set" and produce no segment.
- If a document does not satisfy the profile, `write()` throws a `ValidationException`. `$e->problems` lists **all** problems at once.
- Identifiers and numbers (party id, article, document and reference numbers, feature ids and values) are not changed: too long is a problem, and so are line breaks and characters outside ISO-8859-1. The only exception is the typographic minus `−` (U+2212), which comes in with copied order numbers: it becomes `-`. Names, places and free texts are cut or wrapped to the length of the guide, a long street is spread over several components instead of being cut off, and line breaks in them become spaces. `€` and `…` are turned into `EUR` and `...` before cutting, so that a full line does not get longer on the wire than allowed.
- An interchange needs at least one document: `write([])` is a problem.
- The base article number (`ArticleNumberType::Base`, `BA`) exists only in ORDERS 4.2, the wholesaler's article number (`Buyer`, `BP`) and the product group (`ProductGroup`, `SG`) only in the sales report; everywhere else they are a problem.
- An order needs at least one line, and every line an article number, a variant article number or a specification. A party needs an id or a name, a contact needs a name. An empty `Party` object counts as not set.
- The envelope is checked too: sender, recipient (up to 35 characters each) and reference (up to 14 characters) are mandatory.
- A field the chosen profile does not know is not transmitted (see the tables below). That is not an error.

## Writing an order response

```php
use Duesentrieb26\PhpEdifact\Document\{DeliveryDate, OrderResponse, OrderResponseLine};

$response = new OrderResponse(
    number: '700202',                                  // your own order number
    date: Date::day(new DateTimeImmutable('2026-11-25')),
    orderNumber: '100.A10B-87654321-002',              // the wholesaler's order number
    orderDate: Date::day(new DateTimeImmutable('2026-11-24')),
    supplier: new Party('4012345100006'),
    buyer: new Party('4012345300017'),
    lines: [new OrderResponseLine(
        number: '100',
        quantity: '1',
        articleNumber: '900112',
        deliveryDates: [new DeliveryDate(Date::week(2026, 48))],
        orderLineNumber: '100',
    )],
);

$bytes = $edifact->write([$response], Profile::itek35(), $envelope);
```

ORDRSP in ITEK 3.5 is in production today through a fork of `edifact-generator`. In 3.5 the library therefore writes the same segment order as the fork, also where it differs from the guide (the differences are listed in the header of `Profile\Itek35\OrdrspTranslator`). Like the fork: line texts are split at a word boundary over two IMD components, and the net price comes before the gross price. Deliberately different from the fork: umlauts in line texts are kept (no `ae`), quantities and prices are not padded to a fixed number of decimals, the unit of a price is that of the line (the fork always writes `PCE`), a contact needs a name, and the message reference in the UNH counts `1`, `2`, ….

## Writing a despatch advice

```php
use Duesentrieb26\PhpEdifact\Document\{DeliveryDateKind, DespatchAdvice, DespatchLine, Measurement, Package};

$advice = new DespatchAdvice(
    number: 'LS123456789',
    date: Date::day(new DateTimeImmutable('2026-11-25')),
    deliveryDates: [new DeliveryDate(Date::day(new DateTimeImmutable('2026-11-26')), DeliveryDateKind::Fixed)],
    supplier: new Party('4012345100006'),
    buyer: new Party('4012345300017'),
    shipmentNumber: '16789', transportMode: '30', transportMeans: '31',
    packages: [
        new Package(quantity: '1', type: 'PN',                       // the shipment: one pallet
            measurements: [new Measurement('BW', '925.33', 'KGM')],
            packages: [
                new Package(quantity: '3', type: 'CT', identifier: '00343107380000001051', lines: [
                    new DespatchLine(number: '1', quantity: '3', articleNumber: '900112',
                        orderNumber: '100.A10B-87654321-002', orderLineNumber: '100',
                        deliveryNoteNumber: 'LS123456789', deliveryNoteLineNumber: '1'),
                ]),
            ]),
    ],
);

$bytes = $edifact->write([$advice], Profile::itek42(), $envelope);
```

The goods are described as a tree of packages; every despatch advice has at least one level. Without packaging details `new Package(lines: [...])` is enough. The library numbers the levels itself (`CPS+1`, `CPS+2+1`, …). It does not calculate the total count and the total weight: both belong on the top package.

DESADV in ITEK 3.5 is in production today through the fork. For lines in packages the library writes the same segment order there as the fork (checked against its output, `tests/fixtures/itek35/desadv-fork.edi`). Loose lines (`Desadv::addItem` in the fork) hang directly on a level, also next to packages: `new Package('1', 'PN', lines: [...], packages: [...])`. They have the same segment order as lines in packages. The dates that `addItem` wrote in addition in the fork (order and delivery note date, delivery date right after the quantity) are not transmitted by the library in 3.5: the guide does not know them on the line, and the ERP never used that path. Deliberately different: totals are not calculated and weights are not rounded; there is no packaging type directly on the line but a subordinate package instead; contacts hang on their party.

## Writing an invoice

```php
use Duesentrieb26\PhpEdifact\Document\{CashDiscount, Invoice, InvoiceLine, Price, PriceType, TaxLine};

$invoice = new Invoice(
    number: '700101',
    date: Date::day(new DateTimeImmutable('2026-11-19')),
    deliveryDate: Date::day(new DateTimeImmutable('2026-11-18')),
    feeReductionNote: 'Bezüglich der Entgeltminderung verweisen wir auf die Zahlungs- und Konditionsvereinbarungen.',
    supplier: new Party('4012345100006', vatId: 'DE111111111'),
    buyer: new Party('4012345500004'),
    invoicee: new Party('4012345500004', vatId: 'DE222222222'),
    currency: 'EUR',
    cashDiscounts: [new CashDiscount(Date::day(new DateTimeImmutable('2026-11-27')), '3.00')],
    netDays: '30', netDueDate: Date::day(new DateTimeImmutable('2026-12-19')),
    lines: [new InvoiceLine(
        number: '1', quantity: '1', articleNumber: '800200', specification: 'Tank Typ 200 HR Silber',
        lineAmount: '590.00',
        prices: [new Price('590.00', PriceType::Net), new Price('590.00')],
        orderNumber: '70060606', orderLineNumber: '1000',
        deliveryNoteNumber: '700707', deliveryNoteLineNumber: '1',
        netMultiplier: '1.0000', discountAmount: '0.00',
    )],
    lineTotal: '590.00', goodsValue: '590.00', taxableAmount: '590.00', payableAmount: '702.10',
    taxes: [new TaxLine('19.00', '112.10', '590.00')],
);

$bytes = $edifact->write([$invoice], Profile::itek35(), $envelope);
```

The library calculates nothing: line amounts, totals and taxes are supplied by the ERP as they are printed on the invoice. For a cancellation (`InvoiceFunction::Cancellation`) the cancelled invoice is mandatory in `referencedInvoiceNumber`.

When reading: a multiplier is an ALC group with `PCD+1`; a discount with the code `SF` and `PCD+3` (as the fork writes it) stays a discount. References that only follow the contact (`RFF+VA`/`RFF+FC` from the fork's `setVatNumber`/`setCustomerVatNumber`) are assigned to no party and skipped. Several net payment terms in one invoice make the message unreadable instead of silently losing one.

INVOIC in ITEK 3.5 is in production today through the fork. The library writes the same segments in the same order there; this is checked against real invoices (one of them anonymised as `tests/fixtures/itek35/invoic-outbound.edi`), which are read and written back identically. That includes `BGM+380::89`, the text reference as `HAE:89`, the party order SU, WS, AB, ST, IV with `RFF+VA`/`RFF+FC` on the respective party, and the multiplier `ALC+A++++SF` / `PCD+1` / `MOA+8` at the end of the line.

## Writing a return request

```php
use Duesentrieb26\PhpEdifact\Document\{ProductDateKind, ReturnRequest, ReturnRequestLine};

$request = new ReturnRequest(
    number: 'RA-2026-0815',
    date: Date::day(new DateTimeImmutable('2026-12-01')),
    supplier: new Party('4012345100006'),               // manufacturer
    buyer: new Party('4012345300017'),                  // wholesaler
    pickupAddress: new Party(names: ['Baustelle Nord'], street: 'Weg 1', city: 'Hof', postcode: '95028', country: 'DE'),
    lines: [new ReturnRequestLine(
        number: '1',
        quantity: '2',
        articleNumber: '900112',
        serialNumbers: ['S1'], serialNumberRanges: [['S10', 'S19']],     // single numbers and a range from/to
        productDate: Date::year(2024), productDateKind: ProductDateKind::ConstructionYear,
        reason: '13I', reasonText: 'Transportschaden',
        deliveryNoteNumber: 'LS123456789', deliveryNoteLineNumber: '3',
    )],
);

$bytes = $edifact->write([$request], Profile::itek42(), $envelope);
```

RETANN exists only in ITEK 4.2 (EDIFACT D.07B). With it the wholesaler asks the manufacturer whether goods may be returned.

- Mandatory are the number, manufacturer and wholesaler each with an id, at least one line, and per line a numeric line number, an article number, a quantity and a reason for the return.
- The pickup address (`pickupAddress`) is either an id (a warehouse of the wholesaler) or a complete address (a construction site, for example). If the goods are at the wholesaler's own premises, it is left out.
- The reason for the return is the code from the guide (`12I` quality, `13I` transport damage, `17I` ordered by mistake, …; the list is at `ReturnRequestLine::$reason`). It is a string, not an enum, because the guide's list contradicts itself; reading returns what the partner sent.
- At most 45 batch and serial numbers go on a line. Delivery note and invoice can each be given with number, line and date; a line or a date without a number is a problem.

## Writing a return instruction

```php
use Duesentrieb26\PhpEdifact\Document\{ReturnAction, ReturnActionKind, ReturnInstruction, ReturnInstructionLine, ReturnRejection};

$instruction = new ReturnInstruction(
    number: 'RI-2026-0042',
    date: Date::day(new DateTimeImmutable('2026-12-02')),
    supplier: new Party('4012345100006'),
    buyer: new Party('4012345300017'),
    carrier: new Party('4012345000009', additionalId: 'K77'),          // your own customer number at the carrier
    lines: [
        new ReturnInstructionLine(
            number: '1', quantity: '2', articleNumber: '900112',
            requestNumber: 'RA-2026-0815', requestLineNumber: '1', requestDate: Date::day(new DateTimeImmutable('2026-12-01')),
            actions: [new ReturnAction(ReturnActionKind::PickupBySupplier, pickupDate: Date::day(new DateTimeImmutable('2026-12-10')))],
        ),
        new ReturnInstructionLine(
            number: '2', quantity: '1', articleNumber: '900113',
            requestNumber: 'RA-2026-0815', requestLineNumber: '2', requestDate: Date::day(new DateTimeImmutable('2026-12-01')),
            rejection: ReturnRejection::Excluded, rejectionReason: 'Sonderanfertigung',
        ),
    ],
);

$bytes = $edifact->write([$instruction], Profile::itek42(), $envelope);
```

RETINS exists only in ITEK 4.2 (EDIFACT D.07B). With it the manufacturer answers a return request line by line.

- Mandatory are manufacturer and wholesaler each with an id, at least one line, and per line the line number, article number, quantity and the reference to the request (`requestNumber`, `requestLineNumber`, `requestDate`). The document number is optional according to the guide.
- A line carries a rejection (`Rejected`, `Excluded`), up to five actions (`ReturnByWholesaler`, `DisposeByWholesaler`, `PickupBySupplier`, `FieldServiceContact`) or both. A rejection reason or text without a rejection is a problem.
- Per action at most two of the three dates go: pickup date, return delivery from and return delivery until.
- The return address (`returnAddress`) needs a name and a full address; for the pickup address the same applies as in the return request.
- The library does not derive the instruction from a request; the ERP builds it itself.
- The guide's example for the date of the request, `DTM+171:311220000000:203`, is not a date in format 203 (`YYYYMMDDHHMM`, as the guide's text says too) but day-month-year. The library writes what the text says; a message with a date like the one in the example is unreadable (`error`), because day and month cannot be told apart reliably.

## Writing a remittance advice

```php
use Duesentrieb26\PhpEdifact\Document\{AdjustmentReferenceType, BankAccount, PaymentMeans, RemittanceAdvice, RemittanceDocumentType, RemittanceLine};

$advice = new RemittanceAdvice(
    number: 'ZA-2026-0311',
    date: Date::day(new DateTimeImmutable('2026-12-04')),
    periodFrom: Date::day(new DateTimeImmutable('2026-11-01')),
    periodTo: Date::day(new DateTimeImmutable('2026-11-30')),
    payeeBank: new BankAccount('DE02500105170137075030', 'Muster Armaturen GmbH', 'INGDDEFFXXX'),
    paymentMeans: PaymentMeans::BankTransfer,
    payee: new Party('4012345100006'),
    payer: new Party('4012345300017'),
    currency: 'EUR',
    totalAmount: '1930.42',
    lines: [
        new RemittanceLine(
            RemittanceDocumentType::Invoice, 'RE-2026-1001', Date::day(new DateTimeImmutable('2026-11-05')),
            invoiceAmount: '1000.00', cashDiscount: '20.00', remittedAmount: '980.00',
        ),
        new RemittanceLine(
            RemittanceDocumentType::Invoice, 'RE-2026-1002',
            invoiceAmount: '1000.00', remittedAmount: '950.42',
            adjustmentReason: '9',                                      // invoice error
            adjustedAmount: '950.42',
            adjustmentReferenceType: AdjustmentReferenceType::Order, adjustmentReferenceNumber: 'B-4711',
            adjustmentTexts: ['Position 3 wurde zum alten Preis berechnet'],
        ),
    ],
);

$bytes = $edifact->write([$advice], Profile::itek42(), $envelope);
```

REMADV exists only in ITEK 4.2 (EDIFACT D.96B). With it the wholesaler or the central settlement agent tells the supplier which documents a payment settles.

- Mandatory are the date, the settlement period (`periodFrom` and `periodTo`, both to the day), currency and total amount, and per document its type, its number and at least one of the four amounts. The advice number is optional according to the guide. `function` is `Original`, `Cancellation` or `Copy`, as for the invoice.
- The period goes on the wire as `DTM+263:2026110120261130:711`, without a hyphen, as UN/EDIFACT defines code 711.
- Of a party (`payee`, `payer`, `buyer`, `supplier`) only the id and the contact are transmitted; the guide knows no name and no address here. A party without an id is a problem. `buyer`, `supplier` and the commission (`commission`) exist only in central settlement.
- A bank (`payerBank`, `payeeBank`) needs account and holder, only the bank id (bank code or BIC), or both.
- The document number is transmitted unchanged and never cut; more than 35 characters are a problem.
- At most one adjustment goes per document. Its reason (`adjustmentReason`) is the guide's code, e.g. `16E` cash discount, `9` invoice error, `ZZZ` mutually agreed; the adjusted amount, the reference and up to ten texts require it.
- The library calculates nothing: neither the total amount from the documents nor the remitted amount from the invoice amount and the deductions.
- When reading, the period is also accepted with a hyphen and as a single day (`DTM+263:…:102`, as in the guide's example); period, currency and total amount may be missing and are then `null`.

## Writing an inventory report

```php
use Duesentrieb26\PhpEdifact\Document\{InventoryArticleKind, InventoryLine, InventoryOrder, InventoryQuantity, InventoryQuantityKind, InventoryReport};

$day = static fn (string $date): Date => Date::day(new DateTimeImmutable($date));

$report = new InventoryReport(
    number: 'LB-2026-049',
    date: $day('2026-12-04'),
    buyer: new Party('4012345300017'),                  // wholesaler
    supplier: new Party('4012345100006'),               // manufacturer
    lines: [
        new InventoryLine(
            number: '1', articleKind: InventoryArticleKind::Stock, articleNumber: '900112',
            buyerArticleNumber: 'GH-77', storageLocation: 'L01',
            quantities: [
                new InventoryQuantity(InventoryQuantityKind::Stock, '120'),
                new InventoryQuantity(InventoryQuantityKind::MinimumStock, '50'),
                new InventoryQuantity(InventoryQuantityKind::MaximumStock, '200'),
                new InventoryQuantity(InventoryQuantityKind::OpenOrders, '40', orders: [
                    new InventoryOrder('B-4711', '3', $day('2026-11-20')),
                ]),
                new InventoryQuantity(InventoryQuantityKind::Sold, '35', periodFrom: $day('2026-11-01'), periodTo: $day('2026-11-30')),
            ],
        ),
    ],
);

$bytes = $edifact->write([$report], Profile::itek42(), $envelope);
```

INVRPT exists only in ITEK 4.2 (EDIFACT D.96B). With it the wholesaler reports stock and movements per article to the manufacturer (`type`: `Report`, `StockOnly`); with `SupplierReport` the report goes from the manufacturer to the wholesaler.

- Mandatory are number, date, wholesaler (`buyer`) and manufacturer (`supplier`) each with an id, and per line the line number, the article kind (`Project`, `Commission`, `Stock`) and the article number. The consignee (`consignee`) needs an id, a name and a full address. Lines and quantities themselves are optional according to the guide.
- Storage location (`storageLocation`), storage bin (`storageBin`) and `gtin` require the wholesaler's article number (`buyerArticleNumber`). A reference to a project or an order (`referenceNumber`) needs its line (`referenceLineNumber`).
- Every quantity has a kind. The kind decides which details the quantity carries; details that do not fit the kind are a problem:

| Quantity kind | Details |
|---|---|
| `Backlog`, `Stock`, `Reserved`, `MonthlyDemand`, `ReturnToSupplier`, `MinimumStock`, `MaximumStock` | none |
| `OpenOrders` | `orders`: up to ten orders (number, line, date) |
| `GoodsReceived`, `Sold` | reporting period: `periodFrom`, `periodTo` or both |
| `PlannedTransferOut`, `PlannedTransferIn`, `TransferOut`, `TransferIn` | `direction`, one to five `locations` (id and name), `movementDate`; all mandatory |

- The library does not derive the direction of a stock transfer (`InventoryDirection::Out`/`In`) from the quantity kind. The id of a storage location is a GLN or, with `PartyIdType::Bilateral`, an agreed number.
- Quantities go on the wire in the order of the list; at most 999 per line and group of the table.
- The guide demands: when the VMI flag of an article is switched off, the article is to be sent once more with minimum and maximum stock 0. That is the ERP's job, not the library's.
- When reading, a quantity of an unknown kind is skipped together with the segments that follow it. Details that do not fit the kind (a storage location after a stock quantity, say) stay on the quantity.

## Writing a sales report

```php
use Duesentrieb26\PhpEdifact\Document\{Sale, SalesLine, SalesLocation, SalesReport};

$report = new SalesReport(
    number: 'VB-2026-11',
    date: $day('2026-12-04'),
    name: 'Verkäufe November 2026',
    periodFrom: $day('2026-11-01'),
    periodTo: $day('2026-11-30'),
    supplier: new Party('4012345100006'),               // manufacturer
    buyer: new Party('4012345300017'),                  // wholesaler
    locations: [
        new SalesLocation(id: '4012345300024', name: 'Niederlassung Süd', lines: [
            new SalesLine(
                number: '1', articleNumber: '900112', buyerArticleNumber: 'GH-77',
                revenue: '1234.50', salesVolume: '7',
                sales: [
                    new Sale('5', customer: new Party('K-1001', names: ['Bad und Heizung GmbH'], city: 'Hof'),
                        deliveryNoteDate: $day('2026-11-17'), deliveryNoteNumber: 'LS-8812', invoiceNumber: 'R-4711'),
                    new Sale('2', deliveryNoteNumber: 'LS-8840'),
                ],
            ),
        ]),
    ],
    totalRevenue: '1234.50',
    totalSalesVolume: '7',
);

$bytes = $edifact->write([$report], Profile::itek42(), $envelope);
```

SLSRPT exists only in ITEK 4.2 (EDIFACT D.07B). With it the wholesaler reports to the manufacturer what it sold per sales location and article (`type`: `Report`, for article sets `ArticleSets`; `function`: `Original`, `Addition`, `Replacement`).

- Mandatory are number, date, name (`name`), manufacturer (`supplier`) and wholesaler (`buyer`) each with an id, per sales location its id, and per line the line number and the article number. The reporting period (`periodFrom`, `periodTo`) is optional.
- Lines always sit in a sales location (`SalesLocation`). Its id is a GLN or, with `PartyIdType::Bilateral`, an agreed number; according to the guide the sales location corresponds to the wholesaler.
- The article number of a line may here also be the wholesaler's (`ArticleNumberType::Buyer`) or a product group (`ProductGroup`). In addition there are `buyerArticleNumber`, `gtin`, `batchNumbers`, `serialNumbers` and the product group of the line (`productGroup`).
- A sale (`Sale`) carries quantity and unit, the customer (`customer`), delivery note and invoice date and at most two of the four numbers `quoteNumber`, `deliveryNoteNumber`, `supplierProcessNumber`, `invoiceNumber`. At most 999 sales are allowed per line; if an article has more, the ERP splits it over several lines.
- Of the customer, the id, name and address go on the wire. The guide does not transmit the kind of the id (`idType`): read back, it counts as a GLN. A contact on the customer is a problem.
- The library does not calculate revenue (`revenue`, `totalRevenue`) and sales volume (`salesVolume`, `totalSalesVolume`) from the sales; it transmits what the document says.
- When reading, lines that no sales location precedes go into a sales location without an id; none is lost. A quantity that is not a sale is skipped together with the segments that follow it.
- A large report needs memory: writing takes about 9 MB per 1000 sales with customer, date and number (measured: 186 MB for 20,000). With PHP's default of 128 MB the limit is at about 13,000 sales; above that, raise `memory_limit` or split the report into several.

## Reading a file

```php
$interchange = $edifact->read($bytes);

$interchange->envelope->sender;                 // what the UNB says
foreach ($interchange->messages as $message) {
    if ($message->error !== null) {
        // This message could not be read; the others of the file are there nevertheless.
        error_log($message->error->getMessage());
        continue;
    }
    $message->document;                         // e.g. Order, ReturnRequest, RemittanceAdvice, InventoryReport, SalesReport
    $message->profile;                          // 'ITEK35' | 'ITEK42'
    $message->segments;                         // raw segments, for logging and looking things up
}
```

- Reading is lenient: segments the guide does not know are skipped, and so is a price with an unknown qualifier. They are still in `$message->segments`.
- The article number types `BP` and `SG` of the sales report are read by every message type (`ArticleNumberType::Buyer`, `ProductGroup`); only writing rejects them outside the sales report.
- Nothing is guessed: an unknown order type, an unknown article number type, a line without a quantity (except in the inventory report and the sales report, where quantities and sales are optional), a number like `1.234,56` or an invalid date make the message unreadable (`error`). A `0` is a value, not a missing one: a party id `0` or a payment term of `0` days is kept. A party id with an unknown agency code is read as `Bilateral`, not as a GLN.
- A single unreadable message comes back with `document = null` and `error` set. Only if the file as a whole is broken (no UNB/UNZ, two interchanges in one text) does `read()` throw a `SyntaxException`.
- A wrong counter in `UNT` (segments) or `UNZ` (messages), or a reference there that does not match `UNH` or `UNB`, does not abort reading, because `UNH`/`UNT` delimit the messages unambiguously; partners have sent real orders with `UNT+0` and `UNZ+0`. Both are noted in `$interchange->warnings` (empty otherwise); whoever wants to detect lost segments or messages evaluates that.
- If the association assigned code in the UNH is missing or unknown, a fallback profile applies: `$edifact->read($bytes, Profile::itek35())`. `$message->profile` always holds the code from the message, so in that case `''` or the unknown code.
- The registration number (`RFF+XA`) is read as `supplierRegistrationNumber` only after the supplier (`NAD+SU`); after any other party it is skipped. A cash discount rate is read as `PCD+12` and as `PCD+22` (the 4.2 guide says `22` in its text and `12` in its example).
- A space as the release character in the `UNA` means "no release character".
- Numbers are accepted with a comma or a point as the decimal mark, whatever the UNA says (partners send both); in the documents it is always a point.
- A long line text that was wrapped over several IMD segments when it was written comes back as several entries in `texts`. The two text parts of an IMD are joined with a space if the first is shorter than 35 characters (split at a word boundary), otherwise directly (split by position).

## Character set and envelope

- Partners send ISO-8859-1 and UTF-8, both declared as `UNOC`. The reader detects the encoding from the bytes; `$interchange->envelope->charset` says which it was.
- Writing produces ISO-8859-1. For partners who expect UTF-8: `new Envelope(..., charset: 'UTF-8')`.
- Characters that do not exist in ISO-8859-1 are replaced: `€` → `EUR`, typographic dashes and quotation marks → ASCII, everything else → `?`. In names and free texts `€` and `…` are replaced for UTF-8 too, because the envelope declares `UNOC` in any case.
- `Envelope::$createdAt` is "now" when writing if nothing is given. `test: true` sets the test indicator in the UNB.
- Messages are numbered `1`, `2`, … in the UNH.

## Dates

```php
Date::day(new DateTimeImmutable('2026-12-01'));          // DTM format 102
Date::minute(new DateTimeImmutable('2026-12-01 08:30')); // 203
Date::week(2026, 49);                                    // 616, delivery week
Date::year(2024);                                        // 602, year of construction or calibration
```

Every message type writes a date only in the formats its guide lists at that place; anything else is a problem. For return request, return instruction, remittance advice, inventory report and sales report: the document date, the reporting period, the movement date, the date of an order in the inventory report and that of a document in the remittance advice are a day (`Date::day`). A day or a minute (`Date::minute`) go for the dates of delivery note, invoice and return request and for pickup and return delivery. The product date of the return request is a day or a year.

For order, order response, despatch advice and invoice:

| Date | ITEK 3.5 | ITEK 4.2 |
|---|---|---|
| Order: document date | day, week, minute | day |
| Order: delivery dates (header and line) | day, week, minute | day, week, minute |
| Order response: document date | day, week, minute | day |
| Order response: delivery dates | day, week, minute | day, week, minute |
| Order response: date of a partial delivery | day, week, minute | day, week |
| Order response: date of order, process, project | day, week, minute (order date of the line) | day |
| Despatch advice: document date | day, minute | day |
| Despatch advice: delivery dates | day, minute | day |
| Despatch advice: date of order and delivery note | (not transmitted) | day |
| Despatch advice: backorder date | day, week | day, week |
| Invoice: every date | day | day |

In these four message types every one of the four formats is read at every place. A document that was read and whose partner sent a format outside the guide can therefore not be written back unchanged.

The 3.5 guide lists the formats for order and order response per segment, not per kind of date; that is why a week is allowed there for the document date too. Two places are unknown to the 3.5 guide: the order date on the line of the order response and the delivery date on the line of the despatch advice. The formats of the header apply to them.

## Adding a message type

1. Create a document class under `src/Document/` (a plain class with public typed properties).
2. Write one translator per profile that implements `MessageTranslator`: `toSegments()` in the order of the guide, `fromSegments()` for the way back. Shared segments (NAD, CTA/COM, DTM, RFF, FTX, IMD, PIA, ALC) come from `Profile\Itek\Segments`.
3. Register it in `Profile::itek35()` or `Profile::itek42()`.

The EDIFACT version belongs to the translator (`version()`), not to the profile: RETANN 4.2 uses D.07B, for example.

Without changing the library, from the ERP for instance:

```php
$profile = Profile::itek42()->with(new MyPricatTranslator());
$edifact = new Edifact([Profile::itek35(), $profile]);
```

## Registering your own profile

```php
$profile = new Profile('MYSUB1', [new MyOrdersTranslator()], aliases: ['MYSUB0']);
$edifact = new Edifact([Profile::itek35(), Profile::itek42(), $profile]);

$edifact->write([$order], $profile, $envelope);   // UNH+1+ORDERS:D:96B:UN:MYSUB1
$edifact->read($bytes);                           // recognises MYSUB1 and MYSUB0
```

## `Order`: which profile transmits what

| Field | ITEK 3.5 | ITEK 4.2 |
|---|---|---|
| `number`, `type` | `BGM` | `BGM`; additionally `SupplierInitiated`, `ExceptionPickup`, `QuickPick`, `SpecialDropShipment` |
| `date` | `DTM+4` | `DTM+137` |
| `deliveryDates` | the first with `Requested`/`Fixed` | at most 2, also `Earliest`/`Latest` |
| `deliveryMode` | `IMD+++EL::89` | `IMD+++EL` |
| `text`, `carrierNote` | `FTX+ORI`, `FTX+DIN` (5 × 70 characters) | same |
| `supplierProcessNumber`, `projectNumber`, `projectName`, `collectiveOrderNumber` | `RFF+ACE`, `AEP`, `AFO`/`AFP`, `ACD` | same |
| `branchNumber`, `callOffOrderNumber` | `RFF+AAS`, `RFF+CO` | not transmitted |
| `alreadyTransmitted`, `alreadyTransmittedReference` | `RFF+ZZZ` ("process already transmitted": do not create it twice) | not transmitted |
| `supplier`, `buyer`, `shipTo` | `NAD+SU`, `WS`, `ST` | same. `buyer` or `consignee` is mandatory; `supplier` and `buyer` need an id; `shipTo` is mandatory for a drop shipment order and needs a name and a full address |
| `consignee` | not transmitted | `NAD+DP`, needs an id, a name and a full address |
| `Contact::$web` | `COM+…:AH` | not transmitted |
| `currency` | `CUX` | `CUX`, mandatory as soon as prices are transmitted |
| `transportMode`, `deliveryTerms` | `TDT`, `TOD` | not transmitted |
| `allowances` | at most 2 | at most 2 |
| Line: `number` | up to 6 characters | 1 to 6 digits |
| Line: `articleNumber` | `MF`, `EN` | `MF`, `EN`, `BA` |
| Line: `variantArticleNumber` | `PIA+1+…:GA::89` | `PIA+1+…:GA` |
| Line: `specification`, `texts`, `generatedText`, `features` | `IMD` with `::89`; at most 79 features | `IMD` without `89`; at most 79 features |
| Line: `deliveryDates` | the first with `Requested`/`Fixed` | at most 2 |
| Line: `price` | `PRI` | same |
| Line: `supplierLineNumber` | `RFF+LI` | `RFF+LI` |
| Line: `callOffOrderNumber` | `RFF+CO` | not transmitted |
| Line: `quoteNumber`, `supplierProcessNumber`/`-Line` | not transmitted | `RFF+AAG`, `RFF+ACE`; together with `LI` at most 2 |
| Line: `allowances` | at most 2 | at most 2 |

Not mapped and skipped when reading: `LOC` (destination railway station) from ITEK 3.5.

## `OrderResponse`: which profile transmits what

| Field | ITEK 3.5 | ITEK 4.2 |
|---|---|---|
| `number`, `type`, `isChange` | `BGM+231+…[+4]` | same |
| `date` | `DTM+4` (the guide calls it "order date"; the ERP sends the date of the confirmation there today, and so does the library) | `DTM+137` |
| `orderNumber` | `RFF+VN` | `RFF+ON` |
| `orderDate` | not transmitted (only per line) | `DTM+171` after `RFF+ON`, mandatory when `orderNumber` is set |
| `deliveryDates` (header) | the first (`2`, `17`, `133`) | not transmitted |
| `deliveryDateUnknown` (header) | `DTM+999` after the document date | not transmitted |
| `deliveryMode` | `IMD+++VL::89` | `IMD+++VL` |
| `text`, `carrierNote` | `FTX+ORI`, `FTX+DIN` | same |
| `legalText` | not transmitted | `FTX+OSI` |
| `supplierProcessNumber`, `projectNumber`, `projectName` | `RFF+ACE`, `AEP`, `AFO`/`AFP` | same |
| `supplierProcessDate`, `projectDate` | not transmitted | `DTM+171` after the respective `RFF` |
| `branchNumber`, `callOffOrderNumber`, `collectiveOrderNumber` | `RFF+AAS`, `CO`, `ACD` | not transmitted |
| `supplier`, `buyer`, `shipTo` | `NAD+SU`, `WS`, `ST` | same |
| `supplierRegistrationNumber` | `RFF+XA` after `NAD+SU` | same |
| `consignee` | not transmitted | `NAD+DP` |
| `currency` | `CUX` | `CUX` |
| `transportMode`, `deliveryTerms` | `TDT`, `TOD` | not transmitted |
| `allowances` | ALC with PCD/MOA | at most 2 |
| Line: `number`, `action`, `articleNumber` | `LIN`; article number or specification | `LIN`; number 1 to 6 digits, article number mandatory |
| Line: `specification`, `texts` | `IMD+++SP:::`, `IMD+++ZU:::` (without `89`, like the fork) | same |
| Line: `quantity`, `unit` | `QTY+12` | same |
| Line: `deliveryDates` | up to 2 (`2`, `17`, `133`) | at most 3, also `63`/`64` |
| Line: `deliveryDateUnknown` | `DTM+999` | `DTM+999` |
| Line: `prices` | `PRI`, at most 2 | same |
| Line: `orderNumber`, `orderLineNumber` | `RFF+VN`, `RFF+LI`; without a value on the line the number from the header applies | `RFF+ON:<number>:<line>`, mandatory; without a value on the line the number from the header applies |
| Line: `orderDate` | `DTM+4` after `RFF+VN` | not transmitted |
| Line: `netMultiplier` | `ALC+A++++SF`, `PCD+1` | same |
| Line: `allowances` | ALC with PCD/MOA, `code` and `description` free | same, at most 98 |
| Line: `schedule` (partial deliveries) | `SCC+22`, each `QTY+11` + `DTM` (`2` or `133`), at most 10 | same |

An `AllowanceCharge` without a `code` is written as `RAA` (percentage) or `FI` (amount). For other codes, such as `DL` or `ZZZ` with a `description`, give the code.

Not mapped: the description on a multiplier (`ALC+A++++SF:::Text`) and the mandatory fields of the parties for ORDRSP 4.2 (they follow with the acceptance test against the ITEK validator).

## `DespatchAdvice`: which profile transmits what

| Field | ITEK 3.5 | ITEK 4.2 |
|---|---|---|
| `number`, `type` | `BGM+351+…` | same |
| `date` | `DTM+137` | `DTM+137` |
| `deliveryDates` | `Despatch` as `DTM+11`, plus `17`, `63`, `64` | `Despatch` as `DTM+133`, plus `17`, `63`, `64`; at least 1, at most 3 |
| `supplier`, `buyer` | `NAD+SU`, `NAD+WS` | same, both mandatory |
| `shipTo`, `carrier` | `NAD+ST`, `NAD+CA` | same |
| `consignee` | not transmitted | `NAD+DP` |
| `supplierRegistrationNumber`, `Party::$additionalId` | `RFF+XA`, `RFF+API` after the `NAD` | same |
| `deliveryTerms` | `TOD` | not transmitted |
| `shipmentNumber`, `transportMode`, `transportMeans` | `TDT+13+…` | same; mode and means mandatory |
| `Package`: `quantity`, `type`, `returnable` | `PAC+<n>++<type>[++:3]` | same; the type is mandatory |
| `Package`: `measurements` | `MEA+AAE+…`, at most 5 | same |
| `Package`: `identifier` | `PCI+33E` + `GIN+BJ` (SSCC) or `PCI+12` + `GIN+ML` | same |
| Line: `number`, `articleNumber` | `LIN`; article number or specification | `LIN`; number 1 to 6 digits, article number mandatory |
| Line: `batchNumbers`, `serialNumbers` | `PIA+1+…:NB::89`, `…:SN::89`, five per segment | `PIA` without `89` |
| Line: `specification`, `texts` | `IMD+++SP:::`, `IMD+++ZU:::` | same |
| Line: `quantity`, `unit` | `QTY+12` | same |
| Line: `orderNumber`, `orderLineNumber` | `RFF+VN`, `RFF+LI` | `RFF+ON:<number>:<line>`, mandatory |
| Line: `orderDate` | not transmitted | `DTM+171` after `RFF+ON` |
| Line: `deliveryNoteNumber`, `deliveryNoteLineNumber` | `RFF+AAJ`, `RFF+FI` | `RFF+AAJ:<number>:<line>` |
| Line: `deliveryNoteDate` | not transmitted | `DTM+171` after `RFF+AAJ` |
| Line: `deliveryDate` | `DTM+2` | not transmitted |
| Line: `variance` | `QVR+<quantity>:21+<reason>`, `DTM+58E` | `QVR+<quantity>:12+<reason>`, `DTM+58E` |

Not mapped: driver, licence plate and carrier in the `TDT` (ITEK 3.5), the carrier's despatch advice number (`RFF+AAK`/`AAY`), the branch number on the line (`RFF+AAS`), serial number ranges (`PIA` with `SNe`/`SNl`), several order references or several quantity variances on one line, a second identifier per package.

## `Invoice`: which profile transmits what

| Field | ITEK 3.5 | ITEK 4.2 |
|---|---|---|
| `number`, `type`, `function` | `BGM+380::89+…+9` | `BGM+380+…+9`; the type `Bonus` exists only in 3.5 |
| `date`, `deliveryDate` | `DTM+3`, `DTM+35` | same; `deliveryDate` mandatory |
| `messageDate` | not transmitted | `DTM+137` |
| `feeReductionNote`, `taxExemptionNote`, `legalText` | `FTX+OSI++HAE:89`, `…ROU:89`, `FTX+OSI` | `FTX+OSI++HAE`, `…ROU`, `FTX+OSI` |
| `text` | `FTX+INV` | `FTX+INV` |
| `referencedInvoiceNumber`, `referencedInvoiceDate` | `RFF+AFL`, `DTM+3` | same |
| `supplier`, `buyer`, `centralPayer`, `shipTo`, `invoicee`, `despatchFrom` | `NAD+SU`, `WS`, `AB`, `ST`, `IV`, `PW` | `NAD+SU`, `IV`, `WS`, `AB`, `ST`, `PW`; supplier (with VAT id or tax number) and invoicee mandatory |
| `Party::$vatId`, `Party::$taxNumber`, `supplierRegistrationNumber` | `RFF+VA`, `RFF+FC`, `RFF+XA` after the `NAD` | same |
| `currency` | `CUX` | `CUX`, mandatory |
| `valueDate` | `PAT+3`, `DTM+12` | same |
| `cashDiscounts` | `PAT+22++5[:::days]`, `DTM+343`, `PCD+12` | same |
| `netDays`, `netDueDate` | `PAT+ZZZ++5:::days`, `DTM+13` | same |
| Line: `number`, `notBonusEligible`, `articleNumber`, `gtin` | `LIN+…+5+…`; `PIA+1+…:EN` sits at the end of the line, as in the fork | `LIN`, `PIA` right after it; number 1 to 6 digits |
| Line: `specification`, `texts` | `IMD+++SP:::`, `IMD+++ZU:::` | same; `specification` mandatory |
| Line: `quantity`, `unit`, `deliveryDate` | `QTY+12`, `DTM+35` | same; without a date on the line the invoice's applies |
| Line: `note` | `FTX+INV` | `FTX+INV` |
| Line: `lineAmount` | not transmitted | `MOA+203`, mandatory |
| Line: `noCashDiscount` | not transmitted | `PAT+NSF` |
| Line: `prices` | `PRI`, net before gross, at most 2 | `PRI`, 1 to 2 |
| Line: `orderNumber`, `orderLineNumber`, `orderDate` | `RFF+VN`, `RFF+LI`, `DTM+4` | `RFF+ON:<number>:<line>`, `DTM+171` |
| Line: `deliveryNoteNumber`, `deliveryNoteLineNumber`, `deliveryNoteDate` | `RFF+AAJ`, `RFF+FI`, `DTM+2` | `RFF+AAJ:<number>:<line>`, `DTM+171` |
| Line: `taxRate`, `taxCategory`, `taxAmount` | not transmitted | `TAX+7+VAT+++:::…+S`, `MOA+124` |
| Line: `allowances` | ALC with PCD/MOA | same, at most 30 |
| Line: `netMultiplier`, `discountAmount` | `ALC+A++++SF` (above 1: `ALC+C`), `PCD+1`, `MOA+8` | `ALC+J++++SF`, `PCD+1`; `discountAmount` not transmitted |
| `lineTotal`, `goodsValue`, `payableAmount` | `MOA+79`, `MOA+56`, `MOA+9` | same; `payableAmount` mandatory |
| `taxableAmount` | `MOA+125`, mandatory | `MOA+125`, mandatory; additionally per tax rate in the tax line (with several rates, give it there per rate) |
| `taxAmount` | not transmitted | `MOA+124` in the totals: the VAT of the whole invoice. The guide does not demand it, the validator of the GC group does |
| `cashDiscountableAmount` | not transmitted | `MOA+109`: the amount the cash discount is taken from. The guide does not demand it, the validator of GSH does as soon as `cashDiscounts` is set |
| `taxes` | `TAX+7+VAT+++:::…`, `MOA+150` | `TAX…+S`, `MOA+125`, `MOA+124`; at least one, plus a `TAX` per rate in the header |
| `charges` | `ALC+C++++DL`, `MOA+8` | same |

Not mapped: receivables account (`RFF+AP`), branch number, construction site and delivery recipient (`NAD+BP`, `WE`, `DP`), country of origin (`ALI`), customs tariff number (`GIN+SC`), the reverse charge note on the line (`FTX+TXD`), further line references (`AAY`, `ACE`, `ACD`, `ADA`), the basis of an allowance or charge (`MOA+25`), the amount eligible for bonus (`MOA+12`).

## Versioning

The library follows [Semantic Versioning](https://semver.org). A release is a git tag such as `1.0.0`; [CHANGELOG.md](CHANGELOG.md) lists what changed.

- The public API is the classes directly in `Duesentrieb26\PhpEdifact` (`Edifact`, `Envelope`, `Interchange`, `Message`, `MessageTranslator`, `Problems`, `Profile`), everything under `Document\` and `Exception\`, and `Syntax\Segment`. An incompatible change to it is a major release.
- Everything under `Profile\Itek\`, `Profile\Itek35\` and `Profile\Itek42\` and the rest of `Syntax\` is internal and may change in any release.
- What a profile writes and what it rejects follows its guide. A correction of that, also a stricter check, is a minor release and stands under "Changed" in the changelog. So are new message types, fields and profiles.
- The wording of problems and of error messages is not part of the API.

## Development

```bash
composer install
composer test          # with the local PHP
composer test:memory   # the one test that needs about 420 MB
bin/test-matrix        # on PHP 8.2 to 8.6, needs Docker
```

One test writes the largest sales report (200,000 sales locations, 200,000 lines). It needs about 420 MB, raises `memory_limit` to 1 GB for that and therefore runs neither with the suite nor in `bin/test-matrix`, only with `composer test:memory`.

The guides are published by ITEK ([itek.de](https://www.itek.de), EDITEC), in German and in English; they are not part of this repository. The comments in the code refer to the German editions under `docs/specs/itek-3.5/` and `docs/specs/itek-4.2/`; that is where to put them locally. Real messages from trading partners belong in `docs/specs/beispiele/`. The folder `docs/specs/` is not checked in: the guides belong to ITEK, and the messages contain personal data. For tests they are anonymised and copied to `tests/fixtures/`.

## License

MIT, see [LICENSE](LICENSE).

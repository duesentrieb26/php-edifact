# duesentrieb26/php-edifact

[English](README.md) · **Deutsch**

Erzeugt und liest UN/EDIFACT-Nachrichten aus typisierten Belegobjekten. Das ERP arbeitet mit **einem** Satz Belege; in welchem Branchenprofil eine Nachricht geschrieben wird, ist ein Parameter je Handelspartner. Beim Einlesen wird das Profil aus der Nachricht erkannt.

ITEK 3.5 und 4.2 sind die EDITEC-Subsets der Haustechnikbranche (Sanitär, Heizung, Klima), herausgegeben von ITEK.

| Nachricht | ITEK 3.5 | ITEK 4.2 |
|---|---|---|
| ORDERS (`Order`) | schreiben, lesen | schreiben, lesen |
| ORDRSP (`OrderResponse`) | schreiben, lesen | schreiben, lesen |
| DESADV (`DespatchAdvice`) | schreiben, lesen | schreiben, lesen |
| INVOIC (`Invoice`) | schreiben, lesen | schreiben, lesen |
| RETANN (`ReturnRequest`) | – | schreiben, lesen |
| RETINS (`ReturnInstruction`) | – | schreiben, lesen |
| REMADV (`RemittanceAdvice`) | – | schreiben, lesen |
| INVRPT (`InventoryReport`) | – | schreiben, lesen |
| SLSRPT (`SalesReport`) | – | schreiben, lesen |

Voraussetzungen: PHP 8.2 bis 8.6 mit `ext-mbstring`. Keine weiteren Abhängigkeiten.

## Bestellung schreiben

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
    [$order],                                   // ein oder mehrere Belege
    Profile::itek42(),                          // oder Profile::itek35(), je Handelspartner
    new Envelope(sender: '4012345200003', recipient: '4012345100006', reference: '000123',
        senderQualifier: '14', recipientQualifier: '14'),
);
```

- Beträge, Mengen und Prozente sind Dezimal-Strings mit Punkt (`'12.50'`), nie `float`. Geschrieben wird mit Komma, Stellen werden weder ergänzt noch gerundet.
- `null`, `''` und reine Leerzeichen bedeuten „nicht gesetzt" und erzeugen kein Segment.
- Erfüllt ein Beleg das Profil nicht, wirft `write()` eine `ValidationException`. `$e->problems` listet **alle** Mängel auf einmal.
- Kennungen und Nummern (Partner-ID, Artikel-, Beleg-, Referenznummern, Merkmals-IDs und -Werte) werden nicht verändert: Zu lang ist ein Mangel, ebenso Zeilenumbrüche und Zeichen außerhalb von ISO-8859-1. Einzige Ausnahme ist das typografische Minus `−` (U+2212), das mit kopierten Bestellnummern hereinkommt: Es wird zu `-`. Namen, Orte und Freitexte werden auf die Länge des Guides gekürzt bzw. umbrochen, eine lange Straße wird auf mehrere Komponenten verteilt statt abgeschnitten, Zeilenumbrüche darin werden zu Leerzeichen. `€` und `…` werden dabei schon vor dem Kürzen zu `EUR` und `...`, damit eine volle Zeile auf der Leitung nicht länger wird als erlaubt.
- Eine Übertragungsdatei braucht mindestens einen Beleg: `write([])` ist ein Mangel.
- Die Basisartikelnummer (`ArticleNumberType::Base`, `BA`) gibt es nur in ORDERS 4.2, die Artikelnummer des Großhändlers (`Buyer`, `BP`) und die Produktgruppe (`ProductGroup`, `SG`) nur im Verkaufsbericht; überall sonst sind sie ein Mangel.
- Eine Bestellung braucht mindestens eine Position, jede Position eine Artikelnummer, eine Variantenartikelnummer oder eine Spezifizierung. Ein Partner braucht eine ID oder einen Namen, ein Ansprechpartner einen Namen. Ein leeres `Party`-Objekt gilt als nicht gesetzt.
- Auch der Umschlag wird geprüft: Absender, Empfänger (je bis 35 Zeichen) und Referenz (bis 14 Zeichen) sind Pflicht.
- Ein Feld, das das gewählte Profil nicht kennt, wird nicht übertragen (siehe Tabelle unten). Das ist kein Fehler.

## Bestellbestätigung schreiben

```php
use Duesentrieb26\PhpEdifact\Document\{DeliveryDate, OrderResponse, OrderResponseLine};

$response = new OrderResponse(
    number: '700202',                                  // eigene Auftragsnummer
    date: Date::day(new DateTimeImmutable('2026-11-25')),
    orderNumber: '100.A10B-87654321-002',              // Bestellnummer des Großhändlers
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

ORDRSP in ITEK 3.5 läuft heute über den Fork `edifact-generator`. Die Lib schreibt deshalb in 3.5 dieselbe Segmentfolge wie der Fork, auch wo sie vom Guide abweicht (die Abweichungen stehen im Kopf von `Profile\Itek35\OrdrspTranslator`). Wie der Fork: Positionstexte werden an der Wortgrenze auf zwei IMD-Komponenten verteilt, der Nettopreis steht vor dem Bruttopreis. Bewusst anders als der Fork: Umlaute in Positionstexten bleiben erhalten (kein `ae`), Mengen und Preise werden nicht auf feste Nachkommastellen aufgefüllt, die Einheit eines Preises ist die der Position (der Fork schreibt immer `PCE`), ein Ansprechpartner braucht einen Namen, und die Nachrichtenreferenz im UNH zählt `1`, `2`, ….

## Liefermeldung schreiben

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
        new Package(quantity: '1', type: 'PN',                       // die Sendung: eine Palette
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

Die Ware wird als Baum von Packstücken beschrieben; jede Liefermeldung hat mindestens eine Ebene. Ohne Verpackungsangaben genügt `new Package(lines: [...])`. Die Lib nummeriert die Ebenen selbst (`CPS+1`, `CPS+2+1`, …). Gesamtzahl und Gesamtgewicht rechnet sie nicht aus: Beides gehört an das oberste Packstück.

DESADV in ITEK 3.5 läuft heute über den Fork. Für Positionen in Packstücken schreibt die Lib dort dieselbe Segmentfolge wie der Fork (geprüft an seiner Ausgabe, `tests/fixtures/itek35/desadv-fork.edi`). Lose Positionen (`Desadv::addItem` im Fork) hängen direkt an einer Ebene, auch neben Packstücken: `new Package('1', 'PN', lines: [...], packages: [...])`. Sie haben dieselbe Segmentfolge wie Positionen in Packstücken. Die Datumsangaben, die `addItem` im Fork zusätzlich schrieb (Bestell- und Lieferscheindatum, Liefertermin direkt nach der Menge), überträgt die Lib in 3.5 nicht: Der Guide kennt sie an der Position nicht, und das ERP hat diesen Weg nie benutzt. Bewusst anders: Summen werden nicht berechnet und Gewichte nicht gerundet; eine Verpackungsart direkt an der Position gibt es nicht, dafür ein untergeordnetes Packstück; Ansprechpartner hängen am jeweiligen Partner.

## Rechnung schreiben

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

Die Lib rechnet nichts aus: Positionsbeträge, Summen und Steuern liefert das ERP so, wie sie auf der Rechnung stehen. Bei einem Storno (`InvoiceFunction::Cancellation`) ist die stornierte Rechnung in `referencedInvoiceNumber` Pflicht.

Beim Lesen gilt: Ein Multiplikator ist eine ALC-Gruppe mit `PCD+1`; ein Rabatt mit dem Code `SF` und `PCD+3` (so schreibt ihn der Fork) bleibt ein Rabatt. Referenzen, die erst nach dem Ansprechpartner folgen (`RFF+VA`/`RFF+FC` aus `setVatNumber`/`setCustomerVatNumber` des Forks), werden keinem Partner zugeordnet und übersprungen. Mehrere Nettozahlungsziele in einer Rechnung machen die Nachricht unlesbar, statt eines stillschweigend zu verlieren.

INVOIC in ITEK 3.5 läuft heute über den Fork. Die Lib schreibt dort dieselben Segmente in derselben Reihenfolge; geprüft ist das an echten Rechnungen (eine davon anonymisiert als `tests/fixtures/itek35/invoic-outbound.edi`), die gelesen und identisch zurückgeschrieben werden. Dazu gehören `BGM+380::89`, die Textreferenz als `HAE:89`, die Partnerfolge SU, WS, AB, ST, IV mit `RFF+VA`/`RFF+FC` am jeweiligen Partner und der Multiplikator `ALC+A++++SF` / `PCD+1` / `MOA+8` am Ende der Position.

## Rückgabeanfrage schreiben

```php
use Duesentrieb26\PhpEdifact\Document\{ProductDateKind, ReturnRequest, ReturnRequestLine};

$request = new ReturnRequest(
    number: 'RA-2026-0815',
    date: Date::day(new DateTimeImmutable('2026-12-01')),
    supplier: new Party('4012345100006'),               // Hersteller
    buyer: new Party('4012345300017'),                  // Großhändler
    pickupAddress: new Party(names: ['Baustelle Nord'], street: 'Weg 1', city: 'Hof', postcode: '95028', country: 'DE'),
    lines: [new ReturnRequestLine(
        number: '1',
        quantity: '2',
        articleNumber: '900112',
        serialNumbers: ['S1'], serialNumberRanges: [['S10', 'S19']],     // einzelne Nummern und eine Folge von/bis
        productDate: Date::year(2024), productDateKind: ProductDateKind::ConstructionYear,
        reason: '13I', reasonText: 'Transportschaden',
        deliveryNoteNumber: 'LS123456789', deliveryNoteLineNumber: '3',
    )],
);

$bytes = $edifact->write([$request], Profile::itek42(), $envelope);
```

RETANN gibt es nur in ITEK 4.2 (EDIFACT D.07B). Der Großhändler fragt damit beim Hersteller an, ob Ware zurückgehen darf.

- Pflicht sind Nummer, Hersteller und Großhändler je mit ID, mindestens eine Position und je Position eine numerische Positionsnummer, Artikelnummer, Menge und Rückgabegrund.
- Die Abholadresse (`pickupAddress`) ist entweder eine ID (ein Lager des Händlers) oder eine vollständige Anschrift (zum Beispiel eine Baustelle). Liegt die Ware beim Großhändler selbst, bleibt sie weg.
- Der Rückgabegrund ist der Code aus dem Guide (`12I` Qualität, `13I` Transportschaden, `17I` Falschbestellung, …; die Liste steht an `ReturnRequestLine::$reason`). Er ist ein String, kein Enum, weil die Liste des Guides sich widerspricht; beim Lesen kommt an, was der Partner gesendet hat.
- Je Position gehen höchstens 45 Chargen- und Seriennummern. Lieferschein und Rechnung können je mit Nummer, Position und Datum genannt werden; Position oder Datum ohne Nummer ist ein Mangel.

## Rückgabeanweisung schreiben

```php
use Duesentrieb26\PhpEdifact\Document\{ReturnAction, ReturnActionKind, ReturnInstruction, ReturnInstructionLine, ReturnRejection};

$instruction = new ReturnInstruction(
    number: 'RI-2026-0042',
    date: Date::day(new DateTimeImmutable('2026-12-02')),
    supplier: new Party('4012345100006'),
    buyer: new Party('4012345300017'),
    carrier: new Party('4012345000009', additionalId: 'K77'),          // eigene Kundennummer beim Spediteur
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

RETINS gibt es nur in ITEK 4.2 (EDIFACT D.07B). Der Hersteller beantwortet damit eine Rückgabeanfrage Position für Position.

- Pflicht sind Hersteller und Großhändler je mit ID, mindestens eine Position und je Position Positionsnummer, Artikelnummer, Menge sowie der Bezug auf die Anfrage (`requestNumber`, `requestLineNumber`, `requestDate`). Die Belegnummer ist laut Guide freiwillig.
- Eine Position trägt eine Ablehnung (`Rejected`, `Excluded`), bis zu fünf Aktionen (`ReturnByWholesaler`, `DisposeByWholesaler`, `PickupBySupplier`, `FieldServiceContact`) oder beides. Ablehnungsgrund oder -text ohne Ablehnung ist ein Mangel.
- Je Aktion gehen höchstens zwei der drei Datumsangaben Abholdatum, Rücklieferung von und Rücklieferung bis.
- Die Rücklieferadresse (`returnAddress`) braucht Name und volle Anschrift; für die Abholadresse gilt dasselbe wie bei der Rückgabeanfrage.
- Die Lib leitet die Anweisung nicht aus einer Anfrage ab; das ERP baut sie selbst.
- Das Beispiel des Guides für das Datum der Anfrage, `DTM+171:311220000000:203`, ist kein Datum im Format 203 (`JJJJMMTTHHMM`, so auch der Text des Guides), sondern Tag-Monat-Jahr. Die Lib schreibt nach dem Text; eine Nachricht mit einem Datum wie im Beispiel ist unlesbar (`error`), weil sich Tag und Monat nicht sicher unterscheiden lassen.

## Zahlungsavis schreiben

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
            adjustmentReason: '9',                                      // Rechnungsfehler
            adjustedAmount: '950.42',
            adjustmentReferenceType: AdjustmentReferenceType::Order, adjustmentReferenceNumber: 'B-4711',
            adjustmentTexts: ['Position 3 wurde zum alten Preis berechnet'],
        ),
    ],
);

$bytes = $edifact->write([$advice], Profile::itek42(), $envelope);
```

REMADV gibt es nur in ITEK 4.2 (EDIFACT D.96B). Der Großhändler oder Zentralregulierer teilt dem Lieferanten damit mit, welche Belege eine Zahlung begleicht.

- Pflicht sind Datum, Abrechnungszeitraum (`periodFrom` und `periodTo`, beide tagesgenau), Währung und Gesamtbetrag, je Beleg Art, Nummer und mindestens einer der vier Beträge. Die Avisnummer ist laut Guide freiwillig. `function` ist wie bei der Rechnung `Original`, `Cancellation` oder `Copy`.
- Der Zeitraum geht als `DTM+263:2026110120261130:711` auf die Leitung, ohne Bindestrich, wie UN/EDIFACT den Code 711 festlegt.
- Von einem Partner (`payee`, `payer`, `buyer`, `supplier`) werden nur die ID und der Ansprechpartner übertragen; Name und Anschrift kennt der Guide hier nicht. Ein Partner ohne ID ist ein Mangel. `buyer`, `supplier` und die Provision (`commission`) gibt es nur in der Zentralregulierung.
- Eine Bank (`payerBank`, `payeeBank`) braucht Konto und Inhaber, nur die Bank-ID (BLZ oder BIC), oder beides.
- Die Belegnummer wird unverändert übertragen und nie gekürzt; mehr als 35 Zeichen sind ein Mangel.
- Je Beleg geht höchstens eine Korrektur. Ihr Grund (`adjustmentReason`) ist der Code des Guides, z. B. `16E` Skonto, `9` Rechnungsfehler, `ZZZ` bilateral vereinbart; berichtigter Betrag, Bezug und bis zu zehn Texte setzen ihn voraus.
- Die Lib rechnet nichts: weder den Gesamtbetrag aus den Belegen noch den Überweisungsbetrag aus Rechnungsbetrag und Abzügen.
- Beim Lesen wird der Zeitraum auch mit Bindestrich und als einzelner Tag (`DTM+263:…:102`, so das Beispiel des Guides) angenommen; Zeitraum, Währung und Gesamtbetrag dürfen fehlen und sind dann `null`.

## Lagerbestandsbericht schreiben

```php
use Duesentrieb26\PhpEdifact\Document\{InventoryArticleKind, InventoryLine, InventoryOrder, InventoryQuantity, InventoryQuantityKind, InventoryReport};

$day = static fn (string $date): Date => Date::day(new DateTimeImmutable($date));

$report = new InventoryReport(
    number: 'LB-2026-049',
    date: $day('2026-12-04'),
    buyer: new Party('4012345300017'),                  // Großhändler
    supplier: new Party('4012345100006'),               // Hersteller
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

INVRPT gibt es nur in ITEK 4.2 (EDIFACT D.96B). Der Großhändler meldet dem Hersteller damit Bestände und Bewegungen je Artikel (`type`: `Report`, `StockOnly`); mit `SupplierReport` geht der Bericht vom Hersteller an den Großhändler.

- Pflicht sind Nummer, Datum, Großhändler (`buyer`) und Hersteller (`supplier`) je mit ID, je Position Positionsnummer, Artikelart (`Project`, `Commission`, `Stock`) und Artikelnummer. Der Warenempfänger (`consignee`) braucht ID, Name und volle Anschrift. Positionen und Mengen selbst sind laut Guide freiwillig.
- Lagerort (`storageLocation`), Lagerplatz (`storageBin`) und `gtin` setzen die Artikelnummer des Großhändlers (`buyerArticleNumber`) voraus. Ein Bezug auf Objekt oder Bestellung (`referenceNumber`) braucht seine Position (`referenceLineNumber`).
- Jede Menge hat eine Art. Von ihr hängt ab, welche Angaben sie trägt; Angaben, die nicht zur Art passen, sind ein Mangel:

| Mengenart | Angaben |
|---|---|
| `Backlog`, `Stock`, `Reserved`, `MonthlyDemand`, `ReturnToSupplier`, `MinimumStock`, `MaximumStock` | keine |
| `OpenOrders` | `orders`: bis zu zehn Bestellungen (Nummer, Position, Datum) |
| `GoodsReceived`, `Sold` | Meldezeitraum: `periodFrom`, `periodTo` oder beides |
| `PlannedTransferOut`, `PlannedTransferIn`, `TransferOut`, `TransferIn` | `direction`, ein bis fünf `locations` (Kennung und Bezeichnung), `movementDate`; alle Pflicht |

- Die Richtung einer Umlagerung (`InventoryDirection::Out`/`In`) leitet die Lib nicht aus der Mengenart ab. Die Kennung eines Lagerorts ist eine GLN oder mit `PartyIdType::Bilateral` eine vereinbarte Nummer.
- Mengen gehen in der Reihenfolge der Liste auf die Leitung; je Position und Gruppe der Tabelle höchstens 999.
- Der Guide verlangt: Wird das VMI-Kennzeichen eines Artikels abgeschaltet, ist er noch einmal mit Mindest- und Maximalbestand 0 zu senden. Das macht das ERP, nicht die Lib.
- Beim Lesen wird eine Menge mit unbekannter Art samt ihren Folgesegmenten übersprungen. Angaben, die nicht zur Art passen (etwa ein Lagerort hinter einem Lagerbestand), bleiben an der Menge.

## Verkaufsbericht schreiben

```php
use Duesentrieb26\PhpEdifact\Document\{Sale, SalesLine, SalesLocation, SalesReport};

$report = new SalesReport(
    number: 'VB-2026-11',
    date: $day('2026-12-04'),
    name: 'Verkäufe November 2026',
    periodFrom: $day('2026-11-01'),
    periodTo: $day('2026-11-30'),
    supplier: new Party('4012345100006'),               // Hersteller
    buyer: new Party('4012345300017'),                  // Großhändler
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

SLSRPT gibt es nur in ITEK 4.2 (EDIFACT D.07B). Der Großhändler meldet dem Hersteller damit, was er je Verkaufsort und Artikel verkauft hat (`type`: `Report`, für Artikelsets `ArticleSets`; `function`: `Original`, `Addition`, `Replacement`).

- Pflicht sind Nummer, Datum, Bezeichnung (`name`), Hersteller (`supplier`) und Großhändler (`buyer`) je mit ID, je Verkaufsort die Kennung, je Position Positionsnummer und Artikelnummer. Der Meldezeitraum (`periodFrom`, `periodTo`) ist freiwillig.
- Positionen stehen immer in einem Verkaufsort (`SalesLocation`). Seine Kennung ist eine GLN oder mit `PartyIdType::Bilateral` eine vereinbarte Nummer; laut Guide entspricht der Verkaufsort dem Großhändler.
- Die Artikelnummer der Position darf hier auch die des Großhändlers (`ArticleNumberType::Buyer`) oder eine Produktgruppe (`ProductGroup`) sein. Dazu kommen `buyerArticleNumber`, `gtin`, `batchNumbers`, `serialNumbers` und die Warengruppe (`productGroup`).
- Ein Verkauf (`Sale`) trägt Menge und Einheit, den Käufer (`customer`), Lieferschein- und Rechnungsdatum und höchstens zwei der vier Nummern `quoteNumber`, `deliveryNoteNumber`, `supplierProcessNumber`, `invoiceNumber`. Je Position sind höchstens 999 Verkäufe erlaubt; hat ein Artikel mehr, teilt das ERP ihn auf mehrere Positionen auf.
- Vom Käufer gehen Kennung, Name und Anschrift auf die Leitung. Die Art der Kennung (`idType`) überträgt der Guide nicht: Zurückgelesen gilt sie als GLN. Ein Ansprechpartner am Käufer ist ein Mangel.
- Umsatz (`revenue`, `totalRevenue`) und Absatz (`salesVolume`, `totalSalesVolume`) rechnet die Lib nicht aus den Verkäufen; sie überträgt, was im Beleg steht.
- Beim Lesen kommen Positionen, vor denen kein Verkaufsort steht, in einen Verkaufsort ohne Kennung; verloren geht keine. Eine Menge, die kein Verkauf ist, wird samt ihren Folgesegmenten übersprungen.
- Ein großer Bericht braucht Speicher: Beim Schreiben sind es rund 9 MB je 1000 Verkäufe mit Käufer, Datum und Nummer (gemessen: 186 MB für 20 000). Mit dem PHP-Standard von 128 MB ist bei etwa 13 000 Verkäufen Schluss; darüber `memory_limit` anheben oder auf mehrere Berichte verteilen.

## Datei einlesen

```php
$interchange = $edifact->read($bytes);

$interchange->envelope->sender;                 // Angaben aus dem UNB
foreach ($interchange->messages as $message) {
    if ($message->error !== null) {
        // Diese Nachricht war nicht lesbar; die anderen der Datei sind trotzdem da.
        error_log($message->error->getMessage());
        continue;
    }
    $message->document;                         // z. B. Order, ReturnRequest, RemittanceAdvice, InventoryReport, SalesReport
    $message->profile;                          // 'ITEK35' | 'ITEK42'
    $message->segments;                         // Rohsegmente, zum Protokollieren und Nachschlagen
}
```

- Gelesen wird nachsichtig: Segmente, die der Guide nicht kennt, werden übersprungen, ebenso ein Preis mit unbekanntem Qualifier. Sie stehen weiter in `$message->segments`.
- Die Artikelnummern-Typen `BP` und `SG` des Verkaufsberichts liest jeder Nachrichtentyp (`ArticleNumberType::Buyer`, `ProductGroup`); nur das Schreiben weist sie außerhalb des Verkaufsberichts ab.
- Geraten wird nicht: Eine unbekannte Bestellart, ein unbekannter Artikelnummern-Typ, eine Position ohne Menge (außer im Lagerbestandsbericht und im Verkaufsbericht, dort sind Mengen und Verkäufe freiwillig), eine Zahl wie `1.234,56` oder ein ungültiges Datum machen die Nachricht unlesbar (`error`). Eine `0` ist ein Wert, kein fehlender: eine Partner-ID `0` oder ein Zahlungsziel von `0` Tagen bleibt erhalten. Eine Partner-ID mit unbekanntem Herausgeber-Code wird als `Bilateral` gelesen, nicht als GLN.
- Eine einzelne unlesbare Nachricht kommt mit `document = null` und gesetztem `error` zurück. Nur wenn die Datei als Ganzes kaputt ist (kein UNB/UNZ, zwei Übertragungsdateien in einem Text), wirft `read()` eine `SyntaxException`.
- Ein falscher Zähler in `UNT` (Segmente) oder `UNZ` (Nachrichten) oder eine Referenz dort, die nicht zu `UNH` bzw. `UNB` passt, bricht das Lesen nicht ab, weil `UNH`/`UNT` die Nachrichten eindeutig abgrenzen; Partner haben echte Bestellungen mit `UNT+0` und `UNZ+0` geschickt. Beides steht als Hinweis in `$interchange->warnings` (sonst leer); wer verlorene Segmente oder Nachrichten erkennen will, wertet das aus.
- Fehlt der Anwendungscode im UNH oder ist er unbekannt, greift ein Rückfallprofil: `$edifact->read($bytes, Profile::itek35())`. `$message->profile` enthält immer den Code aus der Nachricht, also dann `''` oder den unbekannten Code.
- Die Registriernummer (`RFF+XA`) wird nur hinter dem Lieferanten (`NAD+SU`) als `supplierRegistrationNumber` gelesen, hinter einem anderen Partner wird sie übersprungen. Ein Skontosatz wird als `PCD+12` und als `PCD+22` gelesen (der 4.2-Guide nennt im Text `22`, im Beispiel `12`).
- Ein Leerzeichen als Freigabezeichen im `UNA` bedeutet „kein Freigabezeichen".
- Zahlen werden mit Komma oder Punkt als Dezimalzeichen angenommen, unabhängig vom UNA (Partner senden beides); in den Belegen steht immer ein Punkt.
- Ein langer Positionstext, der beim Schreiben auf mehrere IMD-Segmente umbrochen wurde, kommt als mehrere Einträge in `texts` zurück. Die zwei Textteile eines IMD werden mit Leerzeichen verbunden, wenn der erste kürzer als 35 Zeichen ist (Trennung an der Wortgrenze), sonst direkt aneinandergehängt (Trennung nach Position).

## Zeichensatz und Umschlag

- Partner senden ISO-8859-1 und UTF-8, beides unter der Angabe `UNOC`. Der Leser erkennt die Kodierung an den Bytes; `$interchange->envelope->charset` sagt, was es war.
- Geschrieben wird ISO-8859-1. Für Partner, die UTF-8 erwarten: `new Envelope(..., charset: 'UTF-8')`.
- Zeichen, die es in ISO-8859-1 nicht gibt, werden ersetzt: `€` → `EUR`, typografische Striche und Anführungszeichen → ASCII, alles andere → `?`. In Namen und Freitexten werden `€` und `…` auch bei UTF-8 ersetzt, weil der Umschlag in jedem Fall `UNOC` angibt.
- `Envelope::$createdAt` ist beim Schreiben „jetzt", wenn nichts angegeben ist. `test: true` setzt das Testkennzeichen im UNB.
- Nachrichten werden im UNH mit `1`, `2`, … nummeriert.

## Datum

```php
Date::day(new DateTimeImmutable('2026-12-01'));          // DTM-Format 102
Date::minute(new DateTimeImmutable('2026-12-01 08:30')); // 203
Date::week(2026, 49);                                    // 616, Lieferwoche
Date::year(2024);                                        // 602, Bau- oder Eichjahr
```

Jeder Nachrichtentyp schreibt ein Datum nur in den Formaten, die sein Guide an dieser Stelle nennt; alles andere ist ein Mangel. Bei Rückgabeanfrage, Rückgabeanweisung, Zahlungsavis, Lagerbestandsbericht und Verkaufsbericht gilt: Tagesgenau (`Date::day`) sind Belegdatum, Meldezeitraum, Bewegungsdatum, das Datum einer Bestellung im Lagerbestandsbericht und das eines Belegs im Zahlungsavis. Tag oder Minute (`Date::minute`) gehen bei den Daten von Lieferschein, Rechnung und Rückgabeanfrage sowie bei Abholung und Rücklieferung. Das Produktdatum der Rückgabeanfrage ist ein Tag oder ein Jahr.

Bei Bestellung, Bestellbestätigung, Liefermeldung und Rechnung:

| Datum | ITEK 3.5 | ITEK 4.2 |
|---|---|---|
| Bestellung: Belegdatum | Tag, Woche, Minute | Tag |
| Bestellung: Liefertermine (Kopf und Position) | Tag, Woche, Minute | Tag, Woche, Minute |
| Bestellbestätigung: Belegdatum | Tag, Woche, Minute | Tag |
| Bestellbestätigung: Liefertermine | Tag, Woche, Minute | Tag, Woche, Minute |
| Bestellbestätigung: Termin einer Teillieferung | Tag, Woche, Minute | Tag, Woche |
| Bestellbestätigung: Datum von Bestellung, Vorgang, Projekt | Tag, Woche, Minute (Bestelldatum der Position) | Tag |
| Liefermeldung: Belegdatum | Tag, Minute | Tag |
| Liefermeldung: Liefertermine | Tag, Minute | Tag |
| Liefermeldung: Datum von Bestellung und Lieferschein | (nicht übertragen) | Tag |
| Liefermeldung: Nachliefertermin | Tag, Woche | Tag, Woche |
| Rechnung: jedes Datum | Tag | Tag |

Gelesen wird in diesen vier Nachrichtentypen jedes der vier Formate an jeder Stelle. Ein gelesener Beleg, dessen Partner ein Format außerhalb des Guides gesendet hat, lässt sich deshalb nicht unverändert wieder schreiben.

Der 3.5-Guide nennt für Bestellung und Bestellbestätigung die Formate je Segment, nicht je Datumsart; deshalb ist dort auch beim Belegdatum eine Woche zulässig. Zwei Stellen kennt der 3.5-Guide nicht: das Bestelldatum an der Position der Bestellbestätigung und den Liefertermin an der Position der Liefermeldung. Für sie gelten die Formate des Kopfes.

## Neuen Nachrichtentyp ergänzen

1. Belegklasse unter `src/Document/` anlegen (schlichte Klasse, öffentliche typisierte Eigenschaften).
2. Je Profil einen Übersetzer schreiben, der `MessageTranslator` implementiert: `toSegments()` in der Reihenfolge des Guides, `fromSegments()` für den Rückweg. Gemeinsame Segmente (NAD, CTA/COM, DTM, RFF, FTX, IMD, PIA, ALC) liefert `Profile\Itek\Segments`.
3. In `Profile::itek35()` bzw. `Profile::itek42()` eintragen.

Die EDIFACT-Version gehört zum Übersetzer (`version()`), nicht zum Profil: RETANN 4.2 nutzt zum Beispiel D.07B.

Ohne die Lib zu ändern, etwa aus dem ERP heraus:

```php
$profile = Profile::itek42()->with(new MyPricatTranslator());
$edifact = new Edifact([Profile::itek35(), $profile]);
```

## Eigenes Profil anmelden

```php
$profile = new Profile('MYSUB1', [new MyOrdersTranslator()], aliases: ['MYSUB0']);
$edifact = new Edifact([Profile::itek35(), Profile::itek42(), $profile]);

$edifact->write([$order], $profile, $envelope);   // UNH+1+ORDERS:D:96B:UN:MYSUB1
$edifact->read($bytes);                           // erkennt MYSUB1 und MYSUB0
```

## `Order`: welches Profil überträgt was

| Feld | ITEK 3.5 | ITEK 4.2 |
|---|---|---|
| `number`, `type` | `BGM` | `BGM`; zusätzlich `SupplierInitiated`, `ExceptionPickup`, `QuickPick`, `SpecialDropShipment` |
| `date` | `DTM+4` | `DTM+137` |
| `deliveryDates` | das erste mit `Requested`/`Fixed` | höchstens 2, auch `Earliest`/`Latest` |
| `deliveryMode` | `IMD+++EL::89` | `IMD+++EL` |
| `text`, `carrierNote` | `FTX+ORI`, `FTX+DIN` (5 × 70 Zeichen) | ebenso |
| `supplierProcessNumber`, `projectNumber`, `projectName`, `collectiveOrderNumber` | `RFF+ACE`, `AEP`, `AFO`/`AFP`, `ACD` | ebenso |
| `branchNumber`, `callOffOrderNumber` | `RFF+AAS`, `RFF+CO` | nicht übertragen |
| `alreadyTransmitted`, `alreadyTransmittedReference` | `RFF+ZZZ` („Vorgang bereits übermittelt": nicht doppelt anlegen) | nicht übertragen |
| `supplier`, `buyer`, `shipTo` | `NAD+SU`, `WS`, `ST` | ebenso. `buyer` oder `consignee` ist Pflicht; `supplier` und `buyer` brauchen eine ID; `shipTo` ist Pflicht bei Streckenbestellung und braucht Name und volle Adresse |
| `consignee` | nicht übertragen | `NAD+DP`, braucht ID, Name und volle Adresse |
| `Contact::$web` | `COM+…:AH` | nicht übertragen |
| `currency` | `CUX` | `CUX`, Pflicht sobald Preise übertragen werden |
| `transportMode`, `deliveryTerms` | `TDT`, `TOD` | nicht übertragen |
| `allowances` | höchstens 2 | höchstens 2 |
| Zeile: `number` | bis 6 Zeichen | 1 bis 6 Ziffern |
| Zeile: `articleNumber` | `MF`, `EN` | `MF`, `EN`, `BA` |
| Zeile: `variantArticleNumber` | `PIA+1+…:GA::89` | `PIA+1+…:GA` |
| Zeile: `specification`, `texts`, `generatedText`, `features` | `IMD` mit `::89`; höchstens 79 Merkmale | `IMD` ohne `89`; höchstens 79 Merkmale |
| Zeile: `deliveryDates` | das erste mit `Requested`/`Fixed` | höchstens 2 |
| Zeile: `price` | `PRI` | ebenso |
| Zeile: `supplierLineNumber` | `RFF+LI` | `RFF+LI` |
| Zeile: `callOffOrderNumber` | `RFF+CO` | nicht übertragen |
| Zeile: `quoteNumber`, `supplierProcessNumber`/`-Line` | nicht übertragen | `RFF+AAG`, `RFF+ACE`; zusammen mit `LI` höchstens 2 |
| Zeile: `allowances` | höchstens 2 | höchstens 2 |

Nicht abgebildet und beim Lesen übersprungen: `LOC` (Bestimmungsbahnhof) aus ITEK 3.5.

## `OrderResponse`: welches Profil überträgt was

| Feld | ITEK 3.5 | ITEK 4.2 |
|---|---|---|
| `number`, `type`, `isChange` | `BGM+231+…[+4]` | ebenso |
| `date` | `DTM+4` (der Guide nennt es „Bestelldatum"; das ERP sendet dort heute das Datum der Bestätigung, die Lib ebenso) | `DTM+137` |
| `orderNumber` | `RFF+VN` | `RFF+ON` |
| `orderDate` | nicht übertragen (nur je Zeile) | `DTM+171` nach `RFF+ON`, Pflicht wenn `orderNumber` gesetzt ist |
| `deliveryDates` (Kopf) | das erste (`2`, `17`, `133`) | nicht übertragen |
| `deliveryDateUnknown` (Kopf) | `DTM+999` nach dem Belegdatum | nicht übertragen |
| `deliveryMode` | `IMD+++VL::89` | `IMD+++VL` |
| `text`, `carrierNote` | `FTX+ORI`, `FTX+DIN` | ebenso |
| `legalText` | nicht übertragen | `FTX+OSI` |
| `supplierProcessNumber`, `projectNumber`, `projectName` | `RFF+ACE`, `AEP`, `AFO`/`AFP` | ebenso |
| `supplierProcessDate`, `projectDate` | nicht übertragen | `DTM+171` nach dem jeweiligen `RFF` |
| `branchNumber`, `callOffOrderNumber`, `collectiveOrderNumber` | `RFF+AAS`, `CO`, `ACD` | nicht übertragen |
| `supplier`, `buyer`, `shipTo` | `NAD+SU`, `WS`, `ST` | ebenso |
| `supplierRegistrationNumber` | `RFF+XA` nach `NAD+SU` | ebenso |
| `consignee` | nicht übertragen | `NAD+DP` |
| `currency` | `CUX` | `CUX` |
| `transportMode`, `deliveryTerms` | `TDT`, `TOD` | nicht übertragen |
| `allowances` | ALC mit PCD/MOA | höchstens 2 |
| Zeile: `number`, `action`, `articleNumber` | `LIN`; Artikelnummer oder Spezifizierung | `LIN`; number 1 bis 6 Ziffern, Artikelnummer Pflicht |
| Zeile: `specification`, `texts` | `IMD+++SP:::`, `IMD+++ZU:::` (wie der Fork ohne `89`) | ebenso |
| Zeile: `quantity`, `unit` | `QTY+12` | ebenso |
| Zeile: `deliveryDates` | bis zu 2 (`2`, `17`, `133`) | höchstens 3, auch `63`/`64` |
| Zeile: `deliveryDateUnknown` | `DTM+999` | `DTM+999` |
| Zeile: `prices` | `PRI`, höchstens 2 | ebenso |
| Zeile: `orderNumber`, `orderLineNumber` | `RFF+VN`, `RFF+LI`; ohne Zeilenwert gilt die Nummer aus dem Kopf | `RFF+ON:<Nummer>:<Position>`, Pflicht; ohne Zeilenwert gilt die Nummer aus dem Kopf |
| Zeile: `orderDate` | `DTM+4` nach `RFF+VN` | nicht übertragen |
| Zeile: `netMultiplier` | `ALC+A++++SF`, `PCD+1` | ebenso |
| Zeile: `allowances` | ALC mit PCD/MOA, `code` und `description` frei | ebenso, höchstens 98 |
| Zeile: `schedule` (Teillieferungen) | `SCC+22`, je `QTY+11` + `DTM` (`2` oder `133`), höchstens 10 | ebenso |

Ein `AllowanceCharge` ohne `code` wird als `RAA` (Prozentsatz) bzw. `FI` (Betrag) geschrieben. Für andere Codes, etwa `DL` oder `ZZZ` mit `description`, den Code angeben.

Nicht abgebildet: die Beschreibung an einem Multiplikator (`ALC+A++++SF:::Text`) und die Pflichtangaben der Partner für ORDRSP 4.2 (werden bei der Abnahme mit dem ITEK-Validator nachgezogen).

## `DespatchAdvice`: welches Profil überträgt was

| Feld | ITEK 3.5 | ITEK 4.2 |
|---|---|---|
| `number`, `type` | `BGM+351+…` | ebenso |
| `date` | `DTM+137` | `DTM+137` |
| `deliveryDates` | `Despatch` als `DTM+11`, dazu `17`, `63`, `64` | `Despatch` als `DTM+133`, dazu `17`, `63`, `64`; mindestens 1, höchstens 3 |
| `supplier`, `buyer` | `NAD+SU`, `NAD+WS` | ebenso, beide Pflicht |
| `shipTo`, `carrier` | `NAD+ST`, `NAD+CA` | ebenso |
| `consignee` | nicht übertragen | `NAD+DP` |
| `supplierRegistrationNumber`, `Party::$additionalId` | `RFF+XA`, `RFF+API` nach dem `NAD` | ebenso |
| `deliveryTerms` | `TOD` | nicht übertragen |
| `shipmentNumber`, `transportMode`, `transportMeans` | `TDT+13+…` | ebenso; Art und Mittel Pflicht |
| `Package`: `quantity`, `type`, `returnable` | `PAC+<n>++<Art>[++:3]` | ebenso; die Art ist Pflicht |
| `Package`: `measurements` | `MEA+AAE+…`, höchstens 5 | ebenso |
| `Package`: `identifier` | `PCI+33E` + `GIN+BJ` (NVE) oder `PCI+12` + `GIN+ML` | ebenso |
| Zeile: `number`, `articleNumber` | `LIN`; Artikelnummer oder Spezifizierung | `LIN`; number 1 bis 6 Ziffern, Artikelnummer Pflicht |
| Zeile: `batchNumbers`, `serialNumbers` | `PIA+1+…:NB::89`, `…:SN::89`, fünf je Segment | `PIA` ohne `89` |
| Zeile: `specification`, `texts` | `IMD+++SP:::`, `IMD+++ZU:::` | ebenso |
| Zeile: `quantity`, `unit` | `QTY+12` | ebenso |
| Zeile: `orderNumber`, `orderLineNumber` | `RFF+VN`, `RFF+LI` | `RFF+ON:<Nummer>:<Position>`, Pflicht |
| Zeile: `orderDate` | nicht übertragen | `DTM+171` nach `RFF+ON` |
| Zeile: `deliveryNoteNumber`, `deliveryNoteLineNumber` | `RFF+AAJ`, `RFF+FI` | `RFF+AAJ:<Nummer>:<Position>` |
| Zeile: `deliveryNoteDate` | nicht übertragen | `DTM+171` nach `RFF+AAJ` |
| Zeile: `deliveryDate` | `DTM+2` | nicht übertragen |
| Zeile: `variance` | `QVR+<Menge>:21+<Grund>`, `DTM+58E` | `QVR+<Menge>:12+<Grund>`, `DTM+58E` |

Nicht abgebildet: Fahrer, Kennzeichen und Frachtführer im `TDT` (ITEK 3.5), Lieferavisnummer des Spediteurs (`RFF+AAK`/`AAY`), Filialnummer an der Position (`RFF+AAS`), Seriennummern-Bereiche (`PIA` mit `SNe`/`SNl`), mehrere Bestellreferenzen oder mehrere Mengenabweichungen an einer Position, ein zweites Kennzeichen je Packstück.

## `Invoice`: welches Profil überträgt was

| Feld | ITEK 3.5 | ITEK 4.2 |
|---|---|---|
| `number`, `type`, `function` | `BGM+380::89+…+9` | `BGM+380+…+9`; Typ `Bonus` gibt es nur in 3.5 |
| `date`, `deliveryDate` | `DTM+3`, `DTM+35` | ebenso; `deliveryDate` Pflicht |
| `messageDate` | nicht übertragen | `DTM+137` |
| `feeReductionNote`, `taxExemptionNote`, `legalText` | `FTX+OSI++HAE:89`, `…ROU:89`, `FTX+OSI` | `FTX+OSI++HAE`, `…ROU`, `FTX+OSI` |
| `text` | `FTX+INV` | `FTX+INV` |
| `referencedInvoiceNumber`, `referencedInvoiceDate` | `RFF+AFL`, `DTM+3` | ebenso |
| `supplier`, `buyer`, `centralPayer`, `shipTo`, `invoicee`, `despatchFrom` | `NAD+SU`, `WS`, `AB`, `ST`, `IV`, `PW` | `NAD+SU`, `IV`, `WS`, `AB`, `ST`, `PW`; Lieferant (mit USt-ID oder Steuernummer) und Rechnungsempfänger Pflicht |
| `Party::$vatId`, `Party::$taxNumber`, `supplierRegistrationNumber` | `RFF+VA`, `RFF+FC`, `RFF+XA` nach dem `NAD` | ebenso |
| `currency` | `CUX` | `CUX`, Pflicht |
| `valueDate` | `PAT+3`, `DTM+12` | ebenso |
| `cashDiscounts` | `PAT+22++5[:::Tage]`, `DTM+343`, `PCD+12` | ebenso |
| `netDays`, `netDueDate` | `PAT+ZZZ++5:::Tage`, `DTM+13` | ebenso |
| Zeile: `number`, `notBonusEligible`, `articleNumber`, `gtin` | `LIN+…+5+…`; `PIA+1+…:EN` steht wie beim Fork am Ende der Position | `LIN`, `PIA` direkt danach; number 1 bis 6 Ziffern |
| Zeile: `specification`, `texts` | `IMD+++SP:::`, `IMD+++ZU:::` | ebenso; `specification` Pflicht |
| Zeile: `quantity`, `unit`, `deliveryDate` | `QTY+12`, `DTM+35` | ebenso; ohne Zeilendatum gilt das der Rechnung |
| Zeile: `note` | `FTX+INV` | `FTX+INV` |
| Zeile: `lineAmount` | nicht übertragen | `MOA+203`, Pflicht |
| Zeile: `noCashDiscount` | nicht übertragen | `PAT+NSF` |
| Zeile: `prices` | `PRI`, netto vor brutto, höchstens 2 | `PRI`, 1 bis 2 |
| Zeile: `orderNumber`, `orderLineNumber`, `orderDate` | `RFF+VN`, `RFF+LI`, `DTM+4` | `RFF+ON:<Nummer>:<Position>`, `DTM+171` |
| Zeile: `deliveryNoteNumber`, `deliveryNoteLineNumber`, `deliveryNoteDate` | `RFF+AAJ`, `RFF+FI`, `DTM+2` | `RFF+AAJ:<Nummer>:<Position>`, `DTM+171` |
| Zeile: `taxRate`, `taxCategory`, `taxAmount` | nicht übertragen | `TAX+7+VAT+++:::…+S`, `MOA+124` |
| Zeile: `allowances` | ALC mit PCD/MOA | ebenso, höchstens 30 |
| Zeile: `netMultiplier`, `discountAmount` | `ALC+A++++SF` (über 1: `ALC+C`), `PCD+1`, `MOA+8` | `ALC+J++++SF`, `PCD+1`; `discountAmount` nicht übertragen |
| `lineTotal`, `goodsValue`, `payableAmount` | `MOA+79`, `MOA+56`, `MOA+9` | ebenso; `payableAmount` Pflicht |
| `taxableAmount` | `MOA+125`, Pflicht | `MOA+125`, Pflicht; zusätzlich je Steuersatz in der Steuerzeile (bei mehreren Sätzen dort je Satz angeben) |
| `taxAmount` | nicht übertragen | `MOA+124` im Summenteil: die Umsatzsteuer der ganzen Rechnung. Der Guide verlangt sie nicht, der Validator der GC-Gruppe schon |
| `cashDiscountableAmount` | nicht übertragen | `MOA+109`: der skontofähige Betrag. Der Guide verlangt ihn nicht, der Validator der GSH schon, sobald `cashDiscounts` gesetzt ist |
| `taxes` | `TAX+7+VAT+++:::…`, `MOA+150` | `TAX…+S`, `MOA+125`, `MOA+124`; mindestens eine, dazu `TAX` je Satz im Kopf |
| `charges` | `ALC+C++++DL`, `MOA+8` | ebenso |

Nicht abgebildet: Forderungskonto (`RFF+AP`), Filialnummer, Baustelle und Lieferempfänger (`NAD+BP`, `WE`, `DP`), Ursprungsland (`ALI`), Zolltarifnummer (`GIN+SC`), Reverse-Charge-Hinweis an der Position (`FTX+TXD`), weitere Positionsreferenzen (`AAY`, `ACE`, `ACD`, `ADA`), die Basis eines Zu-/Abschlags (`MOA+25`), der bonusfähige Betrag (`MOA+12`).

## Versionierung

Die Lib folgt [Semantic Versioning](https://semver.org). Eine Version ist ein Git-Tag wie `1.0.0`; was sich geändert hat, steht in [CHANGELOG.md](CHANGELOG.md) (englisch).

- Die öffentliche Schnittstelle sind die Klassen direkt in `Duesentrieb26\PhpEdifact` (`Edifact`, `Envelope`, `Interchange`, `Message`, `MessageTranslator`, `Problems`, `Profile`), alles unter `Document\` und `Exception\` sowie `Syntax\Segment`. Eine unverträgliche Änderung daran ist eine Hauptversion.
- Alles unter `Profile\Itek\`, `Profile\Itek35\` und `Profile\Itek42\` und der Rest von `Syntax\` ist intern und kann sich mit jeder Version ändern.
- Was ein Profil schreibt und was es abweist, richtet sich nach seinem Guide. Eine Korrektur daran, auch eine strengere Prüfung, ist eine Nebenversion und steht im Changelog unter „Changed". Ebenso neue Nachrichtentypen, Felder und Profile.
- Der Wortlaut von Mängeln und Fehlermeldungen gehört nicht zur Schnittstelle.

## Entwicklung

```bash
composer install
composer test          # mit dem lokalen PHP
composer test:memory   # der eine Test, der rund 420 MB braucht
bin/test-matrix        # auf PHP 8.2 bis 8.6, braucht Docker
```

Ein Test schreibt den größten Verkaufsbericht (200 000 Verkaufsorte, 200 000 Positionen). Er braucht rund 420 MB, hebt dafür `memory_limit` auf 1 GB an und läuft deshalb nicht mit der Suite und nicht in `bin/test-matrix`, sondern nur mit `composer test:memory`.

Die Guides gibt ITEK heraus ([itek.de](https://www.itek.de), EDITEC), auf Deutsch und auf Englisch; sie liegen dem Repository nicht bei. Die Kommentare im Code verweisen auf die deutschen Ausgaben unter `docs/specs/itek-3.5/` und `docs/specs/itek-4.2/`, dort legt man sie lokal ab. Echte Nachrichten von Handelspartnern gehören nach `docs/specs/beispiele/`. Der Ordner `docs/specs/` wird nicht eingecheckt: Die Guides gehören ITEK, die Nachrichten enthalten personenbezogene Daten. Für Tests werden sie anonymisiert nach `tests/fixtures/` übernommen.

## Lizenz

MIT, siehe [LICENSE](LICENSE).

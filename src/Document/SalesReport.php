<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Document;

/** Sales report (SLSRPT): what a wholesaler sold, per sales location and article, for the manufacturer. ITEK 4.2 only. */
final class SalesReport
{
    /**
     * @param string              $name             what the report is called; text, cut to 35 characters, mandatory
     * @param ?Date               $periodFrom       start of the reporting period
     * @param ?Date               $periodTo         end of the reporting period
     * @param ?Party              $supplier         the manufacturer; mandatory, with its id
     * @param ?Party              $buyer            the wholesaler; mandatory, with its id
     * @param list<SalesLocation> $locations
     * @param ?string             $totalRevenue     decimal string
     * @param ?string             $totalSalesVolume decimal string
     */
    public function __construct(
        public string $number,
        public Date $date,
        public string $name,
        public SalesReportType $type = SalesReportType::Report,
        public SalesReportFunction $function = SalesReportFunction::Original,
        public ?Date $periodFrom = null,
        public ?Date $periodTo = null,
        public ?Party $supplier = null,
        public ?Party $buyer = null,
        public array $locations = [],
        public ?string $totalRevenue = null,
        public ?string $totalSalesVolume = null,
    ) {
    }
}

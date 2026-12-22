# Changelog

All notable changes to this library are listed here. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/); the versions follow [Semantic Versioning](https://semver.org) as the [README](README.md#versioning) describes it.

## [1.2.0] - 2026-12-22

### Added

- `Invoice::cashDiscountableAmount`: the amount the cash discount is taken from. ITEK 4.2 writes it as `MOA+109` in the totals, after `MOA+9`, and reads it back. The validator of GSH rejects an invoice with a cash discount (`PAT+22`) whose totals lack it. ITEK 3.5 does not transmit it.

## [1.1.0] - 2026-12-07

### Added

- `Invoice::taxAmount`: the VAT of the whole invoice. ITEK 4.2 writes it as `MOA+124` in the totals, between `MOA+125` and `MOA+9`, and reads it back. The validator of the GC group rejects an invoice whose totals lack it. ITEK 3.5 does not transmit it.

## [1.0.0] - 2026-12-04

First public release.

### Added

- Writing and reading of ORDERS, ORDRSP, DESADV and INVOIC in the profiles ITEK 3.5 and ITEK 4.2.
- Writing and reading of RETANN, RETINS, REMADV, INVRPT and SLSRPT in ITEK 4.2.
- Message types and profiles of your own through `MessageTranslator` and `Profile`.

[1.2.0]: https://github.com/duesentrieb26/php-edifact/releases/tag/1.2.0
[1.1.0]: https://github.com/duesentrieb26/php-edifact/releases/tag/1.1.0
[1.0.0]: https://github.com/duesentrieb26/php-edifact/releases/tag/1.0.0

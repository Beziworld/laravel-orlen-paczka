# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.1.0] - 2026-12-08

### Added

- `OrlenPaczka::fake()` with `assertSent()`, `assertNotSent()`, `assertSentCount()`, `assertNothingSent()`,
  `assertShipmentCreated()`, `assertLabelRequested()` and `assertPickupOrdered()` for application tests.
- Retries of connection errors, HTTP 429 and 5xx responses of read-only operations with an exponential delay
  (`orlen-paczka.retry`); registering and cancelling parcels, pickups and protocols are never retried.
- Optional request logging to a log channel without bodies or credentials (`orlen-paczka.log.channel`).
- `orlen-paczka:ping` command and an ORLEN Paczka section in `php artisan about`.
- `orlen-paczka:track` command and `ShipmentStatusChanged` event for status tracking by polling, with an optional
  resolver of parcel codes (`orlen-paczka.tracking.resolver`).

## [1.0.0] - 2026-11-04

### Added

- Initial release.

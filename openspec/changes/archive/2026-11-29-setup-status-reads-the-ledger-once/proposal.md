# Proposal: setup-status-reads-the-ledger-once

## Summary

A set's installed version is read from the shipped-configuration ledger once per request, not once per caller.

## Why

`GET /api/setup/status` (fetched on every dossiq page load) builds the package catalogue twice: once for the case-type cards and once to tell whether that step is decided. Each catalogue asks the ledger for the installed version of every shipped package (13 OpenRegister reads), so the request made 26 ledger reads and answered in ~150-170 ms alone on the sandbox reference stack, over the 100 ms API rule (ADR-124).

## What changes

- `ShippedConfigurationService::installedVersion()` remembers each set's version for the request; every ledger write (`writeStamp`, the only write path) forgets them, so an install in the same request is seen.
- Reference stack (nginx, php-fpm 8.3 + opcache, MariaDB, APCu, Redis; NC 34.0.6; demo seed), median of 15, 2 interleaved rounds: setup/status 147/148 -> 127/133 ms; the second catalogue (steps) 21-31 -> 3.5-6.5 ms.

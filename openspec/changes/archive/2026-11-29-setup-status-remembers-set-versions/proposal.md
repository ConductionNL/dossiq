# Proposal: setup-status-remembers-set-versions

## Summary

The installed version of every shipped set is kept across requests, not only within one, until dossiq writes its shipped-configuration ledger again.

## Why

`GET /api/setup/status` is fetched on every dossiq page load and stays at ~125 ms on the sandbox reference stack (floor 44 ms), over the 100 ms API rule (ADR-124). Of that, 34-48 ms is the first `installedVersion()` ask: one whole-ledger read (239 rows, 7 sets) through OpenRegister's full search and render, for 7 version strings that only change when a package is installed (PERF-HANDOFF perf-K2 2026-11-29T23:15Z). An `_fields` read does not help: it takes the full per-row render as well.

## What changes

- `InstalledSetVersions` keeps a complete whole-ledger read in the distributed cache for 5 minutes, per reader (the ledger is read with the reader's rights), under a generation token.
- Every ledger write (`ShippedConfigurationService::writeStamp()`, the only write path) replaces the token before and after the write, so the next request on any server reads the ledger again, and a read that ran during a write is kept under the old token where nobody asks for it.
- A ledger row changed outside dossiq (OpenRegister's own screens or API) is seen within the 5-minute lifetime.
- Without a cache backend (`NullCache`) or without injection (unit tests, CLI), behaviour is the per-request memo of `setup-status-reads-the-ledger-once`.

---
kind: config
---

# Proposal: handelsregister-queue-team-reads-every-case-type

## Why

The KvK work queue board (DqWorkQueue, "Werkvoorraad Handelsregister") shows the registration team every open Handelsregister case: UBO filings, annual accounts, shielding, deregistration. On the demo the registration user saw 9 of 17 cases, and a company page showed "Zaken 0" for a company whose cases sit with the UBO team (board comparison 1 Dec 2026, lane DQ items 3 and 5). Case access already follows the case type's handling teams (`handling.defaultGroup` plus `handling.teams`, REQ-ACC-10), published onto the case schema by `CaseTeamAccessProjector`. The KvK packages only declared the specialist team.

## What changes

- Configuration only. The Handelsregister package generator (`scripts/packages/handelsregister/kvklib.py`) declares `handling.teams: ["kvk-registratie"]` on every case type whose own team is another one. Regenerated: `handelsregister-mutaties`, `handelsregister-kwaliteit`.
- No PHP or JS change: the generic `handling.teams` mechanism does the work.

## Decisions to confirm

- The registration team reads and updates every Handelsregister case type, including shielding (afscherming) and a director ban (bestuursverbod). The board shows shielding in the registration queue; the ban follows for consistency. A package can narrow it per case type with `teams` in its spec.

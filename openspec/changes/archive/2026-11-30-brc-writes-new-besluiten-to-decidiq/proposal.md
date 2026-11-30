---
kind: code
---

# Proposal: brc-writes-new-besluiten-to-decidiq

## Why

decidiq's Decision holds every BRC Besluit field (decidiq change
`the-decision-carries-the-brc-besluit-fields`). Since
`the-besluit-resolves-to-decidiqs-decision` (archived 2026-09-09) a fresh
install of dossiq already serves the BRC from decidiq's `decision` schema
(REQ-BRC-020), and `occ dossiq:migrate-besluiten` moves an instance on request
(REQ-BRC-021).

An instance that still has its own `decision_schema` keeps writing NEW besluiten
there. So two stores keep growing: dossiq's own `decision` and decidiq's
register. Ruben's decision of 29 Nov 2026 (FINISH-ORDER.md DECISIONS, "two
besluit stores", option (a)): dossiq writes new besluiten into decidiq's
register and reads both stores, decidiq first. Existing dossiq besluiten stay
where they are; nothing is moved or deleted.

## What changes

1. `BrcController` create (`besluiten`) writes the besluit into decidiq's
   `decision` schema whenever decidiq is installed and carries it, also when a
   local `decision_schema` is configured. The write goes through the existing
   delegation seam (`ContractDecisionDelegationService`), so the mandate check
   and the fail-closed rule (REQ-PDCD-002) hold for BRC writes too. The case
   sync (brc-006) keeps working on the new record.
2. Show, index, update, patch, destroy and the audit trail read decidiq's
   register first and fall back to the local `decision_schema` for a UUID that
   is not there. Index merges both, decidiq first, without duplicates
   (a besluit migrated with `externalReference` `dossiq:<uuid>` counts once).
3. Without decidiq (or without its schema), every route behaves as today on the
   local schema.

## Not in this change

- Moving or retiring dossiq's own `decision` schema and its rows. That stays a
  separate decision for Ruben (a runbook step, not built). REQ-BRC-021's
  `migrate-besluiten` command is unchanged and remains the only way rows move.

## Rollback

Revert the commit; the local schema still holds every besluit written before,
and the ones written to decidiq stay readable there.

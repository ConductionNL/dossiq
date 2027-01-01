---
status: done
status-note: Synced 2026-11-24 from the archived change screens-round12-domain-lists.
---
# domain-lists Specification

## Purpose
Lists the boards DqPrivacy and DqContracts draw over existing records: the open data subject requests (cases carrying `dataSubjectRequestType`), and the municipality's supplier contracts and suppliers, as configured index pages with no procedure code.

## Requirements

### Requirement: Open data subject requests have a list of their own (REQ-DL-1)

The manifest page `PrivacyRequests` (route `/privacy/requests`, type `index`,
register `dossiq`, schema `case`) SHALL list the cases whose
`dataSubjectRequestType` is inzage, correctie or verwijdering, with quick
filters per kind, the received date, the term, the status and the handler. A
row SHALL open `CaseDetail`.

#### Scenario: An erasure request is listed under its kind
@e2e exclude covered by tests/vitest/listViewOverrides.spec.js::has the notice, the kind chips and the Kind and Term columns and tests/vitest/listViewOverrides.spec.js::locks the list to the request kinds (vitest)

- **GIVEN** a case with `dataSubjectRequestType` verwijdering
- **WHEN** you open the data subject requests and pick Erasure
- **THEN** the list SHALL show that case and no inzage or correctie case

### Requirement: Contracts are listed with where they stand (REQ-DL-2)

The manifest page `Contracts` (route `/procurement/contracts`, schema
`supplierContract`) SHALL list each contract with its supplier, value, end
date and `status`, with quick filters All, Active, Expires within 6 months
(`renewalWarning`) and Decision needed (a renewal or termination decision
pending). `supplierContract.status` SHALL be one of active,
renewal-decision, termination-decision and ending.

#### Scenario: A contract waiting on a renewal decision
@e2e exclude a manifest declaration read; covered by tests/vitest/contractsDecisionNeeded.spec.js ('has a Decision needed chip that selects both pending decision statuses', 'selects a contract with status renewal-decision, and no active one', 'names the chip "Besluit nodig" in Dutch', 'says that renewing and ending are decisions dossiq asks decidiq for') (vitest)

- **GIVEN** a contract with status renewal-decision
- **WHEN** you open Contracts and pick Decision needed
- **THEN** the list SHALL show that contract under the chip "Besluit nodig", as the board DqContracts draws it
- **AND** the list SHALL say that renewing and ending are decisions dossiq asks for in decidiq

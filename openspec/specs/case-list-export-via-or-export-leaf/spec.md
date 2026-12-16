# case-list-export-via-or-export-leaf Specification

## Purpose
Export the Cases list from a menu on the page, with the export itself done by OpenRegister's export leaf.
## Requirements
### Requirement: Export menu on the Cases page

The `Cases` index page SHALL render an "Export" actions menu (via `actionsComponent`) offering "Export as CSV" and "Export as Excel".

#### Scenario: Export menu visible

- **GIVEN** a user opens the Cases page
- **THEN** the page header shows an Export menu with CSV and Excel entries

@e2e exclude Requires a live OR-manifest-rendered Cases page; component rendering is asserted by vitest mount test, URL construction by unit test. Live-verify deferred to the deploy checklist because the shared dev instance serves a different checkout.

### Requirement: Export delegates to the OR export leaf

Choosing an export format SHALL navigate the browser to the OpenRegister export endpoint `/apps/openregister/api/objects/dossiq/case/export` with `format=csv` or `format=excel`, passing the current route query through as filter parameters. Dossiq SHALL NOT serialize CSV/Excel itself.

#### Scenario: CSV export URL

- **GIVEN** the Cases page is open with route query `?status=open`
- **WHEN** the user clicks "Export as CSV"
- **THEN** the browser requests `/apps/openregister/api/objects/dossiq/case/export?format=csv&status=open`
- **AND** the response is a `text/csv` download produced by openregister as the current user (OR pipeline enforces access)

@e2e exclude URL construction covered by vitest unit test; the endpoint itself is owned and tested by openregister.

#### Scenario: Excel export URL

- **GIVEN** the Cases page is open with no active filters
- **WHEN** the user clicks "Export as Excel"
- **THEN** the browser requests `/apps/openregister/api/objects/dossiq/case/export?format=excel`

@e2e exclude Same rationale as CSV scenario.

### Requirement: The exports area shows how often each export was downloaded (REQ-CRS-37)

Each export in the exports area SHALL show how many times it was downloaded. A download SHALL raise that count by one.

Rows: `10.7` (dossiq matrix).

#### Scenario: A second download
@e2e exclude provided by OpenRegister's exports area, not a dossiq screen; verified live 2 Dec 2026 (tasks.md 1.19): downloadCount 0, then 1, then 2
- **GIVEN** an export downloaded once
- **WHEN** a user downloads it again
- **THEN** the exports area shows 2 downloads

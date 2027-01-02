# end-of-day-manifest Specification

## Purpose
Dossiq no longer keeps an end-of-day page. Closing the day moved to Humaniq's close-day page, which builds the day from what the reader actually touched, cases included (see Humaniq's day-timeline spec). This spec keeps what dossiq still owes: the old address and the menu entry lead there, and are absent without Humaniq. The earlier requirements (server-side day lists, row meta lines, the manifest page) were retired with the page, the controller and the services; the change `end-of-day-manifest` (archived 2026-10-30) describes them.

## Requirements

### Requirement: The old end-of-day address leads to Humaniq's close-day page

Opening `/apps/dossiq/end-of-day`, or the "Close the day" menu entry, SHALL take the reader to `/apps/humaniq/mijn/dag-afsluiten` when Humaniq is installed and enabled. The menu entry SHALL be hidden when Humaniq is not installed, and the old address SHALL then open the dashboard.

#### Scenario: The old page redirects
@e2e exclude covered by tests/vitest/endOfDayRedirect.spec.js (vitest: the route leaves for the Humaniq page when Humaniq is installed); the browser navigation itself needs both apps on a stack

- **GIVEN** Humaniq is installed and enabled
- **WHEN** someone opens `/apps/dossiq/end-of-day` or its menu entry
- **THEN** they land on `/apps/humaniq/mijn/dag-afsluiten`

#### Scenario: No Humaniq
@e2e exclude covered by tests/vitest/endOfDayRedirect.spec.js (vitest: without Humaniq the route goes to the dashboard and does not leave the app); the menu entry's `visibleIf` is the library's rule

- **GIVEN** an instance without Humaniq
- **WHEN** a case worker uses dossiq
- **THEN** there is no "Close the day" menu entry and no broken link
- **AND** `/apps/dossiq/end-of-day` opens the dashboard

### Requirement: Case notes are written on the case

Dossiq SHALL hold no end-of-day note store. A reader writes what happened on a case on the case itself, which Humaniq's close-day row links to.

#### Scenario: A row opens the case
@e2e exclude Humaniq's row link is Humaniq's to prove (its close-day page); dossiq's case page already takes notes and is covered by its own specs.

- **GIVEN** a case row on Humaniq's close-day page
- **WHEN** the case worker opens the row's link
- **THEN** the case opens in dossiq, where they write their note as on any case

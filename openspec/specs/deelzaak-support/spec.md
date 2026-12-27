---
status: done
---

## Purpose

Provide deelzaak (sub-case) support in Dossiq: creating sub-cases from a parent case, listing them on the parent detail, parent breadcrumb navigation, progress roll-up, case-list count badges, and deletion protection. Maps to the ZGW `hoofdzaak` / `deelzaken` relations on the Zaak resource.

The deelzaak UI panel, sub-case create flow, parent breadcrumb, count badge, and orphan-deletion protection are all built: the `case-sub-cases` **object-list widget on `CaseDetail`** (the "Sub-cases section" the requirement below mandates), the parent-scoped `DeelzaakList` / `DeelzaakDetail` pages at `/cases/:id/deelzaken`, the `subCaseCount` column formatter, and `DeelzaakDeleteWarningModal`. UI scenarios are exercised by `tests/e2e/spec-coverage/deelzaak-support.spec.ts`; the ZGW `hoofdzaak`/`deelzaken` API response shape is verified at the integration tier (Newman ZGW collection), not via Playwright.

> **Corrected 2026-08-24.** This paragraph previously read "manifest Sub-cases
> **tab** → DeelzaakList/DeelzaakDetail". No such tab has ever existed: the
> manifest declares `DeelzaakList` as a `type: "custom"` **page** bound to
> `/cases/:id/deelzaken` (its `_note` explains why — a standard list type
> cannot express the parent-route binding plus the parent-context header), and
> `CaseDetail` carried only the `case-kpis-sub-cases` **count**, never a
> listing. So the normative requirement below — "the case detail view SHALL
> display a 'Sub-cases' section" — was **not implemented**, while this
> paragraph asserted it was.
>
> The e2e suite inherited the error: `deelzaak-support.spec.ts` hunts for
> `getByRole('tab', { name: /Sub-cases|Deelzaken/i })` and, on not finding one,
> skipped all five of its tests with *"Sub-cases tab not present in the
> deployed build (deploy mismatch)"* — a deployment excuse for a surface no
> build ever had. Three artefacts, three different stories.
>
> Resolved by implementing the requirement (`case-sub-cases` on `CaseDetail`)
> rather than by weakening it.

## Requirements

### Requirement: Sub-case creation from parent case

The system SHALL allow users to create a sub-case (deelzaak) from a parent case's detail view.

**Feature tier**: V1 The sub-case MUST have its `parentCase` field set to the parent case's UUID. The case type selection MUST be restricted to types listed in the parent case type's `subCaseTypes` array. Maps to ZGW `hoofdzaak` field on the Zaak resource.

#### Scenario: Create sub-case from parent case detail
@e2e exclude covered in part by tests/vitest/subCaseCreateModalMounted.spec.js::'reads the parent, its type and the case types, and offers only the allowed ones' (vitest) and tests/Unit/Service/SubCaseCreateAndCountTest.php::testAllowedSubCaseIsDerivedWithItsCaseType (phpunit): the dialog offers only the case types the parent's type lists, and the server derives the child with the chosen case type, ignoring a spoofed one. Not tested: the dialog title, the button on the case detail page, or `parentCase` on the stored child

- **WHEN** user views case "Omgevingsvergunning Keizersgracht 100" which has case type "Omgevingsvergunning" with `subCaseTypes` containing ["Bouwvergunning", "Milieuvergunning"]
- **AND** user clicks "Create Sub-case"
- **THEN** the system MUST open the case creation dialog with title "Create Sub-case"
- **AND** the case type dropdown MUST only show "Bouwvergunning" and "Milieuvergunning"
- **AND** on submit, the created case MUST have `parentCase` set to the parent case's UUID

#### Scenario: Sub-case creation blocked when parent has no sub-case types
@e2e exclude covered in part by tests/vitest/subCaseCreateModalMounted.spec.js::'shows the empty state when the parent type allows no sub-case types' (vitest) and tests/Unit/Service/SubCaseCreateAndCountTest.php::testRefusedSubCaseIsNotDerived ('empty allow-list', phpunit): the dialog shows its empty state and the server refuses with `case_type_not_allowed`. Not tested: that the Create Sub-case button is hidden on the case detail page

- **WHEN** user views a case whose case type has an empty `subCaseTypes` array
- **THEN** the "Create Sub-case" button MUST NOT be visible

#### Scenario: Sub-case creation blocked when parent case is closed
@e2e exclude covered in part by tests/vitest/subCaseCreateModalMounted.spec.js::'refuses a sub-case under a sub-case, and under a closed case, without a create button' (vitest) and tests/Unit/Service/SubCaseCreateAndCountTest.php::testRefusedSubCaseIsNotDerived ('parent closed', phpunit): a closed parent gets no create button in the dialog and the server refuses with `parent_closed`. Not tested: the button on the case detail page

- **WHEN** user views a case that has an `endDate` set (case is closed)
- **THEN** the "Create Sub-case" button MUST NOT be visible

#### Scenario: Sub-case of sub-case is prohibited
@e2e exclude covered in part by tests/vitest/subCaseCreateModalMounted.spec.js::'refuses a sub-case under a sub-case, and under a closed case, without a create button' (vitest) and tests/Unit/Service/SubCaseCreateAndCountTest.php::testRefusedSubCaseIsNotDerived ('parent is itself a sub-case', phpunit): a sub-case gets no create button in the dialog and the server refuses with `grandparenting_forbidden`. Not tested: the button on the case detail page

- **WHEN** user views a case that has a non-null `parentCase` (it is itself a sub-case)
- **THEN** the "Create Sub-case" button MUST NOT be visible

### Requirement: Sub-cases section on parent case detail

The case detail view SHALL display a "Sub-cases" section

**Feature tier**: V1 listing all cases whose `parentCase` references the current case. The section MUST show each sub-case's title, status, assignee, and deadline. Maps to ZGW `deelzaken` on the Zaak resource.

#### Scenario: Parent case shows sub-cases list

- **WHEN** user views case "Omgevingsvergunning Keizersgracht 100" which has 3 sub-cases
- **THEN** the case detail MUST display a "Sub-cases" section
- **AND** the section MUST list all 3 sub-cases with title, current status, assignee, and deadline
- **AND** each sub-case title MUST be a clickable link navigating to the sub-case detail

#### Scenario: Parent case with no sub-cases shows empty state

- **WHEN** user views a case that has no sub-cases but whose case type has `subCaseTypes` configured
- **THEN** the "Sub-cases" section MUST display an empty state message: "Nog geen deelzaken." (No sub-cases yet), as board DqCaseRelated draws it
- **AND** the "Create Sub-case" button MUST be visible

#### Scenario: Case without sub-case type support hides section

- **WHEN** user views a case whose case type has an empty `subCaseTypes` array
- **THEN** the "Sub-cases" section MUST NOT be rendered

@e2e exclude Not implemented, so nothing can observe it passing. A manifest widget has no conditional-visibility key, so `case-sub-cases` renders on every case detail; a case typed with an empty `subCaseTypes` shows the section's empty state instead of no section. `deelzaak-support.spec.ts` cited this scenario on an assertion reading `expect(hasTable || hasEmpty).toBeTruthy()`, which passes precisely when the requirement is violated. Restore the citation once the renderer supports conditional visibility (see the note below).

> **NOT YET IMPLEMENTED, and recorded here rather than quietly dropped.** The
> two scenarios above are satisfied by the `case-sub-cases` object-list widget
> added to `CaseDetail`; this third one is not. A manifest widget has no
> conditional-visibility key — there is no `visibleWhen` / `showWhen` /
> `condition` anywhere in this app's manifest, and the renderer offers none —
> so a declarative widget cannot hide itself based on the parent case type's
> `subCaseTypes`. What a reader sees instead is the widget's empty state
> ("No sub-cases yet") on a case type that can never have sub-cases.
>
> Closing this needs one of: a conditional-visibility capability in the shared
> manifest renderer (the general fix, useful well beyond deelzaken), a bespoke
> `type: "custom"` widget for this one section, or an amendment agreeing that
> an empty state is acceptable here. That is a product call, not something to
> settle by editing the requirement to match what shipped.

### Requirement: Parent case breadcrumb navigation

When viewing a sub-case (a case with a non-null `parentCase`), the system SHALL add the parent case's number to

**Feature tier**: V1 the case page's trail under the title (case-dashboard-view REQ-CDV-15), between "Alle zaken" and the sub-case's own number, as a link back to the parent case. The trail follows board DqCase's pattern; it never repeats a case title.

#### Scenario: Sub-case shows its parent in the trail

- **WHEN** user views sub-case 2026-0091 "Bouwvergunning Keizersgracht 100" which has `parentCase` pointing to case 2026-0090 "Omgevingsvergunning Keizersgracht 100"
- **THEN** the trail under the title MUST read "Alle zaken / 2026-0090 / 2026-0091"
- **AND** the parent's number in the trail MUST be a clickable link navigating to the parent case detail

#### Scenario: Top-level case has no parent in the trail

- **WHEN** user views a case with `parentCase` equal to null
- **THEN** the trail MUST read "Alle zaken / <case number>" with no parent between them

### Requirement: Sub-case progress roll-up on parent case

The parent case detail SHALL display a progress indicator

**Feature tier**: V1 summarizing sub-case completion status. The indicator MUST show the count of completed sub-cases vs total (e.g., "3/5 completed").

#### Scenario: Roll-up shows completion progress

- **WHEN** user views a parent case with 5 sub-cases, 3 of which have an `endDate` set
- **THEN** the sub-cases section header MUST display "Sub-cases (3/5 completed)"

#### Scenario: Roll-up with no completed sub-cases

- **WHEN** user views a parent case with 2 sub-cases, none of which have an `endDate` set
- **THEN** the sub-cases section header MUST display "Sub-cases (0/2 completed)"

### Requirement: Sub-case count in case list

The case list view SHALL display a sub-case count badge for cases that have one or more sub-cases. Cases with zero sub-cases MUST NOT show a badge. The counts MUST be loaded in a single batch query per list page, not one request per row. Dossiq's case list is manifest-driven (CnIndexPage), so the badge is implemented as a column with a `subCaseCount` formatter backed by the deelzaak store; sub-cases themselves (cases with a non-null `parentCase`) never show a badge.

#### Scenario: Case list shows sub-case count

- **WHEN** user views the case list containing case "Omgevingsvergunning Keizersgracht 100" with 3 sub-cases
- **THEN** the case row MUST display a badge or indicator showing "3 deelzaken"

#### Scenario: Case without sub-cases has no badge

- **WHEN** user views the case list containing case "Klacht behandeling" with 0 sub-cases
- **THEN** the case row MUST NOT display a sub-case badge

#### Scenario: Sub-case counts batch-loaded per page
@e2e exclude covered by tests/Unit/Service/SubCaseCreateAndCountTest.php::testCountsBucketOneSearchByParent (phpunit): one search for the page's parent ids, bucketed by parent, with an id that has no sub-cases counting zero

- **WHEN** the case list renders a page of cases
- **THEN** the sub-case counts MUST be fetched in a single `/api/deelzaken/counts` request, not one request per row
- **AND** the badges MUST update once the batch query resolves

### Requirement: A deelzaak inherits its parent's grants (REQ-DZ-20)

The case schema SHALL declare `parentCase` as its hierarchy edge, so a
grant on a case SHALL reach its deelzaken and their deelzaken without a
second grant. `relatedCases` SHALL NOT be declared as a hierarchy edge.
The inherited grant SHALL carry the parent's verbs and no others.
`CaseAccessGuard` SHALL ask the platform for read and mutation access and
SHALL NOT keep a resolution of its own.

#### Scenario: access to a case reaches its deelzaak
@e2e tests/e2e/deelzaken-inherit-the-parent-grants.spec.ts

- **GIVEN** a case with a deelzaak and a deelzaak of that deelzaak
- **AND** a colleague granted read on the case only
- **WHEN** the colleague opens the deepest deelzaak
- **THEN** it SHALL be readable

#### Scenario: read does not become write
@e2e tests/e2e/deelzaken-inherit-the-parent-grants.spec.ts

- **GIVEN** the same colleague with read on the parent
- **WHEN** they try to change a field on the deelzaak
- **THEN** the write SHALL be refused

#### Scenario: removing the grant on the parent removes it below
@e2e tests/e2e/deelzaken-inherit-the-parent-grants.spec.ts

- **GIVEN** the same colleague reading the deelzaak through the parent
- **WHEN** the grant on the parent is removed
- **THEN** the deelzaak SHALL no longer be readable by them

#### Scenario: a related case is not a parent

- **GIVEN** two cases linked through `relatedCases` and a grant on one
- **WHEN** the holder opens the other
- **THEN** access SHALL be refused

### Requirement: The case says where access came from (REQ-DZ-21)

A case opened through a grant inherited from an ancestor SHALL name the
case that granted it. The Sharing tab of a case that has deelzaken SHALL
state that a share reaches them, before the share is made.

#### Scenario: the handler can see why a colleague is there
@e2e tests/e2e/deelzaken-inherit-the-parent-grants.spec.ts

- **GIVEN** a deelzaak a colleague reads through a grant on its parent
- **WHEN** a handler opens the deelzaak's access information
- **THEN** the colleague SHALL be listed with the parent case named as the source

#### Scenario: sharing a parent warns first
@e2e tests/e2e/deelzaken-inherit-the-parent-grants.spec.ts

- **GIVEN** a case with two deelzaken
- **WHEN** a handler opens the Sharing tab
- **THEN** it SHALL state that a share reaches the deelzaken

### Requirement: Many sub-cases are detached outside the request (REQ-DZ-22)

Detaching every sub-case of a parent (`POST /api/deelzaken/{caseId}/unlink`) SHALL save each sub-case
in the request only while the parent has at most `SubCaseUnlinkJob::SYNC_LIMIT` (25) sub-cases. A
parent with more SHALL have the unlink queued as `SubCaseUnlinkJob`, run as the background service
account, and the endpoint SHALL answer 202 with `queued: true` and the number waiting (#793). The
parent SHALL NOT be deletable while any sub-case still names it.

#### Scenario: A parent with many sub-cases is unlinked by a job
@e2e exclude covered by tests/Unit/Controller/SubCaseUnlinkControllerTest.php::testALargeUnlinkIsQueued and tests/Unit/BackgroundJob/SubCaseUnlinkJobTest.php::testTheRunDetachesTheSubCasesAsTheServiceAccount (phpunit)

- **GIVEN** a parent case with 30 sub-cases and a caller who may handle it
- **WHEN** the caller asks to unlink its sub-cases
- **THEN** the endpoint SHALL answer 202 with `queued: true` and `total` 30, without saving a sub-case in the request
- **AND** the queued job SHALL detach the sub-cases as the background service account

#### Scenario: A parent with few sub-cases is unlinked in the request
@e2e exclude covered by tests/Unit/Controller/SubCaseUnlinkControllerTest.php::testASmallUnlinkStaysInTheRequest (phpunit)

- **GIVEN** a parent case with 3 sub-cases
- **WHEN** the caller asks to unlink its sub-cases
- **THEN** the endpoint SHALL detach them in the request and answer 200 with `complete: true`

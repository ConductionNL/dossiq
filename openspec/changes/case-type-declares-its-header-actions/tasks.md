# Tasks: case-type-declares-its-header-actions

### Task 1: The case page reads the case type's header row
- **spec_ref**: `openspec/changes/case-type-declares-its-header-actions/specs/case-type-header-actions/spec.md#requirement-a-case-type-declares-the-header-row-of-its-cases`
- **files**: `src/manifest.json` (CaseDetail header), nextcloud-vue CnDetailPage (`headerActionsFrom`), `lib/Settings/register.d` (caseType schema: `headerActions`, `primaryAction`)
- [x] The caseType schema declares `headerActions` (array of strings) and `primaryAction` (string); schema version bumped (register.d/90-case-type-header-actions.json, caseType 1.52.0; tests/Unit/Settings/CaseTypeHeaderActionsTest.php)
- [x] The case page orders and promotes header actions from `@context.caseType.headerActions` / `primaryAction`; without them the row is unchanged
  - `src/menu-layout.simple.json` CaseDetail: `quickActionsFrom: [@context.caseType.headerActions, @context.caseType.quickActions]`, `primaryActionFrom: @context.caseType.primaryAction`; nextcloud-vue raised to ^2.213.0, the first release with both (nextcloud-vue#2318).
- [x] An id the page does not declare, or whose `visibleWhen` fails, is left out
  - nextcloud-vue CnDetailPage `effectiveQuickActions` / `recordPrimary` keep only declared `headerActions` ids, and `stagePrimary` takes the named primary only while its `visibleWhen` shows it.
- [x] Test: vitest over the manifest and a library test for the ordering and the primary button
  - `tests/vitest/caseTypeHeaderActions.spec.js` over the assembled manifest; the library tests ship with nextcloud-vue#2318 (CnDetailPage suites).

### Task 2: The shipped complaint and grant case types declare their rows
- **spec_ref**: `openspec/changes/case-type-declares-its-header-actions/specs/case-type-header-actions/spec.md#requirement-the-shipped-complaint-and-grant-types-declare-the-boards-rows`
- **files**: the register seed of the complaint and subsidie case types
- [x] Complaint: schedule-hearing, edit, record-finding (primary)
  - Record finding per decision 2026-11-30T07:41Z option (b): a finding is its own record on the case (`finding` schema, `lib/Settings/register.d/90-case-finding.json`: verdict, verdictLabel, motivation, recordedBy, recordedAt); the case type declares the verdicts (`caseType.findingVerdicts`, caseType 1.53.0) and the server refuses any other; the result is still picked at close. `GET|POST /api/cases/{caseId}/findings` (`CaseFindingController`, `FindingRecorder`), header action `record-finding` (`RecordFindingDialog`, shown when the case type declares verdicts). The Oordeel card reads the newest finding: an overview section may name a `record` schema (`caseOverviewSections.js` `recordSchemasOf`, `CaseOverviewSections.vue` `loadRecords`). Schedule hearing is `session-schedule`; Edit is the page's own button. `klacht-behandeling` (seed 1.4.0): `headerActions: [session-schedule, record-finding]`, `primaryAction: record-finding`, verdicts upheld / partly-upheld / dismissed.
  - Tests: `tests/Unit/Service/Finding/FindingRecorderTest.php`, `tests/Unit/Controller/CaseFindingControllerTest.php`, `tests/vitest/caseTypeHeaderActsPayAdvanceRecordFinding.spec.js` (dialog, record section, shipped row).
- [x] Grant: pay-advance, amend-decision, edit, adopt (primary)
  - Adopt is `grant-settle`, the primary (`lib/Settings/packages/subsidie/case-type.json`). Pay advance per decision 2026-11-30T07:41Z option (a): `PaymentScheduleRaiser::advanceNext()` raises the case's next open instalment now through `PayoutRequester`, the daily job's idempotent path (the payable id is written back, so `RaiseDuePayments` skips it); `POST /api/cases/{caseId}/payment-schedule/advance` (`PaymentScheduleController::advance`, mutation access, 409 when nothing is open), header action `pay-advance` (`GrantPayAdvanceDialog`). Amend decision per option (b): left out of the row until decidiq owns besluit amendments (brc-writes-new-besluiten-to-decidiq); the DqSubsidie board amendment is queued for the design-system. Edit is the page's own button. Subsidie package 1.13.0: `headerActions: [pay-advance, grant-settle]`.
  - Tests: `PaymentScheduleRaiserTest::testAnAdvance*`, `::testTheDailyRunDoesNotRaiseAnAdvancedInstalmentAgain`, `PaymentScheduleControllerTest::testPayingAnAdvance*` and siblings, the vitest file above.
- [x] Test: the seed declares only ids the case page declares
  - `tests/vitest/caseTypeHeaderActionsSeed.spec.js` walks every JSON file under `lib/Settings` and fails on any `headerActions`, `primaryAction` or `quickActions` id the assembled CaseDetail page does not declare (seen red with `adopt` in place of `grant-settle`).

### Task 3: Live pass
- [ ] compdiff of DqKlachten and DqSubsidie on the demo stack

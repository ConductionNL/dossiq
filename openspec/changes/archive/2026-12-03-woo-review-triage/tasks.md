# Tasks: woo-review-triage

Wave 3. Rows 19.7, 19.8, 19.9, 19.10, 19.11 and 19.17. Decision D1. Kind: code. Build rules: `openspec/woo-build-rules.md`.

**Do not start before** `woo-request-corpus-collection` and `woo-request-scoped-access` are merged
on `development`. Woo records do not use `x-openregister-hierarchy` (see section 6). A test marked **fails today** must be run on
`origin/development` first and seen red. Build OpenRegister doubles from the real class signatures,
and construct the real OpenRegister event classes in listener tests.

If the change is too large for one PR, sections 1 to 3 (relevance, rules, batches) are the first
PR, sections 4 to 6 the second.


**Decision 182 (10 Oct).** Sections 1 to 5 build the generic document review capability (spec
`specs/document-review/spec.md`, REQ-WRT-001 to REQ-WRT-005), named by what it does: classes in
`lib/Review/`, `DocumentReviewController`, schemas `documentReview`, `triageRule`, `reviewBatch`,
routes `/api/cases/{id}/review/...`. A case type switches it on with `documentReview.enabled`; the
`woo-verzoek` seed sets it (REQ-WRT-W01). The paths and names below were rewritten to the built ones.

## 1. Relevance apart from the verdict

- [x] 1.1 Add schema `documentReview` in `lib/Settings/register.d/87-document-review.json` with the
  REQ-WRT-001 properties; create one per document at the gather add and for documents already on a
  Woo case through a repair step (idempotent). Bump the register version (REQ-WRT-001).
  - unit `tests/Unit/Repair/CreateDocumentReviewsTest.php` `testEveryDocumentGetsOneReview`,
    `testASecondRunCreatesNothing`.
  - Built: schemas in `87-document-review.json` (register 0.20.23, app version bumped), slug map and config
    keys, `lib/Review/DocumentRelevance.php`, repair `lib/Repair/CreateDocumentReviews.php` with
    `CreateDocumentReviewsTest` (`testEveryAssessedDocumentGetsOneInScopeReview`, `testASecondRunCreatesNothing`).
    The repair marks documents that already carry a verdict in scope (a verdict is a reviewer's judgement that
    the document is about the request); without that, every existing Woo case would block on unmarked documents.
    Open: "create one per document at the gather add" belongs in the add that lane L9 builds
    (`woo-requests-gather-documents-from-sources`). Until then a document without a review reads as unmarked,
    which is the same state the add would write.
  - Built (pass 3): the gather add (`DisclosureGatherAdd::addPicks()`, landed with
    `woo-requests-gather-documents-from-sources`) opens one unmarked review per added document through
    `ReviewWrites::openReviews()`, only on a case type with `documentReview.enabled`, keeping a review a document
    already has, and reconciles the case once in the same request (6.2). A review that cannot be written leaves the
    document added and is logged. Tests: `DisclosureGatherAddTest::testEveryAddedDocumentGetsAnUnmarkedReview`,
    `testACaseTypeWithoutDocumentReviewGetsNoReview`, `testAReviewThatCannotBeWrittenLeavesTheDocumentAdded`
    (red with the call removed), `ReviewWritesTest::testAddedDocumentsEachGetOneUnmarkedReview`,
    `testOnlyACaseTypeWithDocumentReviewOpensReviews`.
- [x] 1.2 POST `/api/cases/{id}/review/documents/{documentRef}/relevance` with `{relevance}`, case
  mutation guard. `getOutstanding()` skips out-of-scope documents. The case summary reports the
  three counts (REQ-WRT-001).
  - **fails today**: `tests/Unit/Service/DisclosureDocumentAssessmentServiceTest.php`
    `testAnOutOfScopeDocumentNeedsNoVerdict`, `testUnmarkedDocumentsAreOutstanding`.
  - Through the caller: `tests/Unit/Controller/DocumentReviewControllerTest.php`
    `testTheSummaryReportsRelevanceBesideVerdicts` (the ten-document fixture).
  - `allDocumentsAssessed()` now means every in-scope document has a verdict and none is unmarked.
    Test: `testTheDecisionWaitsForUnmarkedDocuments`.
  - Built: `DocumentReviewController` (relevance, summary; mutation and read guard through `CaseAccessGuard`),
    `lib/Review/ReviewSummary.php`, `DocumentRelevance::outstanding()` behind `getOutstanding()`. The three
    named service tests failed first (class absent); `DocumentReviewControllerTest` also covers the overturned rule
    and `testAUserWithoutAGrantOnTheCaseIsRefused` (6.3 for this controller).

## 2. Rules

- [x] 2.1 Add schema `triageRule` and `lib/Review/TriageRules.php` with
  `apply(string $caseId): array` per REQ-WRT-002. Text conditions read the document's extracted
  text through OpenRegister's text extraction where the document has it; a document without text
  never matches a text condition (REQ-WRT-002).
  - **fails today**: `tests/Unit/Review/TriageRulesTest.php` `testARuleSetsAsideNewsletters`,
    `testTheFirstMatchingRuleDecides`, `testARuleNeverChangesAReviewersMarking`,
    `testAnOverturnRecordsTheRule`, `testADocumentWithoutTextNeverMatchesATextCondition`.
  - Through the caller: `DocumentReviewControllerTest::testApplyAnswersTheCountPerRule`.
  - Built: `lib/Review/TriageRules.php` (forCase with `decided`/`overturned`, save, delete, apply),
    `lib/Review/TriageConditions.php` (the eight conditions checked at save and matched; an unknown fact never
    matches), `lib/Review/DocumentText.php` (OpenRegister's already-extracted text through
    `TextExtractionService::getExtractedText()`, nothing extracted on demand), and
    `CaseDocumentProvenance::mailOf()` for `senderDomain` and the mail date (`provenance.mail`, REQ-WRR-003).
    `custodian` and `sourceSystem` read the provenance (REQ-DPV-001). The five named tests are in
    `TriageRulesTest` (red first: class absent), with provenance/type/date, inactive, refusals, delete and the
    reconcile on create. The controller is its own: `lib/Controller/TriageRuleController.php`
    (`GET|POST /api/cases/{id}/review/triage/rules`, `PUT|DELETE .../rules/{ruleId}`,
    `POST /api/cases/{id}/review/triage/apply`), so `testApplyAnswersTheCountPerRule` is in
    `TriageRuleControllerTest` beside `testAUserWithoutAGrantOnTheCaseIsRefused` (6.3 for this controller).
    `triageRule.conditions` declares its eight properties (schema 1.0.2, register 0.20.31).
    Open: the mail fields are read but not yet written; the gather add parses them in woo-review-reports 3.1.
- [x] 2.2 A `Triage rules` section on the Woo case page with the rules, their conditions and their
  counts, and `src/dialogs/TriageRuleDialog.vue` to add or edit one (REQ-WRT-002).
  - vitest `src/dialogs/__tests__/TriageRuleDialog.spec.js` `testAnEffectIsRequired`.
  - Built to board DqWooReview: the section "Rules for relevant or not" in `DocumentReviewPanel.vue`
    (numbered rules, the conditions as one sentence, the effect, documents decided and overturned, a menu to
    change, switch off or delete; "Apply the rules to N documents" over the unmarked count) and
    `src/dialogs/TriageRuleDialog.vue`. vitest `tests/vitest/triageRuleDialog.spec.js` `testAnEffectIsRequired`
    (the vitest config only collects `tests/vitest/`), and the section in `tests/vitest/documentReview.spec.js`.

## 3. Batches

- [x] 3.1 Add schema `reviewBatch` and POST `/api/cases/{id}/review/batches`. It writes the batch on
  each review, refuses a document in another open batch, and creates a dossiq task through the
  existing task service, assigned to the reviewer (REQ-WRT-003).
  - **fails today**: `tests/Unit/Review/ReviewBatchesTest.php` `testEachBatchGetsATaskForItsReviewer`,
    `testADocumentCannotBeInTwoOpenBatches`, `testABatchByFilterTakesTheMatchingDocuments`.
  - Through the caller: `DocumentReviewControllerTest::testCreateBatchRefusesWithoutMutationAccess`.
  - Built: `lib/Review/ReviewBatches.php` (select, taken, create, forCase) with `ReviewBatchesTest`
    (the three named tests plus closed-batch release, unknown filter, incomplete batch, engine refusal, progress);
    `DocumentReviewController::createBatch` (201, 409 with `taken` naming the batch, mutation guard) and `::batches`
    (read guard, progress assessed of total), routes `GET|POST /api/cases/{id}/review/batches`. The task goes through
    `EngineTaskGateway::mirrorImport()` with `metadata.dossiq.kind` `review-batch`.
    The filter now takes `rule` and the provenance fields `custodian`, `sourceSystem`, `source` through
    `lib/Review/BatchSelection.php` (`BatchSelectionTest`; `ReviewBatchesTest::testABatchByCustodianTakesThatCustodiansDocuments`);
    `ReviewBatchDialog.vue` offers them (`tests/vitest/reviewBatchDialog.spec.js`). An unknown field is still refused.
- [x] 3.2 A `Batches` section on the case page with assignee and progress (REQ-WRT-003).
  - `npm run check:manifest` exits 0.
  - Built to board DqWooReview (design-system #191): `src/components/case/DocumentReviewPanel.vue` (registry
    type `document-review`, a `Review` tab beside Files in the case manifest) with the sections Where the review
    stands (the four tiles and the unseen-pages notice), Stopping rule and how much was found, Batches and reviewers,
    and What is still open; `src/dialogs/ReviewBatchDialog.vue` makes a batch. On a case whose case type does not
    set `documentReview.enabled` it says so in one sentence (the summary now answers `enabled` and `unseen`).
    vitest `tests/vitest/documentReview.spec.js`; `check:manifest` 0.

## 4. Review depth

- [x] 4.1 Add `reviewDepth` to the case type's `documentReview` block (decision 182: the depth is
  case-type configuration, no longer `wooRequestConfiguration`). Batch creation sets `depth` and
  `pagesRequired` per review, sampling with a seeded generator whose seed is stored (REQ-WRT-004).
  - **fails today**: `tests/Unit/Review/ReviewDepthTest.php` `testASampleDrawsItsSizeWithARecordedSeed`,
    `testTheSameSeedDrawsTheSamePages`, `testAnUnnamedTypeIsEveryPage`.
  - `tests/Unit/Review/ReviewConfigurationTest.php` `testTheCaseTypeConfiguresTheReview` (replaces the
    planned `WooRequestConfigurationTest::testReviewDepthIsCopied`: a case type is versioned as a whole, so
    the depth travels with it and needs no copy of its own).
  - Built: `lib/Review/ReviewDepth.php` (depth per type, seeded sample through `Random\Randomizer` on `Mt19937`,
    type = informatieobjecttype or mime class) with `ReviewDepthTest` (the three named tests plus short and unknown
    documents, broken entries, type resolution). `lib/Review/ReviewConfiguration.php` reads `documentReview` from
    the case's case type; `caseType.documentReview {enabled, reviewDepth}` is declared in
    `87-document-review.json`, and the `woo-verzoek` seed in `81-woo-verzoek.json` sets `enabled` with an empty
    depth (REQ-WRT-W01). `ReviewBatches::create()` records `depth` and `pagesRequired` on each review
    (`ReviewBatchesTest::testTheBatchRecordsTheDepthPerReview`). A document of unknown length requires page 1
    until the viewer reports its page count (5.1), then the pages are drawn from the recorded depth and seed.

## 5. Every page seen

- [x] 5.1 POST `/api/cases/{id}/review/documents/{documentRef}/pages-seen`, case read guard (a reviewer
  reads, and seeing is reading), appending pages with reviewer and time. The dossiq document view
  on a Woo case calls it as pages are displayed (REQ-WRT-005).
  - unit `DocumentReviewControllerTest::testPagesSeenAreAppendedWithTheReviewer`.
  - vitest on the viewer component: `testEachDisplayedPageIsReportedOnce`.
  - Built (backend): `DocumentReviewController::pagesSeen` (read guard; `{pages, pageCount}`; answers the review with
    `unseen`), `DocumentRelevance::recordPagesSeen()` and `unseenPages()`;
    `DocumentReviewControllerTest::testPagesSeenAreAppendedWithTheReviewer`.
    Built (client): `src/services/pagesSeenReporter.js`, the call any review viewer makes as a page comes into view
    (each page once per viewing, batched, re-reported after a failed post), with vitest
    `testEachDisplayedPageIsReportedOnce` in `tests/vitest/documentReview.spec.js`.
    Built (viewer, 3 Dec 2026, helper-dossiq-5; Q-dossiq-L8-1 decided by the lane: pdf.js, already in the fleet in
    decidiq and filinq): `src/components/review/PagedDocumentViewer.vue` reads the document through dossiq's
    clearance-gated download (`src/services/pagedDocument.js`; a 403 says the reviewer may not read it), draws a PDF
    page by page with pdf.js (`pdfjs-dist`, its own lazy chunk and worker, so the case page does not carry it) and
    an image as page 1 of 1, and reports a page once it is drawn and half in view (half the scroll area for a page
    taller than it), through `pagesSeenReporter.js`; any other format is offered as a download and reports nothing.
    `DocumentAssessDialog` places it: with `pagesSeen` (on for both Woo entry points in `src/manifest.json`) each
    outstanding row has Read, and the row's Assess opens on that document. vitest
    `tests/vitest/pagedDocumentViewer.spec.js` (glimpse is not seen, undrawn is not seen, unpaged reports nothing, 403,
    flush on close, tall pages), mutation-checked. Live (NC 34 + PostgreSQL 16, php -S, OpenRegister main ca2d3d6d,
    files_antivirus 6.5.1 with a stand-in scanner): `woo-review-triage.spec.ts` "a reviewer pages through a document
    twice in the review viewer and each page is reported once" (was `test.fixme`) passes: a 3-page PDF on the
    document, page 1 seen on opening, pages 1 to 3 reported once over two passes, nothing left unseen.
- [x] 5.2 Refuse a verdict while required pages are unseen: in `DisclosureDocumentAssessmentService::validate()`
  for `bulkAssess`, and in a listener on OpenRegister's object updating and creating events for
  `wooDocumentAssessment` (direct API writes) (REQ-WRT-005).
  - **fails today**: `testAVerdictSetWithoutOpeningIsRefused` in
    `tests/Unit/Listener/PagesSeenGuardTest.php`, with the real event class, and
    `testBulkAssessRefusesUnseenPages` in `WOOAssessmentControllerTest`.
  - Built: `lib/Review/PagesSeen.php` (record, unseen per review, document and case, the refusal sentence,
    `assertAllSeen`) with `PagesSeenTest`; `lib/Listener/PagesSeenGuard.php` on `ObjectCreatingEvent` and
    `ObjectUpdatingEvent` (registered in `ReviewListenerRegistrar`) with `PagesSeenGuardTest`
    (`testAVerdictSetWithoutOpeningIsRefused` red first: class absent); `bulkUpsert()` adds the refusal per
    assessment (`testBulkAssessRefusesUnseenPages` red first with the check removed). Only in-scope documents with
    `pagesRequired` are held; a document never put in a batch has none, so existing Woo cases do not block.
- [x] 5.3 `assembleDecision()` and `publish()` refuse with 409 naming documents and pages (REQ-WRT-005).
  - **fails today**: `WooPublicationServiceTest::testPublishWaitsForTheLastPage`,
    `DisclosureDecisionServiceTest::testTheDecisionWaitsForTheLastPage`.
  - Built: `DisclosureDecisionService::assembleDecision()` throws `woo-pages-unseen` (409) through
    `PagesSeen::assertAllSeen()`; `OutcomePublisher::publish()` answers `pages_unseen` with `unseen` by
    document; `WOOAssessmentController` answers both with 409 and the unseen pages
    (`testDecisionAndPublishAnswer409NamingTheUnseenPages`).

## 6. The request as an authorisation container

Read `dossiq/woo-request-scoped-access` first: this section extends its `WooAssessmentAccess` and
does not start before that change is merged. Do not declare `x-openregister-hierarchy` on any Woo
record. OpenRegister refuses a parent that references another schema
(`HierarchyAnnotationValidator`, `hierarchy.foreign-reference`) and the schema then fails to import.

- [x] 6.1 Give the seven schemas of REQ-WRT-006 (those this change adds, and `wooSearchPlan`,
  `wooExclusion`, `wooCollectionQuery` and `wooDeliveredSet` from earlier changes) the private
  authorization block of REQ-WRT-006, with no `x-openregister-hierarchy` key, and bump the register
  version (REQ-WRT-006).
  - **fails today**: `tests/Unit/Settings/WooChildSchemasTest.php`
    `testEveryWooChildIsPrivateAndDeclaresNoHierarchy` and `testNoWooChildIsReadableByAllUsers`,
    reading the merged register the importer reads.
  - Newman `tests/newman/woo-review-triage.postman_collection.json`, folder `schemas`: read each of
    the seven schemas back and assert `authorization.scope` is `private` and no hierarchy key is set.
  - Partly built (configuration, round 5): `reviewBatch` and `triageRule` (87-document-review.json) carry the
    private block, no hierarchy, versions raised, register 0.20.33; their creators already reconcile the case in
    the same request. Held back on purpose: `documentReview`, `wooExclusion`, `wooSearchPlan`, `wooCollectionQuery`
    stay public until their writers (`DocumentRelevance::mark`, triage apply, `DisclosureCollection::record`,
    `DisclosureSearchPlans::record`, `DisclosureCollectionQueries` save) call `CaseReviewerAccess::reconcile()`: RBAC-scoped reads
    would otherwise hide a record from everyone but its author (a plan recorded by a coordinator would read as no
    plan to the gatherer). `wooDeliveredSet` is not on this branch (lane L10).
    Built (pass 2): the four above are private on `development` now, their writers reconciling; `wooDeliveredSet` (lane L10
    landed) carries the private block too (1.1.1, register 0.20.96) and the `woo-verzoek` case type (both versions) lists
    it under `reviewerAccess.records` with `readers: assignee` and no `assigneeMay`, so the assignee reads and never
    updates it. The generic `CaseTypePrivateRecordsTest` now covers it. Open: the Newman folder (needs an instance). Named tests, generic (decision
    182/185): `tests/Unit/Settings/CaseTypePrivateRecordsTest.php` `testEveryPrivateRecordSchemaIsPrivateAndDeclaresNoHierarchy`
    and `testNoListedRecordIsReadableByAllUsers`, over every seeded case type's `reviewerAccess.records`, read from
    the merged register. Open: the four above, and the Newman folder (needs an instance, decision 139).
  - Newman written, runs in nightly (26 Nov 2026, not verified): `tests/newman/woo-review-triage.postman_collection.json`
    folder `schemas` reads the seven back and asserts `authorization.scope` private, no `authenticated` reader and no
    hierarchy key. All seven carry the private block on `development` (`86-woo-corpus.json`, `86-woo-delivered-set.json`,
    `87-document-review.json`). The collection carries `@newman exclude` like `woo-request-scoped-access`: it runs on the
    live pass through `tests/newman/run-all.sh`.
  - Live 28 Nov 2026 (sandbox NC 34.0.6, MariaDB, OpenRegister main, dossiq development, `tests/e2e/ci-seed.sh`): `tests/newman/woo-review-triage.postman_collection.json` 107/107 assertions on two runs, folders `schemas` and `scoped` green. Two collection fixes came first: every request sends no cookies (Newman's one cookie jar per run made the reviewer's lists answer as an earlier account's session, which read as a leak; curl as the reviewer alone listed one batch, one review, no rule), and the rule create sends `effect: out-of-scope` (the route refuses `out`); the teardown accepts `SCHEMA_ARCHIVAL_IMMUTABLE` for the two cases.
- [x] 6.2 Extend `WooAssessmentAccess::reconcile()` with the grant table of REQ-WRT-006, and call it
  after the create, in the same request, from every route that creates one of the seven: the gather
  add, the search plan save, the query record, the exclusion route, the rule create, the batch
  create and `OutcomePublisher::publish()`. The repair step of 1.1 does not call it. The
  administrator reconcile route of `woo-request-scoped-access` covers the seven through the same
  method. No background job sets a grant (REQ-WRT-006).
  - **fails today**: `tests/Unit/Disclosure/WooAssessmentAccessTest.php`
    `testTheAssigneeIsGrantedEveryCaseRecord`, `testABatchReviewerGetsOnlyTheirBatchAndItsReviews`,
    `testTheDeliveredSetIsNeverGrantedUpdate`, `testNoGrantReachesAnotherCase`,
    `testAGrantTheCallerMayNotSetIsCountedAndNotRetried` (the sharing double throws
    `NotAuthorizedException`, built with `environmentAwareDouble()` from the real signature).
  - Built (pass 2): `DisclosureDeliveredSetWriter::open()` reconciles the case after the set is stored, so publishing grants the
    assignee read in the same request (`tests/Unit/Disclosure/WooDeliveredSetAccessTest.php`). Open: the gather add creates no
    `documentReview` yet (1.1), so it has nothing of the seven to reconcile.
  - Built (pass 3): the gather add now creates the `documentReview` of each added document and reconciles the case
    after it (`ReviewWrites::openReviews()`, see 1.1). Still open: the Newman folder `scoped` (needs an instance).
  - Through the caller: `DocumentReviewControllerTest::testCreateBatchGrantsTheReviewerTheirReviews`,
    `testCreateRuleGrantsTheAssignee`; `DisclosureSourcesControllerTest::testTheAddGrantsTheCaseRecords`;
    `WooPublicationServiceTest::testTheDeliveredSetIsGrantedToTheAssignee`;
    `CreateDocumentReviewsTest::testTheRepairGrantsNothing`.
  - Partly built (decision 182, generic): the batch create, the recall sample batch and the rule create call
    `CaseReviewerAccess::reconcile(caseId)` (case-reviewer-access, the generic form of `WooAssessmentAccess`)
    after the store, in the same request; a failed reconcile is logged and the record stands
    (`ReviewBatchesTest::testACreatedBatchReconcilesTheCase`, `testASampleBatchReconcilesAndAFailedReconcileKeepsTheBatch`,
    `TriageRulesTest::testACreatedRuleReconcilesTheCase`).
  - Round 5: the woo-verzoek case type (1.3.2) lists `reviewBatch` and `triageRule` beside `wooDocumentAssessment`
    under `reviewerAccess.records`, so `CaseReviewerAccess::reconcile()` grants the assignee and the batch reviewers
    read on them, owning group `dossiq-coordinators`. Open: (a) the per-record table of REQ-WRT-006 (reviewers read
    no rules; only their own batch) needs a generic per-record `readers` option on `CaseReviewerAccess`
    (`all` | `assignee` | `own` via a field naming the reviewer row); not built because lane L9 is restructuring
    that class on build/dq-l9-7..11; until then batch reviewers read every batch and rule of the case, narrower than
    before (every authenticated user) but wider than the table; (b) update grants (reconcile grants read only);
    (c) reconcile from the gather add, the search plan save, the query record, the exclusion route and
    `DocumentRelevance::mark`, then list those four records too (see 6.1).
  - Round 6: (a) is built, generic. `lib/Service/Access/CaseRecordReaders.php` reads `readers`
    (`all` | `assignee` | `own`, with `userField` or `reviewerRowField`) per `reviewerAccess.records` entry
    (case-reviewer-access REQ-CRA-008, declared in `89-case-reviewer-access.json`) and
    `CaseReviewerAccess::reconcile()` asks it per record. The woo-verzoek case type (1.4.4, register 0.20.38)
    sets `reviewBatch` to `own` by `assignee` and `triageRule` to `assignee`, the read column of the table.
    Tests: `CaseRecordReadersTest`; `CaseReviewerAccessTest::testAReviewerReadsOnlyTheRecordThatNamesThem`,
    `testARecordSharedWithTheAssigneeOnlyReachesNoReviewer`, `testARecordOfABatchIsReadByThatBatchsReviewer`
    (red against the old class, `dq-l8-logs/r6/red-readers.log`). An administrator runs
    `POST /api/cases/reviewer-access/reconcile` once after the upgrade: it revokes the wider grants existing
    batches and rules carry. Still open: (b) and (c).
    Two rules hold for the case whoever asks, so they no longer read the caller's slice of the private
    records: a document sits in one open batch (`ReviewBatches::taken()`), and applying the rules applies every
    rule of the case (`TriageRules::apply()` through `CaseReviewerAccess::recordsOf()`). Listings stay under the
    caller's access. `ReviewBatchesTest::testABatchTheCallerCannotReadStillHoldsItsDocuments`,
    `TriageRulesTest::testApplyRunsRulesTheCallerCannotRead` (red first, `dq-l8-logs/r6/red-unscoped.log`).
  - Round 6, the group choice: train 3 moved `reviewBatch` and `triageRule` from `authenticated` to the staff
    groups, which is the register's own rule (REQ-ACC-11). The schema is the ceiling of a grant, so a batch
    reviewer outside `dossiq-medewerkers` would get a task and read nothing. `ReviewBatches::create()` now
    refuses such a reviewer (`review-batch-assignee-no-access`) through `CaseReviewerAccess::isAdmittedReader()`
    (REQ-CRA-009); `ReviewBatchesTest::testAReviewerOutsideTheStaffGroupIsRefused`. Q-dossiq-L8-2 asks whether
    naming a reviewer should add them to the staff group instead.
  - Round 7: (b) is built, generic. A `reviewerAccess.records` entry carries `assigneeMay` and `reviewersMay`
    (`read` default | `update`, case-reviewer-access REQ-CRA-010, declared in `89-case-reviewer-access.json`).
    `CaseRecordReaders::toGrant()` answers core's permission bits per reader and `ObjectReadGrants::reconcile()`
    revokes a grant that carries other permissions than due and grants it again. The woo-verzoek case type
    (1.4.5, register 0.20.39) sets `assigneeMay: update` on `reviewBatch` and `triageRule`, the assignee column
    of the table. Tests: `CaseRecordReadersTest::testReviewersWhoReadTheRecordMayUpdateItWhenTheEntrySaysSo`,
    `ObjectReadGrantsTest::testAGrantWithOtherPermissionsThanDueIsGrantedAgain`,
    `CaseReviewerAccessTest::testAReviewerMayUpdateTheRecordsOfTheirOwnBatch`. An administrator runs
    `POST /api/cases/reviewer-access/reconcile` once after the upgrade, so existing batches and rules get the
    assignee's update grant. Still open: (c).
  - Round 7, `documentReview` private (6.1, and (c) for its writers). The schema carries the private block
    (1.0.3, register 0.20.40) and the woo-verzoek case type (1.4.6) lists it: `readers: own`,
    `reviewerRowField: batch`, `assigneeMay: update`, `reviewersMay: update`, the first row of the table. Every
    rule that reads reviews reads the whole case through `DocumentRelevance::forCase()` (case-reviewer-access
    REQ-CRA-011), so a batch reviewer's marking never makes a second review and the decision still waits for
    pages on reviews the caller cannot read. The relevance route, the pages-seen route and the triage apply
    call `CaseReviewerAccess::reconcileAfterCreate()` when they create a review; the batch create already
    reconciled. The repair step still calls nothing. Tests: `DocumentRelevanceTest`,
    `PagesSeenTest::testTheDecisionWaitsForPagesOnReviewsTheCallerCannotRead`,
    `TriageRulesTest::testApplySharesTheReviewsItCreates` and `testApplyHonoursReviewsTheCallerCannotRead`,
    `DocumentReviewControllerTest::testAReviewTheCallerCannotReadIsNotMadeTwiceAndStillCounts`, and over the
    shipped register `tests/Unit/Settings/CaseTypePrivateRecordAccessTest.php` (a colleague off the case is
    refused, the assignee still reads and updates; red controls in `dq-l8-logs/r7/`). The reviews the repair
    step made have no owner and no grants; since round 8 the upgrade itself reconciles them (see below), and
    `POST /api/cases/reviewer-access/reconcile` is the fallback. Still open of (c):
    the gather add, the search plan save, the query record and the exclusion route, with their three schemas.
  - Round 8, the reconcile runs on upgrade (case-reviewer-access REQ-CRA-012). The repair step
    `lib/Repair/ReconcileCaseRecordGrants.php`, last in `post-migration`, runs
    `lib/Service/Access/CaseRecordGrantsBackfill.php`: every case of every declaring case type, a page at a
    time, as an administrator account (OpenRegister writes a grant only for a signed-in owner, owning group
    member or administrator). The administrator route runs the same walk and is now the fallback.
    `CaseRecordLookup::rowsOf()` reads every page of a case's records instead of the first thousand. What the
    step could not do is a warning in the upgrade output and an error in the log. Tests:
    `ReconcileCaseRecordGrantsTest` (the step is built from the name in `appinfo/info.xml` and run with nobody
    signed in over the shipped register), `CaseRecordGrantsBackfillTest`, `CaseRecordLookupTest`.
  - Round 8, the three records of the collection (6.1, and the rest of (c)). `wooSearchPlan`, `wooExclusion` and
    `wooCollectionQuery` (86-woo-corpus.json, each 1.0.1) carry the private block; woo-verzoek 1.4.7 lists them
    with `readers: assignee`, `assigneeMay: update`; register 0.20.41. Their writers reconcile after a create:
    `DisclosureSearchPlans::record()` (a new plan only) and `startFrom()`, `DisclosureCollectionQueries::store()`,
    `DisclosureCollection::record()` (which the exclusion route and the gather add both use). Each read is split:
    what a person is shown stays under their own access (`planOf()`, `exclusions()`, `forCase()`, and
    `rerun()`, which answers a search over the query's terms), and a rule reads the whole case
    (`planOfCase()` behind `recorded()` and the plan lookup of `record()`; the totals of the collection report
    and the already-excluded check; the excluded documents in `OutstandingDocuments`). Tests: `DisclosureSearchPlansTest`, `DisclosureCollectionReportTest`,
    `DisclosureCollectionQueryTest`, per schema over the shipped register
    `CaseTypePrivateRecordAccessTest::testARecordOfTheCollectionIsForTheAssigneeAndTheSupervisors`, and
    `ReconcileCaseRecordGrantsTest` (the upgrade gives existing plans, exclusions and queries their grants).
    Red control in `dq-l8-logs/r8/`. Still open of 6.1: `wooDeliveredSet` (lane L10) and the Newman folder.
    `wooRequestConfiguration` stays as it is (not one of the seven): Q-dossiq-L8-3.
    The private scope rule the access tests decide with is held to OpenRegister's own:
    `tests/Unit/Support/PrivateScopeVerdictDriftTest.php` runs the real `PermissionHandler::privateScopeVerdict()`
    from the sibling checkout over 5,184 cases and fails on the first one `ShippedPrivateRecords::privateVerdict()`
    answers differently.
  - Round 10, decisions 222 and 234: the upgrade's walk runs as the background service account
    (`BackgroundServiceAccount::runAs()`), never an administrator. It first gives `dossiq-background-service`
    OpenRegister's organisation special right `grant_manage` (openregister #4601), narrowed to this register and
    to the schemas the case types declare under `reviewerAccess.records`, and `ObjectReadGrants` finds each
    record by a rule read. No usable account answers `no-service-account`, loud, and writes nothing. The
    administrator route walks as its caller. Tests: `ReconcileCaseRecordGrantsTest` (as the account, the
    control that refuses to borrow `root`, the session clean afterwards), `CaseRecordGrantsBackfillTest`,
    `ObjectReadGrantsTest::testTheRecordIsFoundByARuleReadBecauseTheCallerMayNotReadIt`; red control
    `dq-l8-logs/r10/red-borrow-admin.log` (8 fail when the walk falls back to an administrator).
  - Newman folder `scoped` in the collection of 6.1: two Woo cases, a reviewer in a batch of one;
    list `wooDocumentReview` and `wooTriageRule` through the OpenRegister API as that reviewer and
    assert only the own batch's reviews and no rules are listed.
  - Newman folder `scoped` written, runs in nightly (26 Nov 2026, not verified): two Woo cases, the reviewer in a batch of
    one (document 2), a colleague holding document 1 and the second case's document; as the reviewer the OpenRegister API
    lists only the own batch's review and batch, no rule and nothing of the second case; the handler is the control.
  - Live 28 Nov 2026 (sandbox NC 34.0.6, MariaDB, OpenRegister main, dossiq development, `tests/e2e/ci-seed.sh`): `tests/newman/woo-review-triage.postman_collection.json` 107/107 assertions on two runs, folders `schemas` and `scoped` green. Two collection fixes came first: every request sends no cookies (Newman's one cookie jar per run made the reviewer's lists answer as an earlier account's session, which read as a leak; curl as the reviewer alone listed one batch, one review, no rule), and the rule create sends `effect: out-of-scope` (the route refuses `out`); the teardown accepts `SCHEMA_ARCHIVAL_IMMUTABLE` for the two cases.
- [x] 6.3 Every Woo route on these records checks `CaseAccessGuard` for the case (REQ-WRT-006).
  - unit: one test per controller, `testAUserWithoutAGrantOnTheCaseIsRefused`.
  - Built across the earlier rounds; checked in the second pass. Every controller that serves a Woo record of a
    case guards it through `CaseAccessGuard` and has a refusal test:
    `DocumentReviewControllerTest::testAUserWithoutAGrantOnTheCaseIsRefused`,
    `TriageRuleControllerTest::testAUserWithoutAGrantOnTheCaseIsRefused`,
    `WOOAssessmentControllerAuthorizationTest::testAuthenticatedNonAssigneeIsRejectedFromEveryMutationEndpoint`
    (every mutation endpoint) and `testANonHandlerIsRefusedPublicationWithA403` (publish, withdraw),
    `DisclosureCollectionControllerTest::testTheReportRefusesAUserWithoutCaseAccess`,
    `WooDeliveredSetControllerTest::testVerifyRefusesAUserWithoutCaseAccess` and
    `testTheCompareReadsRefuseAUserWithoutCaseAccess`,
    `DisclosureSourcesControllerTest::testTheSourcesRefuseACallerWhoCannotReadTheCase`,
    `testTheSearchRefusesACallerWithoutCaseAccess` and `testTheAddRefusesNoPicksAndACallerWithoutCaseAccess`.
    Not per case, so not this guard: `CaseReviewerAccessController` (administrators only),
    `WooReportController` (a cross-case report behind its group check), and the portal controllers (the
    requester's own request).
- [x] 6.4 Live check after merge on the dev instance, with two Woo cases and a reviewer in a batch
  of one: list `wooDocumentReview` through the OpenRegister API and through dossiq's routes, and
  record both answers in the PR. Both must hold only that batch's reviews. Then create a batch as a
  handler who is not a coordinator over a review someone else owns, and record that the answer
  counts it in `refused` (REQ-WRT-006).
  - Live 28 Nov 2026 (sandbox NC 34.0.6, MariaDB, OpenRegister main, dossiq development; the dev instance's :8080 is refused by the e2e guard, so a disposable instance stood in). Two Woo cases from the Newman setup, the reviewer in a batch of one: OpenRegister `documentReview?case=` as the reviewer answers 1 review (their batch's), 0 for the other case; dossiq's `GET /api/cases/{id}/review/batches` answers only their batch (the handler, as control, both). A handler who is not a coordinator batched an administrator-owned review (reconciled first, so the handler may update it) to a colleague: the batch is stored with `access` `{status: reconciled, granted: 1, revoked: 0, refused: 8}` and the review keeps only the handler's grant, the safe state. Observed beside it: `GET /api/cases/{id}/review/summary` gives the reviewer case-wide counts and the outstanding document ids, not reviews. Found on the way and fixed in #7108: a create refused while writing a review left its batch open without a task, holding the document.

## 7. End to end

- [x] 7.1 e2e `tests/e2e/woo-review-triage.spec.ts`: apply a rule, overturn one marking, make two
  batches, open a document page by page, try to decide with a page unseen and see the refusal,
  finish, decide. Cite REQ-WRT-001 to REQ-WRT-005.
  - Written as `tests/e2e/document-review.spec.ts`, citing every scenario of `document-review` and REQ-WRT-W01.
    Not run (live pass, decision 139). The triage-rule test is red until 2.1 lands.
  - Run live 29 Nov 2026 (sandbox NC 34.0.6, PostgreSQL 16, OpenRegister main 232b9774, dossiq development, decidiq development 021b7a4, woo-verzoek 1.2.1): `woo-review-triage.spec.ts` 2 passed (apply rules, overturn one, two batches, pages seen, refused, finish and decide; the unseen-page refusal naming it), 2 `fixme` that wait on 5.1's paged viewer; `document-review.spec.ts` with it: 8 passed. Without decidiq the decide step answers 500 by design (ContractDecisionDelegationService fails closed), so the live pass needs decidiq installed.
  - First live runs 28 Nov 2026 (sandbox NC 34.0.6, MariaDB, OpenRegister main, dossiq development): 4 of 8 green after the spec sent the request headers on its reads (412 CSRF) and seeded case documents as `informatieobject` + `zaakinformatieobject`. Still red: the rule sets aside newsletters (0 of 5 marked), no verdict before every page (publish answers 422, the test expects 409), the recall sample (the 2,000-document seed outlives the test: "Request context disposed"), and the woo-verzoek case's Review tab (not found in 15 s). The page-by-page step also waits on Q-dossiq-L8-1.
  - Live 29 Nov 2026 (sandbox NC 34.0.6, MariaDB, OpenRegister main, dossiq development + this fix): 8 of 8 green. Two app reds found and fixed on the way: a case's documents were read one page of 500 only (`DisclosureCaseDocuments::search`, so review, recall and publication missed every document past 500), and a recall sample's 64-bit seed overflowed its integer column on MariaDB (every draw 503). The spec now seeds the sender in `provenance.mail`, tests the closing step on the decision assembly (409 naming document and page), bulk-seeds the 2,000 documents, and opens Review from the strip's overflow menu. Left unticked only for the page-by-page viewer step (5.1, Q-dossiq-L8-1).
  - 3 Dec 2026 (helper-dossiq-5): both `fixme` tests are real tests now. "pages through a document twice" (5.1's viewer, dossiq#7932) and "marks a rule's document in scope from the page": the review panel names its open documents by title (OpenRegister `_ids` read) and opens one in `ReviewDocumentDialog` (the paged viewer plus Relevant / Not relevant through the relevance route); a rule's menu has Show its documents, listing what the rule still holds (`documentReview` with `relevanceSource: rule`), each opening the same dialog, which says the rule marked it. Live (NC 34 + PostgreSQL 16, php -S, OpenRegister main ca2d3d6d, files_antivirus 6.5.1 with a stand-in scanner, no decidiq): `woo-review-triage.spec.ts` + `document-review.spec.ts` 8 passed, 1 failed only at the decide step (500, decidiq not installed, as noted above); the overturn test reads the review back as `in-scope`, `reviewer`, `overturnedRule` Nieuwsbrieven. vitest `tests/vitest/reviewDocuments.spec.js` 7.

## 8. Verify and deliver

- [x] 8.1 `TMPDIR` set to a sibling directory beside the clone.
- [x] 8.2 While building, run `./vendor/bin/phpunit -c phpunit-unit.xml --no-coverage --filter` on
  the touched classes and `npx vitest run` on the touched specs. The assessment service is central to
  the Woo flow, so run the full unit suite once before push.
- [x] 8.3 Before push, once: `COMPOSER_PROCESS_TIMEOUT=0 composer check:strict`, then `npm run lint`,
  `npm run format`, `npm run check:l10n-js`, `npm run check:schema-l10n` and
  `npm run check:manifest`, plus any other leg `code-quality.yml` requires. Then hydra's
  `scripts/run-hydra-gates.sh --base origin/development`; count the gates that ran.
- [x] 8.4 Project coverage of the added statements. When no coverage driver (xdebug or pcov) is available, take the base percentages from `development`'s last green push run, intersect its clover uncovered lines with the lines this branch adds, and say in the PR body that the number is projected, not measured.
- [x] 8.5 One PR (or two, as above), `--base development`. Merge, never rebase. No `Co-Authored-By`.
  Done means merged on `development` with CI green. The six rows then read `yes` (build), 19.17 only once
  the live check of 6.4 holds on both paths, and `production` only with a store release.
  - 3 Dec 2026 (helper-dossiq-5), at archive: delivered in parts, each verified locally before merge and merged on `development` (dossiq #7109, #7932, #7940 and the PRs before them named in the notes above). CI is not part of done any more: NO CI AT ALL (Ruben, 2 Dec 2026) puts `[skip ci]` on every commit and merge and has lanes merge on local green, so the "CI green" of 8.5 is replaced by that. The live checks of 6.4 and 7.1 hold. The requirements move to `openspec/specs/document-review` (REQ-WRT-001 to 005, REQ-WRS-001 to 003) and `openspec/specs/woo-review-triage` (REQ-WRT-W01, REQ-WRT-006); every `@spec` and e2e citation now names those canonical specs, all 298 anchors checked against their headings.

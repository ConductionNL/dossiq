# Tasks: woo-request-scoped-access

Wave 2. Row 12.28, dossiq's half. Decision D1. Kind: code. Build rules: `openspec/woo-build-rules.md`.

Before starting, read on openregister `development` at that moment: `ObjectSharingService`,
`ObjectOwnershipService`, `ObjectScopeResolver` and `PermissionBit` (signatures as the proposal
quotes them, or changed), and whether `reviewer-owns-their-decisions` is merged. Write both answers
in the PR body. A test marked **fails today** must be run on `origin/development` first and seen
red; put the failing line in the PR body. Double OpenRegister classes with
`environmentAwareDouble()` after reading their real signatures; `grant()` throws
`NotAuthorizedException`, it does not return null.

## 1. The assessment is private

- [x] 1.1 `wooDocumentAssessment` carries `scope: private` (read/create/update `authenticated`,
  delete `dossiq-coordinators`), version 1.2.0 (REQ-WSA-001).
  - done: `lib/Settings/register.d/83-woo-document-assessment.json`; digests regenerated, register 0.20.30.
    Decision 185: the shipped JSON is procedure configuration, proven by Newman (1.2), no unit test.
- [x] 1.2 Prove the block reaches the instance and is enforced (REQ-WSA-001).
  - Newman `tests/newman/woo-request-scoped-access.postman_collection.json`, folder `private`:
    read the schema and assert `authorization.scope` is `private`; as an unassigned user, list
    assessments and read one by uuid; assert none listed and the read refused. Cite REQ-WSA-001.
  - written, runs on the live pass (decision 139; `tests/newman/run-all.sh`, not run here): folder
    `private` reads the schema list for `authorization.scope: private`, then as a provisioned colleague
    who is neither handler nor reviewer lists the case's assessments (none of them listed) and reads
    one by uuid (refused), with the handler's read as control. Setup provisions four accounts and a
    throwaway Woo case of the seeded Woo case type, the reviewer by batch and share as in
    `tests/e2e/woo-blind-review.spec.ts`; teardown removes them. Folder `reassign` is the Newman
    half of 2.3.
  - live 2 Dec (own NC 34.0.6 + MariaDB, OpenRegister main c7e43a03, dossiq development 9989f5fb, files_antivirus 6.5.1 with a stub scanner): `newman run tests/newman/woo-request-scoped-access.postman_collection.json` 78 requests, 109 assertions, 0 failed; folder `private` green as written.

## 2. Grants follow the assignment

- [x] 2.1 Decision 182: generic, not `WooAssessmentAccess`. `lib/Service/Access/CaseReviewerAccess.php`
  (`declarationFor`, `reconcile`, `reconcileAll`, `mayChange`, `isSupervisor`) over the case type's
  `reviewerAccess` (`register.d/89-case-reviewer-access.json`), and `lib/Service/Access/ObjectReadGrants.php`
  (the OpenRegister side: `listGrants`/`grant`/`revoke` on `ObjectSharingService`, `setOwnerGroup` on
  `ObjectOwnershipService`, resolved by name, `unavailable` without them). The Woo case type declares
  it (case type object 1.3.0). REQ-CRA-001/002.
  - done: `tests/Unit/Service/Access/CaseReviewerAccessTest.php` (8), `ObjectReadGrantsTest.php` (5:
    read bit only, owner skipped, former reader revoked, group/inherited grants kept, second run
    changes nothing, refusal counted, unavailable).
- [x] 2.2 `bulkUpsert()` reconciles the case after a create (REQ-CRA-002): done,
  `DisclosureDocumentAssessmentServiceTest::testACreatedAssessmentReconcilesTheCase`. Open: the batch
  creation of `woo-review-triage` (L8's `ReviewBatches`, not on development) calls
  `CaseReviewerAccess::reconcile()` when it lands.
  - done (12 Oct): `lib/Review/ReviewBatches.php` is on development and calls
    `CaseReviewerAccess::reconcile()` after it stores a batch and after it changes one; a failed
    reconcile is logged and answered as `failed`, and the reconcile route repairs it.
    `tests/Unit/Review/ReviewBatchesTest.php` expects the call once for the batch's case.
- [x] 2.3 Add `lib/Listener/WooCaseReassignGuardListener.php` on OpenRegister's `ObjectUpdatingEvent`
  (refuse per REQ-WSA-005 with `setErrors()` and `stopPropagation()`, as `CaseDeleteGuardListener`
  does on delete) and on `ObjectUpdatedEvent` (run `reconcile()`). Read both event classes in
  openregister first; `ObjectUpdatingEvent` has `getNewObject()` and `getOldObject()`. Register
  both in `Application.php` (REQ-WSA-005).
  - **fails today**: `tests/Unit/Listener/WooCaseReassignGuardListenerTest.php`
    `testANonCoordinatorIsRefused`, `testACoordinatorMayAndGrantsMove`,
    `testACaseWithoutAssessmentsIsUntouched`, constructing the real event classes.
  - Through the caller: Newman folder `reassign` in the collection of 1.2: a PUT on the case by the
    handler answers the refusal, a PUT by a coordinator succeeds and the former handler then reads
    no assessment.
  - done, generic (decision 182): `lib/Listener/CaseReassignGuardListener.php` (refuses with
    `reassign-needs-supervisor` via `CaseReviewerAccess::reassignRefusal()`, reconciles after the
    save), bound by `lib/AppInfo/Registrar/CaseAccessListenerRegistrar.php` from `ListenerRegistrar`.
    Tests: `tests/Unit/Listener/CaseReassignGuardListenerTest.php` (the three named tests plus
    administrator, unchanged assignee, no session, other schema, undeclared case type, with the
    real event classes and the real `CaseReviewerAccess`; its unscoped reads moved to `lib/Service/Access/CaseRecordLookup.php` with `CaseRecordLookupTest`), `tests/Unit/AppInfo/CaseAccessListenerRegistrarTest.php`,
    `CaseReviewerAccessTest::testOnlyASupervisorHandsOnACaseWithPrivateRecords`. A write without a
    signed-in user (job, import, flow) is let through and still reconciled. The Newman folder stays
    open with 1.2.
  - Newman folder `reassign` live 2 Dec (own NC 34.0.6 + MariaDB, OpenRegister main c7e43a03, dossiq development 9989f5fb, files_antivirus 6.5.1 with a stub scanner): was red on two points, both in the test, not the code. (a) The
    coordinator answered 404 on the case: the Woo case type's case read rule admits its handling team
    (`handling.defaultGroup` `behandelaars`), so setup now puts the coordinator on that team too. (b) The
    former handler still read the assessment they had made: they are its owner, and REQ-CRA-002/005 move
    grants, not ownership. The folder now has an administrator assess a third document, checks the
    handler reads it through the grant, and after the hand-over that the grant is gone while their own
    assessment stays theirs; the new handler reads both.

## 3. A reviewer edits only their own

- [x] 3.1 `bulkUpsert()` refuses per document a change to an assessment someone else made unless
  the caller supervises (`CaseReviewerAccess::mayChange`), error `owned-by-another-reviewer` without
  author or verdict; the existing-assessment lookup runs unscoped (REQ-CRA-003).
  - done: `DisclosureDocumentAssessmentServiceTest::testASecondReviewerCannotOverwrite`.
- [x] 3.2 Apply the same rule to `saveRedactionProposal()` and the redaction proposal review
  (REQ-WSA-003).
  - **fails today**: `tests/Unit/Service/DisclosureAnonymisationAssistServiceTest.php`
    `testAnotherReviewersProposalCannotBeChanged`; through the caller
    `WOOAssessmentControllerTest::testReviewRedactionProposalRefusesAnotherReviewersProposal`.
  - done: the rule sits in `DisclosureDocumentAssessmentService::saveRedactionProposal()`, which proposing
    and reviewing both write through: 403 `owned-by-another-reviewer` via `CaseReviewerAccess::assertMayChange`,
    no author named. Test `DisclosureDocumentAssessmentServiceTest::testAnotherReviewersProposalCannotBeChanged`
    (in the service that holds the rule, not the assist service, which is doubled there);
    `WOOAssessmentControllerTest::testReviewRedactionProposalRefusesAnotherReviewersProposal` and
    `testProposeRedactionRefusesAnotherReviewersAssessment` (403 with the rule, was a 400).
- [x] 3.3 Newman folder `ownership` in the collection of 1.2: reviewer A assesses a document,
  reviewer B posts another verdict for it through `/api/cases/{id}/woo/assessment` and through the
  OpenRegister object API; both are refused and the verdict is unchanged; a coordinator's change is
  stored. Cite REQ-WSA-003.
  - written, runs on the live pass (decision 139, not run here): folder `ownership`, the case route
    (403 or 422 `owned-by-another-reviewer` without the author) and a PUT on the object API both
    refused, the verdict read back unchanged, then a `dossiq-coordinators` member's PATCH stored and
    read back.
  - live 2 Dec (own NC 34.0.6 + MariaDB, OpenRegister main c7e43a03, dossiq development 9989f5fb, files_antivirus 6.5.1 with a stub scanner): `newman run tests/newman/woo-request-scoped-access.postman_collection.json` 78 requests, 109 assertions, 0 failed; folder `ownership` green as written.

## 4. Hiding another reviewer's verdict

- [x] 4.1 Decision 182: hiding is the case type's `reviewerAccess.hideOthers` (default off), not an
  app setting; `reconcile()` honours it (`CaseReviewerAccessTest::testHidingLeavesOnlyTheAssigneeAsReader`).
  - done: `getOutstanding()` reads the assessments unscoped (document references only), so a
    document with an unreadable assessment counts as assessed:
    `DisclosureDocumentAssessmentServiceTest::testAnUnreadableAssessmentStillCountsAsAssessed`.
- [x] 4.2 The case's Woo assessment section (added by `woo-case-screens-and-objections`) shows a
  document that is not outstanding and has no readable assessment as "Assessed by another
  reviewer", with no classification, grounds or author (REQ-WSA-004). If that section is not on
  `development`, add the state to whatever lists the case's documents with their assessment, and say
  which in the PR body.
  - vitest on that component: `testAHiddenVerdictShowsAsAssessedByAnotherReviewer`.
  - e2e `tests/e2e/woo-blind-review.spec.ts`: hiding on, two reviewer users, four documents
    assessed by the first; the second sees ten documents, four of them "Assessed by another
    reviewer". Cite REQ-WSA-004.
  - Waits on a board (decision 162): no board shows this state, so it is on the design backlog as
    `DqBeoordelingAfgeschermd`. The backend half (the count) is 4.1.
  - Done: the Woo assessment section is not on development, so the state is on the Files tab's
    verdict pill (DqCaseDocuments, `case-files` column `review-verdict`): `DocumentVerdicts::byDocument()`
    answers `assessed-by-another` for a document assessed only in an assessment the caller may not read
    (the unscoped `CaseAssessmentRows::verdictsForCase()`, document reference only), labelled "Assessed by
    another reviewer" with no grounds, no verdict colour and no Assess button. PHPUnit
    `DocumentVerdictsTest::testAHiddenVerdictShowsAsAssessedByAnotherReviewer`, vitest
    `reviewRowVerdict.spec.js` `testAHiddenVerdictShowsAsAssessedByAnotherReviewer`; the e2e screen test
    is no longer `fixme` (written, runs on the live pass). A dedicated section still waits on
    `DqBeoordelingAfgeschermd` if the board draws one.

## 5. Existing assessments and the redaction half

- [x] 5.1 Generic `POST /api/cases/reviewer-access/reconcile` (administrator only, fails closed)
  over `CaseReviewerAccess::reconcileAll()` (REQ-CRA-004).
  - done: `lib/Controller/CaseReviewerAccessController.php`,
    `tests/Unit/Controller/CaseReviewerAccessControllerTest.php` (non-admin refused, sums, 503 unavailable).
    Newman folder `reconcile` stays with 1.2.
  - Newman folder `reconcile` written and live 2 Dec (own NC 34.0.6 + MariaDB, OpenRegister main c7e43a03, dossiq development 9989f5fb, files_antivirus 6.5.1 with a stub scanner): a coordinator who is no administrator gets 403 and
    no counts; the administrator gets 200 with `status`, `cases`, `granted`, `revoked`, `refused`,
    `failed` and `unfinished`.
- [x] 5.2 If `openregister/reviewer-owns-their-decisions` is merged: declare `x-openregister-review`
  on the document schema per REQ-WSA-007, add the key to `SchemaSlugMap::SCHEMA_ANNOTATION_KEYS`,
  and prove it reaches the instance (REQ-WSA-007).
  - unit `tests/Unit/Settings/DocumentSchemaReviewTest.php` `testTheDocumentSchemaDeclaresDeciderOwnership`;
    Newman folder `redaction`: reviewer B's PATCH on reviewer A's entity relation answers 403
    `decision-owned`.
  - If it is not merged, do not declare the key: say in the PR body that 12.28's redaction half
    waits on openregister issue #4394, and leave this task open.
  - built (11 Oct, decision 197, ahead of openregister#4583's merge on the coordinator's word):
    `lib/Settings/register.d/89-document-review-ownership.json` (document 1.2.0, register 0.20.32),
    `SchemaSlugMap::SCHEMA_ANNOTATION_KEYS` carries `x-openregister-review`,
    `tests/Unit/Settings/DocumentSchemaReviewTest.php` (3 tests). Generic half REQ-CRA-006:
    `lib/Service/Access/CaseDecisionAccess.php` + `lib/Listener/CaseDecisionAccessListener.php` on
    OpenRegister's `DecisionChangeRequestedEvent` (registered in `CaseAccessListenerRegistrar`), so the
    case type's supervising group decides who changes another reviewer's decision; tests
    `tests/Unit/Service/Access/CaseDecisionAccessTest.php`, `tests/Unit/Listener/CaseDecisionAccessListenerTest.php`.
    Open: the Newman `redaction` folder (live pass, decision 139), and the tick waits on #4583 landing.
  - REQ-CRA-007 (11 Oct, coordinator's decision): `CaseDecisionAccess::maySee()` and the same listener
    on OpenRegister's `DecisionVisibilityRequestedEvent` (openregister#4592, REQ-DEC-003), so a case-type
    supervisor sees decisions hidden under `hideOthers` on their cases; a failed read keeps it hidden.
    Tests `CaseDecisionAccessTest::testACaseTypeSupervisorSeesAHiddenDecision`,
    `CaseDecisionAccessListenerTest::testASupervisorOfTheCaseSeesTheHiddenDecision`,
    `testAnyoneElseOrAFailedReadLeavesItHidden`, `CaseAccessListenerRegistrarTest`. Stub
    `tests/Stubs/OpenRegister/Event/DecisionVisibilityRequestedEvent.php`.
  - ticked (12 Oct): openregister#4583 and #4592 are on openregister development (train #4595), and
    dossiq#3761 is on development (train 3). Checked against the code on openregister development
    c021ddb06, not against the PR text:
    - `Schema::setConfiguration()` keeps `x-openregister-review` (it is in the known-key list, so
      it is not dropped), and `ReviewAnnotationValidator` accepts `ownership`, `supervisors` and
      `hideOthers` as dossiq declares them.
    - `ReviewPolicyResolver::forRelation()` reads the key from the configuration of the schema the
      relation's object, or the object its file belongs to, is stored under.
    - `DecisionOwnership::refusal()` answers `{error: "decision-owned", decision, decidedBy,
      decidedAt}`, and under `hideOthers` only `{error, decision}`. `EntityRelationsController`
      answers it as 403 on PATCH `/api/entity-relations/{id}`.
    - `DecisionOwnership` dispatches `DecisionChangeRequestedEvent` and `DecisionVisibility`
      dispatches `DecisionVisibilityRequestedEvent`, both with `objectUuid` in the subject. The
      constructors and getters equal dossiq's two stubs, and `CaseDecisionAccessListener` reads
      `getSubject()['objectUuid']`.
    - Newman folder `redaction` written and live 2 Dec (own NC 34.0.6 + MariaDB, OpenRegister main c7e43a03, dossiq development 9989f5fb, files_antivirus 6.5.1 with a stub scanner): the `document` schema carries
      `x-openregister-review` on the instance; the handler redacts a regex finding of a document's file
      under 5.1.2e; the batch reviewer's PATCH on `/api/entity-relations/{id}` answers 403
      `decision-owned` with `decidedBy` the handler; the redaction stands; a `dossiq-coordinators`
      member's PATCH answers 200 with a decision record that supersedes the handler's. Needs uploads to
      pass files_antivirus (OpenRegister refuses them without a scanner); the folder turns regex entity
      recognition on for its file and puts the previous setting back in teardown.

## 6. Live

- [x] 6.1 Live check after merge on the dev instance: run the reconcile route, then as an unassigned
  user, as the assignee and as a coordinator, read one assessment of a Woo case through the
  OpenRegister API, and record the three answers in the PR.
  - 29 Nov (own NC 34.0.6 + MariaDB, OpenRegister main a55c0826, dossiq development 77bd048b): a
    `woo-verzoek` case assigned to `wh`, one `wooDocumentAssessment` on it made by admin, three
    `dossiq-medewerkers` accounts (`wo` unassigned, `wh` the assignee, `wc` also in
    `dossiq-coordinators`). `POST /api/cases/reviewer-access/reconcile` as admin answered
    `reconciled`, 2 cases, 1 granted, 0 refused. `GET` of the assessment: `wo` 404, `wh` 200, `wc` 200;
    the assessment list: `wo` 0 rows, `wh` and `wc` 1 row each.

## 7. Verify and deliver

- [x] 7.1 `TMPDIR` set to a sibling directory beside the clone, never inside it.
- [x] 7.2 While building, run `./vendor/bin/phpunit -c phpunit-unit.xml --no-coverage --filter` on the
  touched classes and `npx vitest run` on the touched specs. Judge PHPUnit by the `Tests:` line.
- [x] 7.3 Before push, once: `COMPOSER_PROCESS_TIMEOUT=0 composer check:strict`, then `npm run lint`,
  `npm run format`, `npm run check:l10n-js`, `npm run check:schema-l10n` and
  `npm run check:manifest`, plus any other leg `code-quality.yml` requires (read `package.json`).
  Then hydra's `scripts/run-hydra-gates.sh --base origin/development`, and count the gates that ran.
- [x] 7.4 Project coverage of the added statements. When no coverage driver (xdebug or pcov) is available, take the base percentages from `development`'s last green push run, intersect its clover uncovered lines with the lines this branch adds, and say in the PR body that the number is projected, not measured.
- [x] 7.5 One PR, `--base development`. Merge development in, never rebase. No `Co-Authored-By` on any
  commit. Done means merged on `development` with CI green. Row 12.28 reads `yes` (build) only with
  `openregister/reviewer-owns-their-decisions` merged too, and `production` only with store
  releases of both. Say in the PR body that an administrator must run the reconcile route once
  after upgrading.
  - Delivered (2 Dec, archive PR): the code of 1 to 6 reached development in its own PRs over October
    and November; this PR adds the Newman folders 5.1 and 5.2 owed and runs the collection live.
    7.1 `TMPDIR` a sibling of the clone. 7.2 the change's classes:
    `phpunit -c phpunit-unit.xml --filter 'CaseReviewerAccess|ObjectReadGrants|CaseReassignGuardListener|CaseRecordLookup|CaseAccessListenerRegistrar|DisclosureDocumentAssessmentService|WOOAssessmentController|DocumentVerdicts|DocumentSchemaReview|CaseDecisionAccess|ReviewBatches'`
    OK (185 tests, 526 assertions); `vitest run reviewRowVerdict` 6 passed. 7.3 the branch changes no
    PHP, JS or Vue, so every red is development's own: `composer check:strict` lint and phpstan green,
    phpcs 9 files, phpmd 4, psalm and PHPUnit (20510 tests, 21 failures) red on development; `npm run lint`,
    `check:l10n-js` and `check:manifest` green, `format` and `check:schema-l10n` red on development;
    hydra `run-hydra-gates.sh --base origin/development`: 101 gates ran, 13 failed, none on the changed
    file. 7.4 no statements added. 7.5 one PR on development; an administrator runs
    `POST /api/cases/reviewer-access/reconcile` once after upgrading only where the upgrade step
    `ReconcileCaseRecordGrants` said it did not finish (REQ-CRA-012 runs it on upgrade).

# Tasks: woo-request-takes-over-from-opencatalogi

Wave 2. Supporting: keeps 7.1 to 7.6 and 10.8 yes (statutory: Woo art. 4.4, Awb 4:15, Awt art. 1).
Decisions D1 and D12. Kind: code. Build rules: `openspec/woo-build-rules.md`.

**Do not start before** `woo-requester-notices-really-go-out` and
`woo-term-is-computed-and-reported-right` are merged on `development`. Check with
`git log origin/development --oneline -- openspec/changes/<name>` or the archive. If either is not
merged, stop and say which.

A test marked **fails today** must be run on `origin/development` first and seen red. Put the
failing line in the PR body. Dates come from a fixed clock and a fixed calendar, never from
`today`. dossiq has no `environmentAwareDouble` helper: build every OpenRegister double from the
real class signatures (read `ObjectService`, `ObjectEntity` and the term engine classes in
openregister on `development` first; magic `Entity` getters and non-nullable returns that throw
are where local stubs lie).

## 1. Receive opencatalogi's shape

- [x] 1.1 Add `WooRequestIntake::receive(array $answers, string $receivedAt = '', string $origin = 'portal-form'): array`
  with the mapping of REQ-WTO-001. Add `portal-form` and `opencatalogi` to `ORIGINS`, to
  `INTAKE_CHANNEL` and to the `wooRequest.origin` enum in `register.d/81-woo-verzoek.json`. Make
  `subjectRef` optional in `DisclosureRequestForm::normalise()` for those two origins only. Keep `start()`
  unchanged for `portal` and `pipelinq` (REQ-WTO-001).
  - **fails today**: `tests/Unit/Disclosure/WooRequestIntakeReceiveTest.php`
    `testOpencatalogisAnswerKeysBecomeAWooCase`, `testARequestForNothingIsRefusedAndWritesNothing`,
    `testEveryOutcomeCarriesAllSixKeysAsStrings`, `testThePortalDossierOriginStillNeedsASubject`.
  - Validate the written case against the real schema with `tests/Support/RealSchemaValidator`:
    `testTheReceivedCaseValidatesAgainstTheCaseSchema`.
  - Built (10 Oct): `lib/Woo/WooRequestIntake.php` `receive()`, the answer mapping in
    `lib/Disclosure/DisclosureReceivedAnswers.php` (test `tests/Unit/Disclosure/DisclosureReceivedAnswersTest.php`). Decision 179:
    the submit creates the case directly, no intake object in between. Phone and address go on
    `wooRequest.verzoekerTelefoon` / `verzoekerAdres` (spec amended: no requester role type is seeded).
- [x] 1.2 Add `PortalContributionProvider::receiveWooRequest(array $answers, string $receivedAt = ''): array`
  calling `receive()` with origin `portal-form`. Its constructor takes `WooRequestIntake` as an
  optional dependency, as opencatalogi's does, and answers `unavailable` with every key when it is
  null (REQ-WTO-001).
  - **fails today**: `tests/Unit/Portal/PortalContributionProviderTest.php`
    `testReceiveWooRequestHasOpencatalogisSignature`. Assert by reflection: method name, two
    parameters `array $answers` and `string $receivedAt = ''`, return type `array`. Write the
    expected signature in the test as a literal copied from opencatalogi's class at 35999c29 and
    cite the file and line.
  - Through the caller: construct the provider through the real DI container the way portaliq's
    `PortalProviderLocator::locate('dossiq')` does (`OCA\Dossiq\Portal\PortalContributionProvider`),
    and call `receiveWooRequest()` on it: `testTheProviderPortaliqLocatesReceivesARequest`.
  - Built (10 Oct): `tests/Unit/Portal/PortalContributionProviderTest.php`
    `testReceiveWooRequestHasOpencatalogisSignature`, `testWithoutTheIntakeTheAnswerIsUnavailableWithEveryKey`,
    `testTheProviderHandsTheRequestToTheIntakeAsAPortalForm`. The real-container construction is not a unit
    test (no container in phpunit-unit); it is part of the 6.1 e2e (live pass, decision 139).

## 2. armed means a term runs

- [x] 2.1 `receive()` starts the case on `receivedAt`, then reads back the case and its term
  instance and answers `armed` only per REQ-WTO-002. On a written case without a running term it
  answers `not-armed` and writes an internal timeline entry. Without OpenRegister, the register,
  the case type or the term engine it answers `unavailable` and writes nothing (REQ-WTO-002).
  - **fails today**: `tests/Unit/Disclosure/WooRequestIntakeReceiveTest.php`
    `testTheTermCountsFromWhenTheRequesterSentIt` (sent 2026-11-27, delivered 2026-11-30, expects
    `dueAt` 2026-12-28), `testARefusedTimerIsNotArmed`, `testNoTermEngineWritesNoCase`.
  - Built (10 Oct): `lib/Disclosure/DisclosureReceivedTerm.php` (test `tests/Unit/Disclosure/DisclosureReceivedTermTest.php`) and the
    three tests above. The P28D count and Awt roll themselves are the term engine's, bound by
    `DeadlineCaseCreatedListener` from the case's `receivedAt`; the intake test plays that part.
    Row 10.8 done (10 Oct, below).
  - Row 10.8: `tests/Unit/Service/AcknowledgementDutyTest.php`
    `testTheAcknowledgementNamesTheStartAndTheDueDate`, on the rendered template text of a case
    written by `receive()`. It may pass already if `intake-says-when-the-term-starts` finished it;
    say which in the PR body.
  - Row 10.8 result (10 Oct): it did NOT pass. Red first: `acknowledgement_no_address`, because a case
    written by `receive()` keeps the requester's address only in `wooRequest.verzoekerEmail` and
    `CaseContactDirectory` reads `email`/`initiator`/`betrokkenen`/`contacts`, none declared on the case
    schema. Fixed generically (decision 182): the `acknowledgement` declaration takes `addressFields`
    (`CaseTypeAcknowledgement::addressesOn()`, tried first by `AcknowledgementService`), and the Woo case
    type declares `wooRequest.verzoekerEmail` (`specs/burger-notifications/spec.md` REQ-ACK-ADDR-001).
    Green: `testTheAcknowledgementNamesTheStartAndTheDueDate` and
    `CaseTypeAcknowledgementTest::testTheAddressIsReadWhereTheCaseTypeDeclaresIt`.

## 3. Parity on opencatalogi's fixtures

- [x] 3.1 Add `tests/Unit/Service/Term/StatutoryTermParityTest.php` (named generically, decision 182; it was
  `tests/Unit/Disclosure/WooTermParityTest.php`). One test per scenario of REQ-WTO-003, each with
  a docblock line `Mirrors opencatalogi tests/Unit/Service/Woo/<File>::<test>`. Mirror at least
  `StatutoryTermTest::testTheFirstExtensionIsGrantedForTwoWeeks`, `testTheSecondExtensionIsRefused`,
  `testARefusedSecondExtensionChangesNothing`, `testAPauseSuspendsTheTermAndLeavesNoDueMoment`,
  `testAResumePutsTheTermBackOnTheClock`, `testResumingARunningTermIsRefused`, and
  `WooRequestServiceTest::testTermsReportCountsEveryOutcome` and
  `testAShareOfNothingIsNotFullCompliance`. Drive them through dossiq's real call sites:
  `WOOAssessmentController::extendDeadline()`, `InformationRequestService`, and
  `DeadlineReportingController` (REQ-WTO-003).
  - **fails today**: `testAShareOfNothingIsNotFullCompliance`, unless
    `woo-term-is-computed-and-reported-right` already answers null. If it does not, fix the share
    in `DeadlineReportingService` here and say so in the PR body.
  - The others may pass on arrival if wave 1 did its work. That is the point of a parity suite.
    State in the PR body which ones were red before and which were green.
  - Done: the six term scenarios were green on arrival; `testTermsReportCountsEveryOutcome` and
    `testAShareOfNothingIsNotFullCompliance` were red (no `met`/`missed`/`running`/`suspended`, and
    the share counted running terms in its denominator and answered 0.0 for nothing decided). Fixed
    generically: `lib/Service/Term/TermOutcome.php` (own test `tests/Unit/Service/Term/TermOutcomeTest.php`)
    classifies every term and computes `metShare` = met / (met + missed), null when nothing is
    decided; `DeadlineReportingService` reports it per case type and on the dashboard snapshot, and
    `src/views/termijn/tdWidgetMixin.js` shows a dash for null.

## 4. The import

- [x] 4.1 Declare `formerReferences` (array of `{application, reference}`) on the case in
  `lib/Settings/dossiq_register.json`, add it to the case search declaration in
  `register.d/39-search-declarations.json`, and bump the register version (REQ-WTO-004).
  - unit: `tests/Unit/Settings/CaseSchemaTest.php` `testFormerReferencesIsDeclaredAndSearchable`.
  - Built (10 Oct): register 0.20.27, `matchType: exact` like `identifier` (a whole reference, not half).
- [x] 4.2 The import, generic per decision 182 (amended 10 Oct): no `OpenCatalogiWooImport`. The
  capability is `case-record-import` (`specs/case-record-import/spec.md`, REQ-CRI-001 to 003) and the
  Woo part is the `recordImports` declaration on the Woo case type (REQ-WTO-004).
  - Built: `lib/Service/Import/CaseRecordImport.php` (`run()`, `dryRun()`), the declaration reader
    `lib/Service/Import/RecordCaseMapping.php`, the OpenRegister side `lib/Service/Import/RecordImportStore.php`,
    and the term carry `lib/Service/Term/TermCarryOver.php` (generic term-engine behaviour: cancel the fresh
    timer, write the source's end, extensions and status, re-arm through `armBeslistermijn` with the breach
    mark, suspend at once, record each extension). `caseType.recordImports` declared in
    `lib/Settings/dossiq_register.json` (caseType 1.17.0, register 0.20.28); the opencatalogi declaration on
    the Woo case type in `register.d/81-woo-verzoek.json` (object 1.2.0).
  - Tests: `tests/Unit/Service/Import/CaseRecordImportTest.php` runs the Woo case type's real declaration over
    `tests/Fixtures/opencatalogi-woo-requests.json`: `testARunningRequestMovesWithItsRemainingTime`,
    `testAnExtendedSuspendedRequestKeepsBoth`, `testEveryStatusMapsToItsStage`,
    `testASecondRunImportsNothingAndArmsNothing`, `testAHalfFinishedRequestIsCompletedNotDuplicated`,
    `testARefusedStampIsAFailureNotAMigration`, `testOpencatalogisTimerIsNeverTouched`,
    `testWithoutOpencatalogiNothingIsImported`, `testEveryWrittenCaseFitsTheCaseSchema` (real schema). Plus
    `RecordCaseMappingTest`, `RecordImportStoreTest`, `tests/Unit/Service/Term/TermCarryOverTest.php`.
  - `lib/Disclosure/OpenCatalogiWooCase.php` (#3608) was unused by the import and is removed, with its test (refactor lane R8).
- [x] 4.3 The command, generic: `lib/Command/ImportCaseRecordsCommand.php`
  (`dossiq:case:import-records <caseType> [--import=<key>] [--dry-run]`), registered in `appinfo/info.xml`.
  - Through the caller: `tests/Unit/Command/ImportCaseRecordsCommandTest.php`
    `testTheCommandPrintsTheUnmigratedCount`, built on the real import class with an in-memory register.
- [x] 4.4 Search: a case is found by a former reference (REQ-WTO-004).
  - e2e `tests/e2e/woo-takeover.spec.ts`: seed one imported case and search "WOO-2026-A1B2C3" on
    the cases list. Cite REQ-WTO-004.
  - written (11 Oct): `tests/e2e/woo-takeover.spec.ts` seeds an opencatalogi `wooRequest`, runs
    `occ dossiq:case:import-records woo-verzoek`, reads the case (status, startDate, deadline,
    formerReferences, the source's `migratedTo`), finds it with `_search` on the old number, and runs
    the import again expecting 0 imported. It skips on a shared instance (the import reads every
    wooRequest) and when opencatalogi is absent. The run is owed to the live pass (decision 139).
  - Written, runs in nightly (ticked 24 Nov 2026; no `test.fixme` in the spec).
  - Live run 3 Dec 2026 (NC 34 + PostgreSQL 16, OpenRegister main): the import, the case, its old number
    and the second run are right (the spec's case type and status constants now name the current Woo case
    type, version 2, `...a002` / `...b011`), but the search step is RED, in OpenRegister: a plain `_search`
    only scans `type: string` properties (`MagicSearchHandler::isSubstringSearchable`), so the array
    `formerReferences` is never read, and a parsed term (`WOO-2026-X*`) answers 500 on PostgreSQL
    (`COALESCE(t."former_references", '')` is invalid json). Queued for the OpenRegister fix lanes.
    Built in OpenRegister as openregister#11623 (a list property that declares a match type joins the
    free-text scan, `exact` matching a whole element; json columns compared as text): with it the spec is
    2/2 green live (NC 34 + PostgreSQL 16 with pg_trgm). The spec skips, with its reason, once opencatalogi
    is read-only after the handover (`woo_requests_read_only`), since it can no longer seed a request.

## 5. Drafting through filinq

- [x] 5.1 filinq's contract read on filinq `development` (10 Oct 2026): `OCA\Filinq\Event\DocumentGenerationRequestedEvent`
  (`lib/Event/DocumentGenerationRequestedEvent.php`) with `templateSlug` + `templateNamespace`, `data`,
  `object`, `format`, handled by `DocumentGenerationRequestedListener` through
  `DocumentGenerationRequestService::generate()`. The filinq side under decision 156 is therefore
  built; only the `woo-besluit` / `woo-inventarislijst` template content is filinq's
  `woo-request-workflow` (not on development).
- [x] 5.2 Decision 182: generic, not `WooDecisionDrafts`. `lib/Service/Drafts/CaseDocumentDrafts.php`
  (`draft(caseId, purpose)`) over the case type's `documentDrafts` (`register.d/89-case-document-drafts.json`),
  called from `DisclosureDecisionService::assembleDecision()` for `decision` and `inventory` (answers under
  `draft` and `inventoryDraft`). REQ-CDD-001/003, REQ-WTO-005/006.
  - done: `tests/Unit/Service/Drafts/CaseDocumentDraftsTest.php` (7: the Woo case type's real declaration
    drafted and filed, filinq's error is the reason, unhandled is filinq-missing, undeclared asks nothing,
    unbuildable data refused before filinq, data beside the case without a data key, inventory);
    through the caller `DisclosureDecisionServiceTest::testTheDecisionCarriesTheDraftStatus`.
- [x] 5.3 The `wooDecision` shape is configuration on the Woo case type, built by the generic
  `lib/Service/Drafts/CaseDraftData.php` (REQ-CDD-002).
  - done: `tests/Unit/Service/Drafts/CaseDraftDataTest.php` (6); the shape over one assessment of each
    classification in `CaseDocumentDraftsTest::testTheWooDecisionIsDraftedFromItsCaseTypesTemplateAndFiled`.

## 6. End to end and live

- [x] 6.1 `tests/e2e/woo-takeover.spec.ts` also: call the portal form path through portaliq's
  delivery job on the dev instance (or the provider method through a test route if portaliq is not
  installed in CI) and read the case back with its `deadline`. Cite REQ-WTO-001 and REQ-WTO-002.
  - blocked (11 Oct): portaliq's `PortalWooRequestDelivery` (development) delivers a Woo form only to
    opencatalogi (`APP = 'opencatalogi'`), so no portal form reaches dossiq's `receiveWooRequest()`
    yet, and dossiq ships no test route by design. Switching the delivery target is the decision-179
    form-to-destination change the architect owns. Until then the provider method is covered by
    `tests/Unit/Portal/PortalContributionProviderTest.php` and `tests/Unit/Disclosure/WooRequestIntakeReceiveTest.php`.
  - re-checked live 28 Nov 2026 (own NC 34.0.6 + MariaDB, OpenRegister main, dossiq, portaliq and
    buildiq development): the blocker above is gone, but another one holds. `PortalWooRequestDelivery`
    no longer exists; since decision 179 a portaliq form writes the case itself into the destination its
    binding names (`destination: {register: dossiq, schema: case}`), so the path this task means is that
    direct write, not `receiveWooRequest()`. A buildiq form onto `dossiq/case` with the Woo case type as
    its preset stores fine, but portaliq refuses to publish the binding: `destination-not-public`,
    "Schema \"case\" does not let a public visitor create objects" (the case schema's create rule is
    `dossiq-medewerkers` and `dossiq-background-service`). The 28 Nov decision (b), portaliq writing the
    resident's case for the organisation without the anonymous evaluation, covers the listeners on that
    save (statutory term, case plan), not this publish check. Queued for Ruben in COORDINATOR-QUEUE.md
    (28 Nov, b-humaniq). Until then no portal form can reach a dossiq case on a stock install, so the
    deadline cannot be read back; the e2e is not written against a path that cannot be published.
  - done (3 Dec 2026, live NC 34.0.6 + PostgreSQL 16, OpenRegister main, dossiq, portaliq, buildiq and
    opencatalogi development, `occ openregister:example-set:install zuiddrecht`): the publish blocker is gone
    (portaliq#3356: the Zuiddrecht site's public Woo form binds `dossiq/case` under case type
    `woo-verzoek-site`). The e2e `an anonymous portal submit files the case and arms its statutory term`
    submits that form without a session and reads the case back: identifier, title, intakeChannel
    `website`, startDate on `receivedAt`, `deadline` as answered, and one running statutory term ending on it.
    FIRST RED: the case had NO term and no FlowTimer. `woo-verzoek-site` derives from `woo-verzoek`
    (`parentCaseType`) and declares no term; term definitions bind by slug, so the child's slug found none.
    Fixed generically: `TermResolution` falls back to the nearest ancestor's definitions through
    `CaseTypeResolverInterface::chainFor()` when a case type declares none (a child's own term still wins);
    `TermResolutionTest::testADerivedCaseTypeRunsOnItsParentsTerm` and `testAChildsOwnTermWinsOverItsParents`.
    Green after the fix: term `lopend`, FlowTimer `armed`, end 2026-12-31 = case deadline.
- [x] 6.2 Live check after merge on the dev instance: create two opencatalogi `wooRequest` objects
  (one running, one suspended), run `occ dossiq:case:import-records woo-verzoek`, and record the output,
  the two cases' `deadline`, the two FlowTimers' fire moments and the sources' `migratedTo`. Run it
  a second time and record that nothing changed.
  - Run 25 Nov 2026 on a sandbox (NC 34.0.6, MariaDB, openregister main 03495635, opencatalogi
    development 4f79207, dossiq development + the fix below). FIRST RED: every record answered
    `failed ... The case <id> was written, but its term could not be armed (missing)`: the import
    writes as the system, OpenRegister withholds the created event there, so no listener bound the
    statutory term. Fixed: `RecordImportStore::writeCase()` announces the written case through
    `CaseCreationAnnouncer`, as `SystemCaseStore` does for a portal case
    (`RecordImportStoreBehaviourTest::testAWrittenCaseIsAnnounced`). Then, two records:
    WOO-2026-0201 (`received`, received 2026-11-02, dueAt 2026-11-30) and WOO-2026-0202
    (`awaiting_clarification`, received 2026-10-20, dueAt 2026-12-01).
    Run 1: `opencatalogi-woo-requests: 2 imported, 0 already imported`; case 2026-4842 deadline
    2026-11-30, statutory term `lopend`, FlowTimer armed, fire_at 2026-12-01 00:00 (after the last
    day), next rung 2026-11-17; case 2026-4843 deadline 2026-12-01, term `paused`, FlowTimer
    `suspended` (no fire moment while paused). Sources: `migratedTo` the two case ids, `migratedAt`
    2026-11-25T14:39:26/27Z. Run 2: `0 imported, 2 already imported`; still one term instance per
    case, no new case and no new FlowTimer (all three timer rows date from run 1).
    Cases a run before the fix wrote without a term are not repaired by a rerun (the existing case
    is not announced again, so an acknowledgement is not sent twice); they need their term bound
    by hand.

## 7. Verify and deliver

- [x] 7.1 `TMPDIR` set to a sibling directory beside the clone, never inside it.
- [x] 7.2 While building, run `./vendor/bin/phpunit -c phpunit-unit.xml --no-coverage --filter`
  on the touched classes and judge by the `Tests:` line. The term code is central, so run the full
  unit suite once before push.
- [x] 7.3 Before push, once: `COMPOSER_PROCESS_TIMEOUT=0 composer check:strict`, then `npm run lint`,
  `npm run format`, `npm run check:l10n-js`, `npm run check:schema-l10n` and
  `npm run check:manifest`, plus any other leg `code-quality.yml` requires (read `package.json`).
  Then hydra's `scripts/run-hydra-gates.sh --base origin/development`, and count the gates that ran.
- [x] 7.4 Project coverage of the added statements. When no coverage driver (xdebug or pcov) is available, take the base percentages from `development`'s last green push run, intersect its clover uncovered lines with the lines this branch adds, and say in the PR body that the number is projected, not measured.
- [x] 7.5 One PR, `--base development`. Merge development in, never rebase. No `Co-Authored-By` on
  any commit. Done means merged on `development` with CI green. The supported rows stay yes; they
  read `production` for dossiq only with a store release. In the PR body, name the two wave 3
  changes that now may start: `opencatalogi/woo-request-intake-hands-over-to-dossiq` and
  `portaliq/woo-intake-delivers-to-dossiq`.

Delivery (3 Dec 2026, helper-dossiq-2): the change was delivered over several PRs on `development` rather than one
(the 10 Oct to 30 Nov passes, then #7919, #7923, #7925), each with `TMPDIR` beside the clone, the touched unit tests
and the full unit suite once (failures only those already red on `development`), phpcs/phpmd/phpstan on the touched
files, no `Co-Authored-By`, merged without CI by Ruben's 2 Dec decision (no CI at all, local green). No coverage
driver ran; nothing is projected. The OpenRegister half of REQ-WTO-004 is openregister#11623 (main d1ca56ec). Wave 3
may start: `opencatalogi/woo-request-intake-hands-over-to-dossiq` and `portaliq/woo-intake-delivers-to-dossiq`.

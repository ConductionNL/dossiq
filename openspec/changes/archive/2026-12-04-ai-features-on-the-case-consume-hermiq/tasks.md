# Tasks: ai-features-on-the-case-consume-hermiq

Tier: V1. Kind: code. Size M. dossiq's half of hermiq#896, #898, #899, #900 and
#902.

The file paths below say where each task landed. This repo's PHP suite lives
under `tests/Unit/`, and its Vue specs under `tests/vitest/`.

- [x] 1.1 A case type declares, per AI feature, the surface it appears on:
  `case`, `intake` or `none` (D-1). Features are named by the slug hermiq
  registers them under, so one feature is one thing across the two apps.
  - `@spec openspec/changes/ai-features-on-the-case-consume-hermiq/specs/ai-features-on-the-case/spec.md#requirement-a-case-type-declares-which-ai-features-are-on-and-where-they-appear-req-aic-01`
  - `lib/Settings/register.d/43-case-type-ai-features.json` (`caseType.aiFeatures`,
    an object whose values are `case`, `intake` or `none`; no provider, model
    or residency), register 0.20.25, info.xml bumped; en/nl l10n.
    Test: `tests/Unit/Service/Ai/CaseTypeAiFeaturesDeclarationTest.php`.
- [x] 1.2 An undeclared feature renders nothing and makes no call.
  - `lib/Service/Ai/CaseTypeAiFeatures.php`; tests
    `tests/Unit/Service/Ai/CaseTypeAiFeaturesTest.php` and
    `AssistantControllerTest::testAiFeaturesAsksNobodyWhenTheCaseTypeDeclaresNothing`.
- [x] 2.1 Read which provider each declared feature uses and where it runs, from
  hermiq's register (D-2). No provider, model or residency is stored here.
  - `lib/Service/Assistant/HermiqAiFeatureClient.php::featureResidency()`,
    joined in `AssistantController::aiFeatures()`; test
    `AssistantControllerTest::testAFeatureHermiqDoesNotKnowIsUnavailableAndNotLocal`.
- [x] 2.2 An absent hermiq reports every declared feature as unavailable, never
  as local.
  - Tests: `tests/Unit/Service/Assistant/HermiqAiFeatureClientTest.php`
    (absent: empty map and no request; unreachable: empty map; a refusal keeps
    hermiq's gate) and
    `AssistantControllerTest::testAnAbsentHermiqReportsEveryDeclaredFeatureUnavailable`
    over the real client.
- [x] 3.1 A feature that reads a document carries the reference, and a request
  without one is refused before it is sent (D-3).
  - `src/services/caseAiFeatureGateway.js` (`runFeatureOnDocument`,
    `refusalSentence`), not the PHP path first written here: hermiq reads the
    document in the signed-in person's Files, so the call is made in the
    handler's own session. Through dossiq's backend it would be read as the
    hermiq service account instead.
  - hermiq side, built under decision 156: hermiq#1148,
    `POST /api/ai-features/{slug}/run-on-document` (the reference reaches every
    pre-call gate, and a refusal is a 422 naming the gate).
  - Test: `tests/vitest/caseAiFeatureGateway.spec.js` (no reference means no
    request; the reference travels; a refusal carries hermiq's gate; a
    transport failure is not dressed up as a refusal; the sentence names the
    feature and the reason).
- [x] 3.2 A refusal is rendered with the feature and the reason named, carrying
  hermiq's own gate name rather than a generic failure.
  - `src/components/case/CaseAiFeaturesPanel.vue` (board DqCaseAssistant), the
    `assistant` sidebar tab on CaseDetail (`src/manifest.json`,
    `src/registry.js`). Each feature the case type places on the case shows
    where it runs (`whereItRuns`, unavailable never local); a run picks a case
    document and goes through `caseAiFeatureGateway`; a refusal is a warning
    card with `refusalSentence` and `Gate: <gate>`, a transport failure a
    separate line. Reads: `src/services/caseAiFeaturesApi.js` (the case type's
    declaration first, so an undeclared case type asks nobody).
  - Tests: `tests/vitest/caseAiFeaturesPanel.spec.js` (redaction refusal with
    the gate, no-document refusal before any request, transport failure apart,
    output, no run for an unavailable feature, unreadable panel),
    `tests/vitest/caseAiFeaturesApi.spec.js`.
- [x] 4.1 Ask hermiq which group an incoming report belongs to, and render the
  count with the near-duplicates beside it (D-4).
  - Backend built: `lib/Service/Ai/ReportGroupingConsumer.php`. A case type
    declares grouping as `aiFeatures["report-similarity"]` (hermiq's own name:
    its endpoint and audit action). hermiq's evaluation ADDS the report to a
    group, so a new case is placed exactly once, off the request
    (`Listener/ReportGroupingOnCreateListener` -> `BackgroundJob/ReportGroupingJob`,
    as the background service account), and the group id is kept on the case
    (`case.reportGroupId`, register fragment 44, register 0.20.26). Opening the
    case reads the group as it now stands, never placing it again:
    `GET /api/report-group?caseId=` (`ReportGroupController::show`, through
    `HermiqAiFeatureClient::group()`).
  - Tests: `ReportGroupingConsumerTest`, `ReportGroupingOnCreateListenerTest`,
    `ReportGroupingJobTest`, `ReportGroupControllerTest`,
    `ObjectListenerRegistrarTest::testTheReportGroupingIsRegisteredOnCreation`.
  - Rendered on the case: `CaseAiFeaturesPanel.vue` "Reports like this one",
    the count and the near-duplicates (hermiq's uncertain members) linked to
    their cases; an unavailable group names hermiq's reason and gate; a case
    type that does not group shows nothing (`groupView`). Tests:
    `caseAiFeaturesPanel.spec.js::shows the group count with the near-duplicates beside it`,
    `caseAiFeaturesApi.spec.js` (groupView). New scenario "A report shows the
    count of its group" added to the spec for what the case shows.
- [x] 4.3 Collapse a group into one item in the queue (scenario "Two hundred
  reports read as one item with a count"). Not built: the case list has no
  grouped-row rendering, and board DqCaseAssistant covers the case only. Needs
  a queue board, or a nextcloud-vue index grouping by `reportGroupId`.
  - Built 4 Dec 2026 (helper-dossiq-1). DECISION (lane, RUBEN ASLEEP): "the
    queue" is the handler's own queue (My work, `PersonalQueue`), which dossiq
    serves itself (`GET /api/personal-queue`), so no library grouping is
    needed; the team case list keeps one row per case. `ReportGroupFold` folds
    the case items that share a `reportGroupId` after ordering: the group's
    most pressing report keeps its place and carries `groupCount` and
    `groupNote` ("200 reports in this group", nl "200 meldingen in deze
    groep"), the group's other reports leave the list; a group of one, or an
    item that is not a case, is unchanged. Each report stays its own case and
    is confirmed on its own (4.2). The page shows the note under the title
    through CnWorkQueue's `subField` (already in nextcloud-vue 2.312.0-dev.6).
    Tests: `ReportGroupFoldTest` (two hundred reports read as one item with the
    count; only a case is grouped; the personal queue shows the group once).
- [x] 4.2 A group changes no confirmation of receipt: the count owed is read
  from the reports, never from the group.
  - `ReportGroupingConsumer::confirmationsOwed()` counts distinct reports and
    takes no group; the acknowledgement stays queued per case by
    `AcknowledgementOnCreateListener`, which the grouping does not touch.
    Tests: `ReportGroupingConsumerTest::testGroupingDoesNotReduceTheConfirmationsOwed`
    and `::testDossiqHoldsNoSimilarityScoringOfItsOwn`.
- [x] 5.1 Declare a create-only intake tool annotated as hermiq's grant
  requires, and the read tools for the outbound surface (D-5).
  - `lib/Service/Mcp/IntakeTools.php` (`dossiq.fileCase`: `citizenIntake` mark,
    `scope: create`, `action: create`, `reach: instance`), listed in
    `lib/Mcp/DossiqScannableServices.php`; the six curated reads carry
    `outsideAgent`. The hand-written `DossiqToolProvider` is gone
    (dossiq-mcp-adoption), so the path in the original text no longer exists.
  - Tests: `IntakeToolsTest::testTheToolCarriesTheMarkAndTheCreateTaxonomyHermiqReads`,
    `DossiqScannableServicesTest::testOnlyTheCreateToolCarriesTheIntakeMark`,
    `DossiqScannableServicesTest::testOnlyTheReadsAreOfferedToTheOutsideSurface`.
  - Needs openregister#4546 (reach) and the annotations PR (decision 177) on
    the instance, and hermiq's intake recognition PR, before hermiq sees it.
- [x] 5.2 The intake tool files through the creation path the create form
  already uses, with its own validation, and refuses what that path refuses.
  - `lib/Service/Intake/CaseIntakeFiling.php`: one `saveObject()` on the case
    schema as the caller (the create form's `createOverride` saves the same
    way), allowlisted payload, published case type by id or identifier, no
    intermediate intake object (decision 179).
  - Tests: `CaseIntakeFilingTest` (the write, the identifier lookup, the payload
    against the real case schema, a missing subject, a draft-only case type,
    a refusal from the create path and from RBAC, no storage),
    `IntakeToolsTest::testARefusalIsThrownWithDossiqsSentence`.
- [x] 5.3 Declare the request catalogue hermiq classifies from.
  - Configuration, not a list in code: a case type is a request type when it is
    published and places an AI feature on the `intake` surface
    (`caseType.aiFeatures`). `lib/Service/Intake/RequestCatalogue.php` lists
    them, one entry per identifier (the `type` `dossiq.fileCase` accepts).
  - Declared as the read tool `dossiq.requestCatalogue`
    (`IntakeTools::requestCatalogue`, scope read, reach user, `outsideAgent`,
    no intake mark). New scenario "The request catalogue is the case types
    declared for intake".
  - Tests: `tests/Unit/Service/Intake/RequestCatalogueTest.php`,
    `IntakeToolsTest::testTheRequestCatalogueIsTheCataloguesEntries`,
    `DossiqScannableServicesTest` (read tools, reach, outside surface).
  - hermiq side: `IntakeController::conclude` takes the catalogue as a request
    parameter; whoever drives the intake reads it from this tool. A case type
    must declare an intake feature (for example `"conversational-intake":
    "intake"`) before it appears.
- [x] 6.1 Ship the initial prompt library into hermiq and stop owning it
  (REQ-AIC-06).
  - Data, not code: `lib/Settings/assistant-prompts.json` (usage scope
    `dossiq-case`, four prompts labelled after board DqCaseAssistant).
  - `lib/Repair/ShipAssistantPrompts.php` (post-migration and install) hands
    them to hermiq's `AssistantPromptLibrary::seed('dossiq', ...)` under the
    system identity. hermiq skips every prompt an administrator touched, so a
    rerun restores nothing. No hermiq, or no seedable library: a warning, no
    failure. Test: `tests/Unit/Repair/ShipAssistantPromptsTest.php` (the scope
    matches what the case reads back, absent hermiq, no library, unreadable file).
  - Read back from hermiq only: `GET /api/assistant/prompts`
    (`AssistantController::prompts`, over `HermiqAiFeatureClient::prompts()`,
    which had no caller), rendered as "Questions" in `CaseAiFeaturesPanel.vue`;
    a click asks the case assistant (`converse`). Tests:
    `AssistantControllerTest::testThePromptsOfferedOnACaseComeFromHermiq`,
    `::testPromptsAreRefusedWithoutASessionAndEmptyWithoutHermiq`,
    `caseAiFeaturesPanel.spec.js` (questions), `caseAiFeaturesApi.spec.js`.
  - Not moved: `AiPromptFactory`'s templates (classification, extraction,
    summaries) are what dossiq's own AiService sends, not prompts the
    assistant offers on a case; their move belongs to whoever retires AiService.
- [x] 7.1 Fix the `AuditTrailMapper` stub's return type, which is `object`
  where OpenRegister returns `AuditTrail` (D-6).
  - `tests/Stubs/Db/AuditTrailMapper.php`: `createAuditTrailEntry(): AuditTrail`
    (landed in #2896 and #2981); `tests/Unit/Support/StubApiDriftTest.php`
    compares return types when both sides declare one.
- [x] 7.2 Stop `AiSettingsControllerShapeTest` restating the feature list
  `ConfigKeys` already holds (D-6).
  - `tests/Unit/Controller/AiSettingsControllerShapeTest.php::switchKeys()`
    derives the feature flags from `ConfigKeys::ALL` (5 tests green, 10 Oct).
- [x] 8.1 Unit tests: the declaration, the unavailable-not-local read, the
  missing-reference refusal, the grouping render, the acknowledgement count and
  the intake tool's delegation.
  - All present: `CaseTypeAiFeaturesDeclarationTest`, `HermiqAiFeatureClientTest`,
    `AssistantControllerTest`, `caseAiFeatureGateway.spec.js`,
    `caseAiFeaturesPanel.spec.js`, `caseAiFeaturesApi.spec.js`,
    `ReportGroupingConsumerTest`, `IntakeToolsTest`, `CaseIntakeFilingTest`.
- [x] 8.2 e2e coverage or a reason-bearing exclusion per scenario, per gate 19.
  - `tests/e2e/ai-features-on-the-case.spec.ts` written (hermiq's answers
    routed in the browser, dossiq's page real). Run it: (live pass, decision 139).
  - Live pass 2026-11-20 (throwaway rig, NC 34.0.6 with dossiq development 5b6450ef77 and openregister main ce0543d6): tests/e2e/ai-features-on-the-case.spec.ts passed 4/4 after opening the case sidebar from the More menu, where the Assistant tab now lives.

## Rescue, 2026-09-18: the client has its caller

`feat/ai-features-on-the-case-consume-hermiq` had no pull request of any state,
merged cleanly, and still failed the dark-capability guard: it shipped
`HermiqAiFeatureClient` and nothing called it.

**It has a caller now, and building it meant building 1.2 first**, because the
caller could not exist without the declaration it reads:

- `Service\Ai\CaseTypeAiFeatures` (task 1.2) answers which features a case type
  placed on which surface — `case`, `intake` or `none` — naming them by
  hermiq's own slug so one feature is one thing across the two apps.
- `AssistantController::aiFeatures()` and `GET /api/assistant/ai-features` join
  that declaration to `HermiqAiFeatureClient::featureResidency()`.

**The declaration is read locally FIRST, and hermiq is asked only when
something was declared.** That is REQ-AIC-01 and it is a privacy rule before it
is a feature flag: an undeclared case type must not have its cases sent
anywhere to find out what is available. An empty declaration reaches no
network at all.

**A feature declared here but unknown to hermiq is reported unavailable, never
as local.** An unknown residency shown as "here" is the one wrong answer this
endpoint could give, and REQ-AIC-02 is explicit that dossiq holds no provider,
model or residency of its own.

`none` is kept as a declaration rather than collapsed into absence: an
administrator who considered a feature and switched it off has said something,
and a later reader needs that apart from a case type nobody has looked at.

**Still open on this change**, and not claimed by this rescue: 3.1's
`CaseAiFeatureGateway` (the document-reference refusal), 3.2's
`CaseAiFeaturesPanel.vue`, and 4.1's `ReportGroupingConsumer`. The endpoint is
the surface's contract; the panel that renders it is nextcloud-vue's and
dossiq's Vue half.

# Tasks: procedures-are-configuration-dossiq

Lane order, waits and file coordination: hydra `openspec/changes/procedures-are-configuration/tasks.md`.

- [x] **T01** Inventory (`inventory.md`)
- [x] **T02** R1 package installer reads `lib/Settings/packages/`; bezwaar, VTH, besluitvorming, subsidie and DSO seeds become packages; 24 seeder classes deleted
  - Measured 5 Dec 2026 against `development` at c2ce7dc4: `Repair/InstallShippedPackages` installs every package under
    `lib/Settings/packages/` (`Service/CaseDefinition/PackageDirectory`, `occ dossiq:package:install` for one), and the
    packages `bezwaar-beroep`, `vth`, `besluitvorming`, `subsidie` and `dso-intake` are there with 18 others. 22 of the
    24 classes inventory.md lists under `seed` are gone.
  - The two left are not seeders: `Repair/MigrateGrantSchemeToCaseType` moves existing `subsidieRegeling` rows onto case
    types and `Repair/RealignLhsActorTypeVocabulary` repairs rows an earlier rename broke. Both act on data an older
    instance already holds, which no package can carry. DECISION (dossiq-2, 5 Dec 2026): they stay as upgrade
    migrations and retire with the next release that stops supporting upgrades from before them.
- [x] **T03** Package install CI job: install every package on a clean instance, read rows back through the API
  - `tests/packages/read-back.py` (5 Dec 2026). It runs `occ dossiq:package:install --all`, checks GET `/api/packages`
    says each installed version is the shipped one, and reads every shipped row with an id back through
    OpenRegister's GET `/api/objects/dossiq/{schema}/{id}` (example rows only with `--examples`, since they are
    written only on an instance that opted into example data). A job rather than a workflow: lanes run no GitHub CI
    (Ruben, 2 Dec 2026), so it runs on a live instance.
  - Run 5 Dec 2026 on a fresh NC 34 + PostgreSQL 16, OpenRegister main 723bae8f, integriq development 1be5825: exit 0,
    23 of 23 packages OK, 1189 rows read back. Without integriq, `dso-intake` is refused with "needs integriq's schema
    'dso_verzoek', and integriq is not installed" and the script reports SKIP, as designed.
  - One row reads as adopted, not missing: `wmo-melding`'s case type. `register.d/30-beschikking.json` ships a case type
    with the same identifier, the import writes it first, and the installer adopts it and points the package's status
    types at it (8 status types on the adopted id). Working as built; the duplicate case type row in that fragment is
    for T02-style cleanup when 30-beschikking becomes a package.
- [ ] **T04** R2 StUF, DigiD, eHerkenning and external ZGW and ZTC clients out to integriq
  - Open (5 Dec 2026): a move into integriq per adapter (StufZkn, DigiD, eHerkenning, ZGW/ZTC clients); hydra R2 puts it after L4 `adopt-connection-registry`. Its own change per adapter, not one PR.
- [x] **T05** R2 BRP, KvK and BAG through integriq property sources; LibreSign to filinq
  - Open (5 Dec 2026): hydra R2 'after': waits on integriq property sources and filinq's LibreSign surface.
  - Done, measured 7 Dec 2026 (app lane dossiq-p1) on development: of the 20 `brp-kvk-bag` classes inventory.md
    lists, 19 are gone, retired by `bag-client-retired`, `bag-routes-retired`, `kvk-client-retired` (archived 30 Oct)
    and `brp-client-retired` (archived 28 Nov). integriq serves all three as property sources
    (`lib/PropertySource/Provider/BrpPropertySource.php`, `KvkPropertySource.php`, `BagPropertySource.php`,
    integriq development 0642ab3), and dossiq declares the field's source with `x-openregister-property-source`
    and ships no resolver. The one left, `Listener/LocationBagValidationListener.php`, is not a client: it guards a
    `location` save that claims `source = bag` and asks integriq's `BagObjectReader` whether the BAG holds the
    nummeraanduiding, so it stays as the consumer side. LibreSign: the four `Libresign*` classes are gone;
    `Service/Signing/DocumentSigningRequester` raises filinq's `DocumentSigningRequestedEvent` and
    `SigningConcludedListener` hears the outcome (`signing-through-filinq`, archived 16 Nov).
- [ ] **T06** R3 LHS onto OpenRegister DMN; dwangsom and notice of default onto C16; inspection checklist onto C18
  - Open (5 Dec 2026): carried by `inspection-checklists-onto-task` (C18, lane dossiq-3) and OpenRegister DMN; dwangsom onto C16 has no change yet.
  - 7 Dec 2026, laptop lane localhost-1: the drains and repair counts this row waits on are measured zero on the laptop demo host (dossiq#8889: portaalVerzoek, soft-deleted cases, embedded objection audit, tenancy unmigrated, inspection carry-over, one-term unbound rows, CMMN case plans). What is left is build work for a cloud lane, handed back in COORDINATOR-QUEUE.md.
- [ ] **T07** R4 subsidie package
  - Open (5 Dec 2026): hydra R4 runs after R3 ships C16 (T06). The `subsidie` package itself ships (T02); left is the grant code onto configuration.
  - 7 Dec 2026, laptop lane localhost-1: the drains and repair counts this row waits on are measured zero on the laptop demo host (dossiq#8889: portaalVerzoek, soft-deleted cases, embedded objection audit, tenancy unmigrated, inspection carry-over, one-term unbound rows, CMMN case plans). What is left is build work for a cloud lane, handed back in COORDINATOR-QUEUE.md.
- [x] **T08** R5 decision document, frozen record, numbered series, reference guard
  - Done 10 Dec 2026 (helper-dossiq-1): paths 1 (beschikking) and 2 (grant) are on the core; path 3 (bezwaar) is
    T10's and path 4 (Woo) is T11's, as the path order below says.
  - Open (5 Dec 2026): hydra R5 moves wait on `dossiq-decisions-to-decidiq` (lane dossiq-3).
  - Re-measured 7 Dec 2026 (app lane dossiq-p1, development): the wait is gone. `dossiq-decisions-to-decidiq` has one
    open task left, the `decisionTable` schema retirement, which waits on a drain and touches none of these classes.
    So T08 is unstarted code, not blocked. Of inventory.md's 21 C03 rows, 3 are gone (`DecisionDocumentAdapterRegistrar`,
    `SigningAdapterInterface`, `MockSigningAdapter`: signing is filinq's now, T05) and 18 are left:
    `BeschikkingController`, `BezwaarDecisionController`, `ObjectionDecisionListener`, `BeschikkingGenerationService`,
    `BeschikkingService`, `BesluitMaterialisationService`, `BezwaarDecisionDelegationService`,
    `DisclosureDecisionService`, `Grant/GrantDecisionService`, `Objection/DecisionService`,
    `Objection/DecisionValidator`, and under `Service/DecisionDocument/` `CaseRemedy`,
    `DecisionDocumentRepository`, `FilinqTemplateEngineAdapter`, `MockTemplateEngineAdapter`,
    `RemedyClauseDeclaration`, `TemplateAdapterChoice`, `TemplateEngineAdapterInterface`. Of C04, `DecisionDocumentImmutabilityListener` is gone
    (frozen beschikking is guarded at OpenRegister's own pre-persist listeners, frozen-beschikking-and-numbered-successor);
    `DecisionDocument/AuditPacketBuilder` and `Grant/BewijsstukService` are left. Numbered series and the reference guard
    have no inventory row; the numbered successor ships (`BeschikkingService::issueSuccessor`). The work is one
    generic decision-document core that the beschikking, bezwaar, Woo and grant paths call, then the per-procedure
    classes shrink to configuration; one change per path, not one PR.
  - Path order, read 7 Dec 2026 (b-dossiq, development eb3e5272). The core exists and has no caller:
    `DecisionDocumentLifecycle` (REQ-DDC-001 to 005; `NoDarkCapabilityTest::DARK_TODAY` names it), and its rows
    already share schema `beschikking` and its declared lifecycle (archived `decision-lifecycle-on-the-register`,
    union of both edge sets). What each path waits on:
    1. **Beschikking first** (`BeschikkingService`, same schema and statuses). Its approval is the mandate check
       (`akkoord()` through `MandaatVerifier`); the core approves through `DecisionAuthority`, which nothing binds
       yet. That binding is T12 (decidiq mandate registry, `DecidiqMandates` in dossiq#8879, leased). Starts when
       T12 merges: bind the authority, then `akkoord`/`onderteken`/`verzend`/`archive` call `transition()`, and
       `approved-mandate` and `received-confirmation` stay as the beschikking kind's extra edges.
       7 Dec 2026 (dossiq-p1): T12's ask side is built (mandate-matrix-asks-decidiq 1.1 to 1.5, dossiq#9051), and
       `DecisionAuthority` is now bound to decidiq (`Mandate/DecidiqDecisionAuthority`: decidiq's check on the
       definition's `authorityAct` and the document's `feeAmount`; 403 not authorised, 503 cannot answer). What is
       left of path 1 is moving `akkoord`/`onderteken`/`verzend`/`archive` onto `DecisionDocumentLifecycle::transition()`.
       Note for that move: the core's `decisionDocuments[].authorityAct` is one act per document kind, while the
       beschikking's approval asks per kind of decision (`caseType.decisionActs`, decided 7 Dec 2026 option (c)).
       Keep `decisionActs` as the beschikking kind's act source (falling back to `authorityAct` only if the coordinator
       decides so), or the toekenning/rejection split is lost.
       7 Dec 2026 (dossiq-p1): done on the core. `DecisionDocumentDefinition::actFor()` answers the act for a
       document's `decisionType` from the kind's `decisionActs`, else the case type's `decisionActs`, else
       `authorityAct`, and the lifecycle's approval asks that act (REQ-DDC-003). Left of path 1: the beschikking's
       stored statuses (`approved-mandate`, `received-confirmation`) next to the core's generic ones, then
       `akkoord`/`onderteken`/`verzend`/`archive` onto `transition()`.
       8 Dec 2026 (helper-dossiq-1): `akkoord` is on the core. A kind may store a generic status under its
       own name (`statusNames`; the beschikking stores `approved` as `approved-mandate`) and may require an
       act (`authorityRequired`); `DecisionAuthority` answers decidiq's allocation, so the core's approval
       records `approvedAct` and `approvedUnder` and `akkoord` writes `mandateGranted` from them.
       `MandaatVerifier::definitionFor()` gives the beschikking kind (defaults under the case type's
       `decisionDocuments.beschikking`) and no longer asks decidiq itself. Left of path 1: `onderteken`
       (filinq's signing request, then the core's `signed`), `verzend` and `archive` onto `transition()`;
       `received-confirmation` has no generic status and stays the beschikking's extra edge.
       8 Dec 2026 (helper-dossiq-1, on dossiq#9059): `verzend` asks the core too. `DecisionApproval` is now
       `DecisionDocumentSteps` (approve and send). Before anything is dispatched, `DecisionDocumentSending` has it
       check the declared lifecycle and ask the core for the sent status, so a refusal leaves nothing sent; the
       status stored and logged is the name the core answers.
       When the letter went out stays the transport's `dispatch.sentAt`. Left of path 1: `onderteken` (filinq's
       signing request; the core's `signed` needs the signature, which filinq's conclusion brings) and
       `archive` (the core allows `sent -> archived` only; the beschikking also archives from
       `received-confirmation`, which needs an extra-edge design first).
       8 Dec 2026 (helper-dossiq-1, on dossiq#9060): `archive` asks the core too. A kind may declare stored
       statuses that act as a generic one (`statusAliases`; the beschikking's `received-confirmation` acts as
       `sent`), so a confirmed receipt archives as a sent beschikking. `DecisionDocumentArchive` has
       `DecisionDocumentSteps` check the declared lifecycle and ask the core before anything is ingested, and log
       the move as the system. Left of path 1: `onderteken` (the core's `signed` needs the signature that filinq's
       conclusion brings, so the core's step belongs in `SigningConclusionRecorder`, not in the request) and the
       move into `received-confirmation`, which nothing in dossiq makes today.
       8 Dec 2026 (helper-dossiq-1, on dossiq#9061): signing asks the core too, so **path 1 is done**: every
       status change of a beschikking (approval, the signature filinq concludes, sending, archiving) is the
       core's `transition()`, behind the declared lifecycle's guard. `SigningConclusionRecorder` writes the
       signature, has `DecisionDocumentSteps` ask the core for `signed` (which needs that signature), and records
       the request as not concluded when the core refuses. The beschikking kind names no number series: it is
       numbered at birth (decision 167), so the core does not number it again at signing. `onderteken` itself
       only asks filinq and moves no status. Next is path 2 (grant), which waits on the DqGrant board answer.
    2. **Grant** (`Grant/GrantDecisionService`) has no approval step and stores `status` draft/granted/withdrawn on
       `subsidieBeschikking`, not `currentStatus`. Moving it adds an approval step the grant board DqGrant does not
       draw and migrates stored grant decisions, so it follows the board answer of question Q1 (design.md, Screens).
       Decided 8 Dec 2026 (coordinator, delegated by Ruben; option (a)): a grant kind on the core with
       `authorityRequired` false, `statusNames` granted = sent, withdrawal as the grant's own edge, and a repair step
       moving the stored `status` to `currentStatus`. DqGrant stays as drawn.
       10 Dec 2026 (helper-dossiq-1): **path 2 is done**. `Grant/DecisionStatusMoves` is the grant kind on the core
       (no mandate act, no remedy clause, the signer recorded from the session is the signature; `sent` stored as
       `granted`; `withdrawn` reads as `archived`, so a withdrawn grant moves nowhere). Signing asks the core for
       `approved` (as the signer, since DqGrant draws no approval step) and then `signed`; granting asks it for
       `sent`; a signed or granted grant is not signed or granted again (400 with the core's sentence).
       `subsidieBeschikking` 1.1.0 carries `currentStatus` (and `approvedBy`, `approvedAt`, `signedAt`, `sentAt`);
       the older `status` is kept in step (the current status where it knows it, else draft), because the subsidy
       register and its feed filter on `status` = granted. The repair step `MoveDecisionStatusOntoCurrentStatus`
       gives stored grants their `currentStatus` (a signed draft is `signed`), once (app config key
       `grant_decision_current_status_moved`). No code withdraws a grant today; when one does, it writes
       `withdrawn`, which the core reads as terminal.
    3. **Bezwaar** (`Objection/DecisionService`) is T10's order (R7), after this.
       11 Dec 2026 (helper-dossiq-1): **path 3 is on the core.** `Objection/DecisionStatusMoves` is the bezwaar
       kind (no mandate act here, since the decision app decides; the remedy clause is `appealNotice`, which
       `DecisionValidator` checks; no filinq signature). `publish()` asks the core for `approved`, stored as
       `awaiting-decidesk`, before anything is raised, so a raised or published decision is refused and raises
       nothing twice. The decision app's conclusion (`ObjectionDecisionOutcomeListener` ->
       `ConcludedObjectionDecision`, only for the decision whose `decisionRef` it is): adopted is the core's
       `signed` then `sent`, stored as `published` with `publishedAt`; rejected or withdrawn is `draft` again
       without its `decisionRef`. Before this nothing moved a decision out of `awaiting-decidesk`.
       `bezwaarDecision` 1.1.0 (register 0.20.136) declares `currentStatus`, `approvedBy`, `approvedAt`,
       `signedAt`, `sentAt` and `decisionRef`, which publish() wrote while undeclared; the older `status` is
       kept in step (the objection guard reads it). Stored rows need no repair: an absent `currentStatus` reads
       the older `status`. Left of T10: the C11 to C14 and C24 moves (relation core, decidiq meetings and
       governance bodies, legal hold), one change per capability.
    4. **Woo** (`DisclosureDecisionService`) is T11 (R8), last.
- [x] **T09** R6 one term capability and notice templates
  - Open (5 Dec 2026): its own change, `one-term-capability`. Measured on development 20fef421: of the `termijn` rows,
    `TermTimerRegistrar`, `WOODeadlineCheckJob` and `DisclosureDecisionNotice` are gone; left are the DSO clock (6 classes),
    the bezwaartermijn clock (6), `BezwaarDeadlineGuard`, an uncalled `DisclosureDeadlineService::checkAndWarn()` and the
    notice wording in `TermLetters`. Ticks when that change archives.
  - 7 Dec 2026, laptop lane localhost-1: the drains and repair counts this row waits on are measured zero on the laptop demo host (dossiq#8889: portaalVerzoek, soft-deleted cases, embedded objection audit, tenancy unmigrated, inspection carry-over, one-term unbound rows, CMMN case plans). What is left is build work for a cloud lane, handed back in COORDINATOR-QUEUE.md.
  - Done 7 Dec 2026 (helper-filinq-1): `one-term-capability` archived; its last task 4.4 removed the bezwaartermijn clock (`bezwaarTrigger`, its timer, listeners, repair step and `ObjectionTermScheduler`).
- [x] **T10** R7 bezwaar and beroep package on C11 to C14 and C24
  - Closed 12 Dec 2026 (dossiq-c1, main e7bce2fc): the tick condition holds. C11 is done (dossiq#9622), C14 is
    generic (dossiq#9703 legal hold, dossiq#9715 audit), the C24 bezwaar rows are named by what they do
    (dossiq#9716), and 14 of the 25 `## bezwaar` rows were gone before this pass. C13 is recorded as the fallback:
    `Flow/DossiqEnsureCommitteeNode`, `Listener/ObjectionAdviceRequestedListener`,
    `Objection/AdvisoryCommitteeService`, `Objection/CommitteeDelegationService` and
    `Objection/PanelIndependenceChecker` stay where they are as the local committee fallback when decidiq is not
    installed (Ruben, 8 Dec, CQ 11071; `migrate-committees-to-decidiq` REQ-MCD-003), the same treatment as the
    Mandaat* classes in T12. Left for the
    spec, not for this task: the requirement title in `openspec/specs/bezwaar-lifecycle/spec.md` still names
    `ObjectionLifecycleListener` (now `Listener/RecordLifecycleObserver`).
  - Open (5 Dec 2026): hydra R7; C13 waits on `migrate-committees-to-decidiq` (lane dossiq-3), the decision on R5 (T08).
  - 7 Dec 2026, laptop lane localhost-1: the drains and repair counts this row waits on are measured zero on the laptop demo host (dossiq#8889: portaalVerzoek, soft-deleted cases, embedded objection audit, tenancy unmigrated, inspection carry-over, one-term unbound rows, CMMN case plans). What is left is build work for a cloud lane, handed back in COORDINATOR-QUEUE.md.
  - Re-measured 12 Dec 2026 (app lane dossiq-c1, main c75dd2e4): the wait is gone. T08 is ticked (R5),
    `migrate-committees-to-decidiq` is archived (10 Dec), and the `bezwaar-beroep` package ships
    (`lib/Settings/packages/bezwaar-beroep/`). Of the 25 rows inventory.md lists under `## bezwaar`, 14 are gone
    (`BezwaarHearingController`, `BezwaarObjectionController`, `ComplaintHearingController`,
    `BeroepEscalationListener`, `ObjectionHearingScheduledListener`, `ObjectionPeriodArchiveTrigger`,
    `Objection/BeroepService`, `Objection/BezwaarCreationHook`, `Objection/HearingMinutesRecorder`,
    `Objection/HearingSchedulePlanner`, `Objection/HearingService`, `DwangsomBezwaarService`,
    `HearingCalendarService`, `Service/HearingService`) and 11 are left:
    - C11 linked case (3): `Controller/SubCaseController` and `Service/SubCaseService` carry no procedure read or
      word (sub-cases of any case type, constrained by `caseType.subCaseTypes`), so they need no move, as
      `Intake/WrittenCase` in T11. `Service/BeroepDossierExport` was generic code under a procedure name.
      Done 12 Dec 2026 (dossiq-c1): it is `Service/DossierExportPlan` behind
      `Kernel/Contracts/DossierExportPlanInterface` (the numbered export plan of a case's dossier, over
      `DossierCompiler`); the route `GET /api/dossier/{caseId}/export` and its answer are unchanged. **C11 is done.**
    - C13 advisory body (5): `Flow/DossiqEnsureCommitteeNode`, `Listener/ObjectionAdviceRequestedListener`,
      `Objection/AdvisoryCommitteeService`, `Objection/CommitteeDelegationService`,
      `Objection/PanelIndependenceChecker`. Committees are decidiq's when it is installed and stay local when it is
      not (Ruben, 8 Dec, CQ 11071; `migrate-committees-to-decidiq` REQ-MCD-003, a permanent fallback). So, as the
      Mandaat* classes in T12, these stay with that fallback instead of moving; what is left is wording, not a move.
    - C14 legal hold and audit (3): `Listener/ObjectionLegalHoldListener` (46 procedure words),
      `Objection/ObjectionAuditTrail` (76), `Objection/ObjectionEntryNotWrittenException` (9). The targets exist
      (OpenRegister LegalHold, OpenRegister's audit trail); the work is the generic read with the objection case
      type and its statuses as configuration, the same shape as `PublishedCaseFields` in T11 C09.
      Legal hold done 12 Dec 2026 (dossiq-c1): `Listener/CaseLegalHoldListener` holds a case while a proceeding
      against it runs; the opening and closing schemas, the status that closes a proceeding, the link from a
      closing record to its proceeding and the hold reasons are `Service/Archival/HeldCaseRecords` (configuration
      of the objection and appeal procedure), which the subscription filter reads too.
      Audit done 12 Dec 2026 (dossiq-c1): `Service/Audit/RecordEntryTrail` (with `RecordEntryTrailInterface`,
      `EntryNotWrittenException` and `RecordEntryCommand`) writes any procedure's entry onto the record's
      OpenRegister audit trail; the objection procedure's action prefix `dossiq.bezwaar.` and its Awb / AVG tags
      are `Service/Audit/StatutoryEntryTags` (configuration). Stored rows are unchanged. C14 is generic.
    - C24 case event from a flow (bezwaar rows, 3): `ObjectionListenerRegistrar` and `ObjectionSubscriptionRegistrar`
      moved from `AppInfo/Registrar/` to `Listener/Registrar/`, and `Listener/ObjectionLifecycleListener` is left. They go with C14, whose listeners they subscribe. The other C24 rows (`VergunningStatusChangedEvent`,
      the two `Dso/` notifiers) are the vth package's, not T10's.
      Done 12 Dec 2026 (dossiq-c1): named by what they do. `Listener/RecordLifecycleObserver` logs a procedure's record
      events, `Listener/Registrar/NarrowedSubscriptionRegistrar` and `UnnarrowedListenerRegistrar` wire the narrowed
      and unnarrowed object listeners; the objection procedure's observed schemas are `Listener/Support/ObservedProcedureRecords`
      (configuration). The spec requirement title in `bezwaar-lifecycle` still names the old class.
    Order: C14 done (dossiq#9703 legal hold, dossiq#9715 audit), C24 done (dossiq#9716), C13 recorded as the fallback
    (see the closing note above). T10 is ticked.
- [x] **T11** R8 woo-verzoek package on C06 to C10, C22, C23
  - Closed 12 Dec 2026 (dossiq-c1, main 8b01068b): the tick condition holds. `lib/Woo/` is gone, and none of the
    15 rows is left under its old name: C10 (dossiq#9588), C01 (`Service/Term/CaseTypeTerm`), C03 path 4 (dossiq#9589),
    C09 (dossiq#9591) and C06 (dossiq#9597, #9599, #9601). What still says Woo is configuration of the `woo-verzoek`
    case type (`Service/Publication/PublishedCaseFields`, the stored field names, the published URLs
    `/api/portal/woo-verzoek` and `/api/cases/{id}/woo/...`, the rule scope `woo`), the `Disclosure*Interface`
    contract names, the former intake class name kept as a container alias for pipelinq, and OpenCatalogi's own
    fields (`wooCategory`, `hasWooSitemap`). `Flow/DossiqTxBesluitvormingPublishNode` and
    `Service/Transitions/BesluitvormingPublishHandler` move with the `besluitvorming` package, not here.
  - Open (5 Dec 2026): hydra R8 is last, after R1, R5 and R6.
  - Re-measured 12 Dec 2026 (app lane dossiq-n1, main 55961e57): the wait is gone. R1 (T02), R5 (T08) and R6 (T09)
    are ticked, and the `woo-verzoek` package ships (`lib/Settings/packages/woo-verzoek/`, package.json and flows).
    So T11 is unstarted code, not blocked. Of the 24 Woo rows inventory.md lists under C01, C02, C03, C06, C08, C09
    and C10, 9 are gone (`WOORedactionService`, `Woo/DisclosureCaseDocuments`, `Woo/DisclosureRefusalGrounds`,
    `Woo/DisclosureRefusalGroundsUnavailable`, `Woo/DisclosureRequestForm`, `Woo/DisclosureRequestRefused`,
    `Woo/DisclosureRequesterProperties`, `Woo/DisclosureDecisionNotice`, `BackgroundJob/WOODeadlineCheckJob`) and
    15 are left, about 5,100 lines:
    - C06 review set and triage (4): `Controller/WOOAssessmentController`, `Listener/DisclosureRefusalGroundDeleteGuard`,
      `Service/DisclosureAnonymisationAssistService`, `Service/DisclosureDocumentAssessmentService`. dossiq has no
      generic review core yet (`Service/ProposalReview` is the anonymisation proposal's state, not a core), so this
      group starts with that core: its own PR, before any Woo class moves onto it.
      12 Dec 2026 (ovf-n1): the core is `lib/Review/` (relevance, batches, triage, stopping rules, outstanding
      documents, `DocumentVerdicts`); what it lacked was the store of the verdicts themselves. Step 1:
      `Service/DisclosureDocumentAssessmentService` is now `Review/DocumentAssessments` (bulk upsert, validate,
      outstanding, redaction proposal and redaction on an existing verdict), still bound to
      `DocumentAssessmentServiceInterface`; the refusal grounds it checks stay the Woo package's
      (`Disclosure/DisclosureRefusalGrounds`). Behaviour and the routes are unchanged. Left of C06:
      `WOOAssessmentController`, `DisclosureRefusalGroundDeleteGuard`, `DisclosureAnonymisationAssistService`.
      12 Dec 2026 (ovf-n1), step 2: `Listener/DisclosureRefusalGroundDeleteGuard` is `Listener/CitedRecordDeleteGuard`
      (the guarded schema and the citing schemas stay its configuration constants, `wooRefusalGround`,
      `woo_assessment_schema`, `decision_schema`), and `Service/DisclosureAnonymisationAssistService` is
      `Service/Redaction/AnonymisationAssist`, still bound to `AnonymisationAssistServiceInterface`. Left of C06:
      `WOOAssessmentController` (its routes `wOOAssessment#*` are published).
      12 Dec 2026 (ovf-n1), step 3: `Controller/WOOAssessmentController` is `Controller/AssessedCaseController`;
      its route names are now `assessedCase#*`, the published URLs (`/api/cases/{id}/woo/...`) are unchanged.
      **C06 is done**: none of its four classes is left.
    - C09 publication of an outcome (6): `Flow/DossiqTxBesluitvormingPublishNode`,
      `Service/Transitions/BesluitvormingPublishHandler`, and under `Service/Publication/` `OpenCatalogiApiClient`,
      `OutcomePublisher`, `CasePublicationState`, `SourceCollectionReturn`. They already live in the generic
      publisher namespace; what is left is the Woo wording and the Woo-only reads inside them (61, 40, 23 and 23
      mentions in the last four).
      Done 12 Dec 2026 (ovf-c1): the four classes are generic. Every stored name and value of the publishing case
      type (`wooSummary` as the decision marker, `wooPublicationStatus`/`Url`/`WithheldNote` on the case,
      `wooRequest.periodeVan`/`periodeTot`/`collectionId`, `wooPublication` on the decision, `niet_openbaar` and
      `weigeringsgronden` for the withheld list, the publication kind, the untitled prefix, the refusal reasons and
      the three `woo_*` settings) is configuration in one class, `Service/Publication/PublishedCaseFields`
      (case type `woo-verzoek`); the classes read through it and their wording and private names say what they do
      (`publishableDecisionIds`, `firstSitemapCatalog`). The names stay as stored: renaming one is a data migration,
      not this row. Left in them: `wooCategory` and `hasWooSitemap`, which are OpenCatalogi's own schema fields,
      and the `Disclosure*Interface` contract names they implement (bound in `DisclosureContractRegistrar`).
      `Flow/DossiqTxBesluitvormingPublishNode` and `Service/Transitions/BesluitvormingPublishHandler` carry no Woo
      reads; their names are the `besluitvorming` package's (its flow action `besluitvormingPublish`), so they move
      with that package, not T11. 10 Woo rows left (C06 and its core).
    - C10 request intake (3): `Controller/PortalWooRequestController`, `Woo/WooRequestIntake` (613 lines, the last
      file under `lib/Woo/`), `Service/Intake/WrittenCase`. The generic side is `Service/Intake/` and
      `FormsIntakeService`.
      Done 12 Dec 2026 (dossiq-n1): `lib/Woo/` is gone. `Woo/WooRequestIntake` moved to the generic
      `Service/Intake/RequestCaseIntake` (the case type it opens stays the `DisclosureRequestIntakeInterface`
      constants); its former class name stays a container alias (`DisclosureContractRegistrar::FORMER_INTAKE_NAME`)
      because pipelinq asks the container for it by that name. `PortalWooRequestController` is now
      `PortalRequestController` (route name `portalRequest#start`; the published URL `/api/portal/woo-verzoek` is
      unchanged, portaliq posts to it). `Service/Intake/WrittenCase` needed no move: it is generic already, its only
      Woo mentions are spec links. 12 Woo rows left (C03 path 4, C09, C06).
    - C03 decision document (1): `Service/DisclosureDecisionService`, path 4 of T08.
      Done 12 Dec 2026 (dossiq-c1): **path 4 is on the core.** The class is the generic
      `Service/DecisionDocument/AssessedDecision` (a decision assembled from a case's document assessments) behind
      `Kernel/Contracts/AssessedDecisionInterface`; `DisclosureDecisionService` and its interface are deleted.
      `AssessedDecisionStatusMoves` is the decision kind on the core: no mandate act (the decision app decides), no
      remedy clause, no signature; it stores its status on the case's publication state (`ready` is the core's
      `approved`, `published` is `sent`, `none` reads as `draft`, `withdrawn` as `archived`). Assembling asks the
      core for `approved` before anything is raised, so a case decided already is refused with 409 and the core's
      sentence, and raises or saves nothing twice (before this only the UI hid the action). Publishing and
      withdrawing (`OutcomePublisher`) still write the publication state themselves; that is C09's. 13 Woo rows left.
    - C01 term (1): `Service/DisclosureDeadlineService`, still bound through `DisclosureDeadlineServiceInterface`
      (`ContractBindings`) and called by `Controller/Support/TermExtensionActs`; it moves onto the `Service/Term/`
      core.
      Done 12 Dec 2026 (live-n1): moved to the generic `Service/Term/CaseTypeTerm` (`endFor` and
      `extendTermOfCase`, both take the case type and the refusal rule scope) behind
      `Kernel/Contracts/CaseTypeTermInterface`; `TermExtensionActs` names the case type `woo-verzoek` and rule
      scope `woo` as configuration, so the published rules (`woo-extension-reason-missing`, ...) are unchanged.
      `DisclosureDeadlineService` and its interface are deleted. 14 Woo rows left.
    Order: C10 and C01 first (their cores exist), then C03 path 4 and C09 wording, then the C06 core and its four
    classes. One PR per group; T11 ticks when `lib/Woo/` is gone and the 15 rows above are moved or deleted.
  - 7 Dec 2026, laptop lane localhost-1: the drains and repair counts this row waits on are measured zero on the laptop demo host (dossiq#8889: portaalVerzoek, soft-deleted cases, embedded objection audit, tenancy unmigrated, inspection carry-over, one-term unbound rows, CMMN case plans). What is left is build work for a cloud lane, handed back in COORDINATOR-QUEUE.md.
- [x] **T12** R9 mandate registry in decidiq
  - Closed 10 Dec 2026 (dossiq-a5): mandate questions ask decidiq (mandate-matrix-asks-decidiq groups 1 and 2), and
    without decidiq the local matrix answers (Ruben, 10 Dec: decidiq stays optional, the matrix stays as fallback), so
    the Mandaat* classes and the three stored keys stay with that fallback instead of moving.
  - Carries admin-dead-settings-cards-removed 4 (mandate half, moved 4 Dec 2026): the stored keys
    `mandaat_decidesk_connection`, `mandaat_default_extension_days` and `mandaat_auto_finalize_approved` have no
    reader in dossiq; they get one in decidiq's registry or are retired with it (stored values kept until then).
  - Open (5 Dec 2026): ten Mandaat* classes move into decidiq; its own change in decidiq first (registry), then the generic guard here.
- [x] **T13** R11 renames: `Zaakdossier` to case documents, `Deelzaak` to sub-case
  - PHP half of `Deelzaak`: `Service\SubCase`, `SubCaseService`, `SubCaseServiceInterface`, `SubCaseController` (the `/api/deelzaken` paths stay, they are the published API). Frontend half: `SubCaseCreateModal`, `useSubCaseStore` (store id `subCase`), `subCaseApi.js`, `subCaseHelpers.js`. Left: the schema.
  - Fragment filenames (5 Dec 2026): `register.d/45-deelzaak-seed.json` is now `45-sub-case-demo.json` and
    `70-document-zaakdossier.json` is `70-documents-of-the-case.json` (both keep their merge position), and
    `DocumentZaakdossierSchemaTest` is `DocumentsOfTheCaseSchemaTest`. Every citation of the old paths moved with
    them, including the schema version digests and the parity evidence. Left: schema slugs (`informatieobject`,
    `zaakinformatieobject`) are the ZGW DRC standard's own names and stay with the standards adapter, and the spec
    capability `document-zaakdossier` keeps its name until it is archived under a new one.
  - PHP half of `Zaakdossier`: `Service\CaseDocuments`, `CaseDocumentsService`, `CaseDocumentsServiceInterface`, `CaseDocumentsController`, `CaseDocumentsDownloadController` (the `/api/cases/{caseId}/dossier` and `/api/informatieobjecten` paths are unchanged).
  - Closed (6 Dec 2026, lane dossiq-1): no code file or class is named after `Deelzaak` or `Zaakdossier` any more
    (`git ls-files` on development a723c9e6 lists only archived changes, `docs/Features/deelzaak-support.md` and the two
    spec capabilities). What still carries the words is not a code name, and it stays: (a) ZGW standard names in the
    standards adapter (`deelzaaktypen` in the ZTC mapping, the ZRC refusal code `deelzaak-als-hoofdzaak`), same as the
    `informatieobject` slugs above; (b) the stored relation type key `deelzaak` in `x-openregister-relation-types` and
    on `parentCase`, which sits beside `vervolg` and the other Dutch keys, is written into existing objects' relations
    and already shows as "sub-case of" in English, so renaming it is a data migration for no visible change; (c) the
    published `/api/deelzaken` paths. Stored and published names are contracts, not code names. The spec capabilities
    `deelzaak-support` and `document-zaakdossier` and the feature page keep their names until a change archives them
    under new ones. DECISION (dossiq-1) in COORDINATOR-QUEUE.md.
- [x] **T14** gate-119 baseline `.hydra/procedure-names.json`, then shrink it with every lane
  - The baseline is `.procedure-code-baseline.json` at the repo root (AGENTS.md, decision 182; the
    quality-gates spec names it as gate-119's input), not `.hydra/procedure-names.json`. It shrank with every
    slice: 103 (#7664) -> 88 (#7668) -> 80 (#7670) -> 67 (#7671) -> 62 (#7672) -> 61 (#8247), measured from its
    git history on 5 Dec 2026. Shrinking it further is part of each R-task above, not a task of its own.

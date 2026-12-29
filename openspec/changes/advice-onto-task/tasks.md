# Tasks: advice-onto-task

Opened 5 Dec 2026 by lane dossiq-3 for `dossiq-duplication-to-abstractions`
task 3.1. The five steps of `tenancy-onto-openregister-organisation`.

## 1. Pin

- [x] 1.1 Every reader and writer of the seven schemas has a test that fails
      when its behaviour changes, mutation-checked: `AdviceService`,
      `AdviceRepository`, `AdviceRequestFiling`, `AdviceTransitionWriter`,
      `AdviceTimer`, `AdviceNotifier`, `ConsultationService`,
      `ConsultationRepository`, `ConsultationStatusRules`,
      `ExternalConsultationLinkService`, `AdvisoryBodyService`,
      `AdvisoryCommitteeService`, the case advice card and the personal queue's
      advice group. List the ones that had none.
      5 Dec (dossiq-3) survey: every PHP class named has a unit test
      (`AdviceService` through `AdviceServiceRequestGoldenTest`,
      `AdviceServiceAuthorizationTest`, `AdviceKindAndOutcomeTest`; the others
      through `<Class>Test.php`). Open: a mutation check per class, and tests
      for the case advice card and the personal queue's advice group.
      5 Dec (or-10): mutation check per class, done. Up to six `===`/`!==`
      comparisons per class flipped one at a time against that class's
      tests: AdviceRepository 4/4, AdviceRequestFiling 6/6,
      AdviceTransitionWriter 1/1, AdviceTimer 4/4, AdviceNotifier 5/5,
      ConsultationRepository 6/6, ConsultationStatusRules 6/6,
      ExternalConsultationLinkService 6/6, AdvisoryCommitteeService 6/6
      killed. Survivors pinned with new tests, each then killed:
      AdviceService 3 (received advice stores its document only when it has
      one, the received notification carries the advice text, a reminder
      reaches the advisor only: `AdviceServiceOutcomePinTest`),
      AdvisoryBodyService 3 (create without id, update with it, answer
      array or saved id: `AdvisoryBodyServiceTest` +2), ConsultationService
      4 of 4 (the question is required; the overdue read keeps only what
      the reader may read; only an obligation that exists is settled; a
      saved array names the consultation: `ConsultationServiceTest` +4).
      No PHP survivor left. Open: tests for the case advice card and the
      personal queue's advice group (front-end).
      5 Dec (or-x8): the front-end half, done. The case advice card
      (`case-advice-requests` record-list): 15 mutations of its config
      against `adviceRequestsRows`, `adviceStatusPillTones` and
      `adviceRequestedNotice`; five survived (sort, title, meta, limit,
      emptyText) and are now killed by `adviceRequestsCardPin.spec.js`
      (dossiq#8432). The personal queue's advice group (`ConsultationSource`,
      "Advice asked of you"): 10 of 10 mutations killed by
      `ConsultationSourceTest`. Classes that had no test: none.
- [x] 1.2 `CaseAttentionConditionService::adviceRequestsOf` reads the store the
      writers write (`adviesAanvraag`), not the ghost `adviceRequest`
      slug, with a test that fails on the old slug.
      5 Dec (dossiq-3): slug changed; `testTheContextIsTheCasesAdviceRequests`
      goes red with the old slug (mutation-checked), 8/8 green with the new
      one; an `expired` row is now pinned as not overdue.
- [x] 1.3 An expired advice stays overdue until it is answered (coordinator
      DECISION 6 Dec 22:08Z, live-6 21:34Z): the timer stores a request past
      its deadline `expired` at once, so skipping `expired` left the marker
      on practically never. `adviceOverdue` now counts `expired` (1.2's pin
      reversed), and the `adviesAanvraag` lifecycle accepts a late answer
      (`receive` from `requested` or `expired`; only `received` is final),
      which clears it. `markers-and-assessments-on-the-case.spec.ts` seeds
      `adviesAanvraag` instead of the retired `adviceRequest`.

## 2. Map

- [x] 2.1 Field by field, in design.md D2. Seven schemas: `adviceRequest` and
      `adviceResponse` have no writer, `consultation` is part of the cluster
      though the umbrella did not name it.

## 3. Decide

- [x] 3.1 The seven decisions in design.md, taken conservatively by lane
      dossiq-3 on 5 Dec 2026 and queued as a DECISION in COORDINATOR-QUEUE.md.
      A person overturning one reopens this box before task 4 starts.

## 4. Move

- [x] 4.1 `advice_store` setting (`schema` default, `task`), read by one
      gateway that both `AdviceService` and `ConsultationService` call.
      5 Dec (helper-dossiq-2): `lib/Service/Advice/AdviceTaskStore.php`; only
      `task` (any case, trimmed) selects the task store, anything else keeps
      the schemas. Reached through the collaborators the two services already
      had (`AdviceRequestFiling`, `ConsultationRecords`), so neither service
      grows a dependency (PHPMD coupling stays at 13).
- [x] 4.2 With `advice_store = task`, asking for advice and opening a
      consultation create a task of `kind: advice` per design.md D2, and write
      the schema row too (dual-run).
      5 Dec (helper-dossiq-2): the row is written first, the task second
      through `EngineTaskGateway::mirrorImport` (a failed task write is logged,
      never fails the request), keyed `dossiq:<slug>/<uuid>` with
      `metadata.legacyRef` = `<slug>/<uuid>` and `metadata.route` (`case`,
      `consultation`). `EngineTaskPayload` now carries `kind`,
      `performerType` and `requester`. An external advisor is
      `performerType: external` with `metadata.externalParty`, no assignee.
      Live on NC 34.0.6 + PostgreSQL 16 (OpenRegister main fc48c180, decidiq
      development): with `task`, an internal request, an external request and
      a spoed mandatory consultation each wrote one `oc_openregister_tasks`
      row (assignee admin / external, none / priority high, metadata
      mandatory); with `schema`, a request wrote its row and no task.
      Not yet: `candidateGroups` from `advisoryBody.defaultGroup` for a
      consultation (no reader yet; with 4.3), the objection route (4.4).
- [x] 4.2b The advice request's transitions follow onto its task while both
      stores are written, so the task store is true before the reads move
      (4.3). 5 Dec (helper-dossiq-2): `AdviceRepository::save`, the one write
      path of a transition, hands the patch to
      `AdviceTaskStore::followAdviceRequest`; the task is found by its key
      through `EngineTaskKeyedGateway` (a subclass of the gateway, which sits
      at PHPMD's class complexity ceiling). `received` completes it with
      outcome `received` and the advice text as `resultText`, by the acting
      user; `expired` closes it through the engine's timer path
      (`transition:expired`, actor `dossiq`, state `completed` with outcome
      `expired`: the engine has no `expired` state and no sweep of a bare
      `expiresAt`). Live on NC 34.0.6 + PostgreSQL 16 (OpenRegister main
      fc48c180): received and expired followed; an EXTERNAL advice's task
      stays open when the row is marked received by the handler, since the
      engine lets only the matched party complete an external task. That
      gap closes with 4.5 (D7). Not sent: `conclusion` and
      `conditionsChecked` (the engine refuses answer fields a task does not
      declare; an advice task declares no form yet, see 4.3). Consultation
      transitions do not follow yet.
- [x] 4.3 Reads (case advice card, consultations page, department inbox,
      personal queue, attention marker) come from the task store when the
      setting says so.
      5 Dec (or-10): the attention marker done. With `advice_store = task`,
      `CaseAttentionConditionService::contextFor` reads the case's advice
      requests from `AdviceTaskStore::adviceRequestsOn`, which lists the
      case's tasks through OpenRegister's `ObjectTaskReaderInterface`
      (`EngineTaskKeyedGateway::tasksOnObject`; openregister#12438 added
      `kind` and `dueAt` to `ObjectTaskRecord`) and keeps those of kind
      `advice` as rows of `id`, `subject`, `deadline` and `status`
      (requested while open; expired, withdrawn for cancelled, else
      received). An engine that cannot be asked, or an OpenRegister whose
      records carry no `kind`, answers "not asked", so a standing marker is
      kept. Unit: `EngineTaskKeyedGatewayTasksOnObjectTest` 2,
      `AdviceTaskStoreTest` +2, `CaseAttentionConditionServiceTest` +1
      (mutation-checked).
      5 Dec (or-10, second read): the case advice read.
      `GET /api/cases/{id}/advice-requests` (`AdviceService::getAdviceForCase`)
      answers from the task store under `task` through
      `AdviceRequestFiling::requestsOnCase`: only tasks standing for an
      `adviesAanvraag` row, each as that row's id (from
      `metadata.legacyRef`, which openregister#12459 now hands back on
      `ObjectTaskRecord`), the task uuid, advisor (external party, else
      assignee), requestedAt, deadline, receivedAt and status
      (`AdviceTaskRow`). The engine away answers the rows. DECISION (or-10):
      the closing guard (`applyWorkflowGuard`) keeps reading the rows, since
      an external advice's task stays open after its row is received until
      4.5. Unit: `AdviceServiceCaseReadTest` 2, `AdviceRequestFilingTest` +2,
      `AdviceTaskStoreTest` +1, `EngineTaskKeyedGatewayTasksOnObjectTest`
      updated; each mutation-checked; 547 advice/task tests OK.
      Open: the card itself still queries `adviesAanvraag` in the manifest
      (`case-advice-requests` record-list); moving it onto this endpoint
      (`endpointSource`) is the next step (the task-store answer already
      comes newest first, as the card lists it, since a record-list shows
      endpoint rows in the order they come; check live that the list
      refetches after the header's Ask for advice), then the consultations page, the
      department inbox and the personal queue.
      5 Dec (or-x8): the endpoint answers newest first from either store
      (`AdviceRequestFiling::newestFirst`, rows without a request date
      last), since a record-list fed by `endpointSource` applies no sort;
      `AdviceServiceCaseReadTest` +1, both mutations (flipped order, no
      sort) killed. Left for the card: point it at the endpoint and check
      live that a request made from its header appears without a reload
      (or-10 found endpoint rows are not refetched after the open-form).
      A withdrawn request (a cancelled task) now shows as Withdrawn
      (Ingetrokken) in the quiet tone, without Remind
      (`adviceRequestsCardPin.spec.js`).
      5 Dec (b-dossiq, card): the `case-advice-requests` card reads
      `endpointSource` `/apps/dossiq/api/cases/@objectId/advice-requests`,
      so it lists what the setting's store answers, newest first (above).
      The refetch after Ask for advice, read in nextcloud-vue
      2.312.0-dev.23: the header form fires `cn:page:refresh` on save,
      `useEndpointSource` force-reloads on that channel (`onPageRefresh`),
      and the record-list's `endpointKey` watcher re-reads the rows; to see
      live with 4.7. Vitest: `adviceRequestsRows` +1 (the endpoint),
      `simpleCasePage`, `adviceRequestsCardPin` (order now the endpoint's).
      Open: the consultations page, the department inbox and the personal
      queue.
      6 Dec (b-dossiq, personal queue): with `advice_store = task` the
      "Advice asked of you" group (`ConsultationSource`) lists the reader's
      open tasks of kind `advice` from the engine inbox, each opening the
      task (`TaskDetail`), instead of the consultation rows written beside
      them; "Your open tasks" (`EngineTaskSource`) leaves those tasks out,
      so a request is listed once. Under `schema` both read as before. An
      inbox that cannot be read fails the group, as the tasks group does.
      `EngineTaskInbox` now hands back each task's `kind`. Unit:
      `ConsultationSourceTest` +3, `EngineTaskSourceTest` +1,
      `EngineTaskInboxTest` updated; each mutation-checked. Survey of what
      is left: there is no consultations PAGE over `consultation` in the
      manifest (`MdoOverleggen` lists `mdoOverleg`); the consultation reads
      that remain on the rows are the case's consultations
      (`GET /api/consultations/case/{caseId}`) and the department reports
      (`/api/consultations/due-soon`, `/bottlenecks`,
      `ConsultationReports`), which is what "department inbox" names.
      Open: those two.
      6 Dec (b-dossiq, consultation transitions follow): before the case's
      consultations can be read from the task store, a consultation's task
      has to end as its row does. `ConsultationService::updateStatus` and
      `submitResponse` hand the patch to `ConsultationTaskFollower::follow`
      (from `AdviceTaskStore::consultationFollower`, reached through
      `ConsultationRecords` as the create is; its own class keeps
      `AdviceTaskStore` under PHPMD's class complexity): `advice_uitgebracht`
      completes the task (key `dossiq:consultation/<uuid>`) with outcome
      `received` and the notes as `resultText`, by the acting user;
      `withdrawn` cancels it. DECISION (b-dossiq): `received` and
      `in_handling` do not claim the task, since whoever moves the row is not
      always the advisor and a claim would make them the assignee; `closed`
      only follows an answer, which already completed the task. A refusal by
      the engine (only the assignee or an administrator completes) is logged
      and never fails the transition. Unit: `ConsultationTaskFollowerTest` 4,
      `AdviceTaskStoreTest` +1, `ConsultationSettingsReadersTest` +1; mutation-checked (unlinking the
      call, the trim, the store check). Live with 4.7.
      Open: the case's consultations (`GET /api/consultations/case/{caseId}`)
      and the department reports read from the task store.
      6 Dec (b-dossiq, the case's consultations): with `advice_store = task`
      `ConsultationService::getConsultationsForCase` answers from
      `ConsultationTaskReader::consultationsOn` (reached through
      `ConsultationRepository::consultationsOnCase`; `AdviceTaskStore` sits at
      PHPMD's public-method ceiling): the case's advice tasks whose
      `legacyRef` names a `consultation` row, each as that row
      (the row's id, task uuid, case, subject, number,
      authority, advisory body, mandatory, assignee, latest response date;
      status `open`, `in_handling` once taken, `advice_uitgebracht`, `closed`
      with `metadata.processedAt`, `withdrawn` when cancelled). The engine away
      or `schema` answers the rows (REQ-ADV-TASK-05). DECISION (b-dossiq):
      `getBlockingConsultations` keeps reading the rows, as the advice closing
      guard does, since the obligations it settles live on them; and a task
      cannot tell `received` from `in_handling` (D4, the follower does not
      claim), so an untaken task reads `open`. Unit: `ConsultationTaskReaderTest`
      5, `ConsultationSettingsReadersTest` +2;
      mutation-checked (the store read, the row guard, each state, the
      closed date, the legacyRef guard). Live with 4.7.
      Open: the department reports (`ConsultationReports` due-soon and
      bottlenecks) read from the task store.
      6 Dec (b-dossiq, the department reports): with `advice_store = task`
      `ConsultationReports` builds the due-soon list and the bottleneck
      report from `ConsultationTaskListing` (REQ-ADV-TASK-06): one
      department-wide inbox read of tasks of kind `advice` (`SCOPE_ALL`,
      asked as `dossiq` with `isAdmin`; open ones for due-soon, newest first
      and kept inside the 30-day window for bottlenecks), each standing for a
      `consultation` row read as `ConsultationTaskReader::fromTask` reads it,
      with the task's object as `parentCase` so the reader filter still asks
      per case. Schema store, or an engine that cannot be asked
      (`EngineInboxQuery::lastError`), answers the rows. Unit:
      `ConsultationTaskListingTest` 5, `ConsultationReportsTest` +2; 8 of 8
      mutations killed. Live with 4.7. With this every read 4.3 names is on
      the setting; 4.3 stays open only for its live check in 4.7.
      6 Dec (b-dossiq): live with 4.7 (below): under `task` the case advice
      read answered the three requests from their tasks (each carrying its
      task uuid), the case's consultations answered from the consultation's
      task (`open`, then `advice_uitgebracht`), and the bottleneck report
      counted the three task-backed Brandweer consultations, not the six
      rows; under `schema` all three read the rows.
- [x] 4.4 `bacAdviceRequest` gains `task`; the `Bezwaar advies` flow creates
      the task and writes its uuid there.
      5 Dec (or-10): `bacAdviceRequest` 1.0.4 has `task` (register.d/72).
      The referral write, `AdvisoryCommitteeService::assignToCommittee`,
      hands the saved request to `AdviceTaskStore::fileObjectionReferral`
      and patches `task` with the uuid it answers: one task of kind `advice`
      on the objection, `metadata.route` `objection` with `bezwaar` and
      `committee`, offered to the group `bezwaarcommissie` (the group the
      flow's human steps use), due with the referral's deadline (12 weeks),
      keyed `dossiq:bacAdviceRequest/<uuid>`. Under `schema` nothing is
      written; a task that is written but cannot be referenced is logged and
      never fails the referral. DECISION (or-10): the task is written at the
      referral, not by a node in the `Bezwaar advies` flow: the flow's two
      `user-task` nodes are its human steps (open deliberation, issue the
      advice) and wait for their answer, so no node of it can write the
      referral's task uuid when the referral is made. A `bacAdviceRequest`
      created around the service (a raw object POST) gets no task; the 4.6
      repair step does not move referrals yet. Unit:
      `AdvisoryCommitteeReferralTaskTest` 3 (mutation-checked: unlinking the
      call fails all 3), `AdviceTaskStoreTest` +2; 391 objection/advice tests
      OK; phpcs, phpstan, phpmd clean on the changed lib files
      (`DateTimeImmutable` gave way to `date()` to keep the class's coupling
      at 13). Live with 4.7.
- [x] 4.5 External advisors answer through the portal task (D7); the old
      secure link answers for one release.
      6 Dec (b-dossiq), option B of the coordinator's DECISION (6 Dec
      05:18Z, on b-dossiq's 04:58Z QUESTION): an external advisory body has
      no portal identity until eHerkenning lands, so the case link stays the
      only external path, and an answer given outside closes its task as
      dossiq, so the task store stays true (REQ-ADV-TASK-07). The handler's
      `received` on an external `adviesAanvraag` (`AdviceRepository::save`
      reads `type: extern` from the saved row) and an answer collected from
      the case link (`ExternalConsultationLinkService::collect`, which hands
      `answeredOutside` to `ConsultationService::submitResponse`) complete
      the task through `EngineTaskKeyedGateway::closeBySystem`: the engine's
      trusted `transition:received` path, `dossiq` recorded as who completed
      it, the reason on the audit, an already-closed task left as it ended.
      `closeAsExpired` is now `closeBySystem` with outcome `expired`. The
      HTTP answer (`POST /api/consultations/{id}/response`) drops
      `answeredOutside` from the body, so only the link's collect says it.
      Not sent on this path: the advice text as `resultText` (the transition
      path records an outcome only; the row keeps the text). Unit:
      `EngineTaskKeyedGatewayTest` +1, `AdviceTaskStoreTest` +1,
      `AdviceRepositoryTest` +1, `ConsultationTaskFollowerTest` +1,
      `ConsultationSettingsReadersTest` (outside answer),
      `ExternalConsultationLinkServiceTest` (collect),
      `ConsultationControllerActionsTest` +1; 7 of 7 mutations killed. Live
      with 4.7.
- [x] 4.5b The portal path of D7, option A (REQ-ADV-TASK-08): `advisoryBody`
      gains `portalSubject`, filled by an admin through portaliq's generic
      `POST /api/accounts/for-object`; an external advice to an advisory body
      that holds it is `assignee: party:<portalSubject>` with
      `metadata.completeVia` dossiq's portal action, completed for the
      verified subject as `ExternalInspectionRunService` does. An advisory
      body without it keeps the case link. 25 Dec (jc-8): spec delta and D7
      written; build next. 25 Dec (jc-7): built the schema property
      (`register.d/94-advisory-body-portal-subject.json`), the portal party
      on a consultation's task (`AdvicePortalParty`, from
      `AdviceTaskStore::fileConsultation`), the action `completeAdviceTask`
      on the supplier contribution and `POST /api/portal/advies/antwoord`
      (`PortalAdviceController`, `ExternalAdviceCompletion`). Unit:
      `AdviceTaskStoreTest` +3, `ExternalAdviceCompletionTest` 6,
      `PortalAdviceControllerTest` 3. 25 Dec (jc-8): the case link refuses
      an answer once the portal task is completed
      (`ConsultationTaskReader::answeredInPortal`, checked first in
      `ExternalConsultationLinkService::collect`; an expired task still takes
      a late answer). The PDF: the action declares `files` (portaliq
      REQ-RAF-001, part `adviesdocument[]`, one file, 10 MB), the task carries
      `metadata.upload` (one optional `application/pdf`), and the upload goes
      to OpenRegister as the completion's file, which scans it, stores it on
      the case and records it as evidence; a refusal under the upload rules
      answers 422. Unit: `ConsultationTaskReaderTest` +1,
      `ExternalConsultationLinkServiceTest` +2, `ExternalAdviceCompletionTest`
      +3, `PortalAdviceControllerTest` +1, `AdviceTaskStoreTest` upload rules.
      26 Dec (rn-7, jc-8), live on Nextcloud 35.0.4 (SQLite) with OpenRegister,
      dossiq, portaliq and decidiq from main, `advice_store` = `task`: a
      consultation to an advisory body holding `portalSubject`
      welstand@example.org became task `party:welstand@example.org`,
      performer `external`, with `completeVia`; one to a body without it kept
      a plain task. An assertion signed by portaliq's
      `SubjectAssertionIssuer` for another subject got 404 and the task stayed
      open; one for welstand@example.org with conclusion `positive` and a PDF
      got 200, the task completed with outcome `positive`, the PDF as
      evidence and `party:welstand@example.org` as who completed it, and the
      case's consultation reads `advice_uitgebracht`. The PDF needed
      files_antivirus with a scanner (OpenRegister refuses uploads without
      one); a stand-in scanner was used.
- [x] 4.6 A repair step moves every `adviesAanvraag` and `consultation` row to
      a task, idempotent on `metadata.legacyRef`.
      5 Dec (helper-dossiq-2): `lib/Repair/MoveAdviceRequestsOntoTasks.php`
      (post-migration; exempt from install: it does nothing unless
      `advice_store` is `task`, since a task written under `schema` would not
      follow the row). `AdviceTaskStore::move` writes the task in the row's
      state through the trusted import, keyed `dossiq:<slug>/<uuid>` (the
      lookup is the idempotence; `metadata.legacyRef` carries the same
      reference): requested/open available, received/advice_uitgebracht/closed
      completed with outcome `received` (closed adds `metadata.processedAt`),
      expired completed with outcome `expired` (as 4.2b leaves one),
      received/in_handling active, withdrawn cancelled. Live on NC 34.0.6 +
      PostgreSQL 16: 3 then 3 more rows moved (requested, received, expired,
      withdrawn consultation, each in its state), a second run 0 moved, 18
      already there. Not carried: the row's own creation moment (the task is
      stamped at the move), the received advice text.
- [x] 4.7 Live: on Nextcloud 34 + PostgreSQL 16, ask for advice, answer it,
      let one expire, open and answer a consultation, with each setting value;
      the e2e `advice-on-the-case.spec.ts` green on both.
      6 Dec (b-dossiq), NC 34.0.6 + PostgreSQL 16, OpenRegister main
      d60746a8, decidiq development 86fec0d, dossiq at this change's PR:
      `advice-on-the-case.spec.ts` 3/3 green under `schema` and 3/3 under
      `task`, after the spec asks and answers through dossiq's advice API
      (`POST /api/cases/{id}/advice-requests`, `POST /api/advice/{id}/transition`)
      instead of raw objects: under `task` the card reads the tasks, and a raw
      object POST writes none (it went 0/3 red under `task` before).
      API run per setting value, `oc_openregister_tasks` read after it, under
      `task`: an internal request answered: `completed`/`received` by admin
      with its text; an external request to the Welstandscommissie marked
      received by the handler: `completed`/`received` by `dossiq` (4.5); one
      expired through the transition: `completed`/`expired` by `dossiq`; a
      mandatory Brandweer consultation moved received, in_handling and
      answered over HTTP with `answeredOutside` in the body:
      `completed`/`received` by admin with the notes (the key was dropped).
      Under `schema` the same run wrote rows and no task. Not run live: the
      case link's collect (needs a link share and a comment written as the
      link; unit-tested). FOUND, not of this change: asking for advice with a
      deadline already past answers 500 on both stores ("No transition allows
      moving status from expired to requested"): the timer expires the row
      on save and the request then writes `requested` over it.

- [x] 4.8 The default flips to `task` (D7): `AdviceTaskStore::store()` reads an
      unset or empty `advice_store` as `task`; `schema` and any other value keep
      the schemas. The repair step follows it through `writesTasks()`, so an
      upgraded instance without a setting moves its rows on upgrade. Precondition
      met by 4.7 (pin e2e 3/3 under both stores). dossiq#10466.

- [x] 4.9 A refused consultation writes nothing: the decidesk raise runs before
      the obligation and the task, and a refusal deletes the saved row again
      (when the delete fails, the obligation is placed so the case stays held).
      dossiq#10472.

## 5. Remove

- [x] 4.10a Create and answer write the task only (Ruben, 28 Dec, dossiq#10467 option a):
      under `advice_store: task`, `AdviceRequestFiling::file` raises the decidesk Decision on a
      fresh id and then writes the advice task keyed on it, with no `adviesAanvraag` row; a
      refused decision or task fails the request and stores nothing. `AdviceRepository::find`
      reads the request from its task and `save` (the `received` transition) only follows onto the
      task, failing the transition when the engine refuses. A request filed before the flip, which
      has only a row, keeps the row path. The task keeps its case in `metadata.caseId`.
- [x] 4.10b Timer and expiry on the task. The request is armed from its task
      (`AdviceRequestFiling`), and `AdviceRepository::findOpen` reads every open advice task
      (`EngineTaskKeyedGateway::openTasksOfKind` over the engine's `findOpenByKind`, `AdviceTaskLookup::findOpen`,
      `AdviceTaskStore::openAdviceRequests`), so `ArmAdviceTimers` re-arms open tasks under `task`; a row no task
      holds yet stays in the list. A late answer on an expired task goes through the engine's late-answer verb
      (`EngineTaskKeyedGateway::completeLateWithResult`, openregister#21089); an engine without the verb refuses it.
- [ ] 5.1 After one release with `task` as default: `adviceRequest`,
      `adviceResponse`, `adviesAanvraag` and `consultation` leave the
      register; `git grep -w` on each slug in `lib/ src/ tests/` returns
      nothing outside the repair step.
- [ ] 5.2 The eight request fields leave `bacAdviceRequest` (D5).
- [ ] 5.3 Re-run umbrella 0.3: no sibling app reads a removed slug.

## ADDED Requirements

### Requirement: An advice request runs as an OpenRegister task (REQ-ADV-TASK-01)

When the `advice_store` setting is `task`, asking for advice, opening a consultation and referring an objection SHALL each create one OpenRegister task of kind `advice` on the case, with the advisor as assignee or candidate group, the deadline as due date and the question as description. While the setting is `schema` (the default), the existing schemas SHALL stay the store.

#### Scenario: Asking for advice creates a task

@e2e exclude covered by tests/Unit/Service/Advice/AdviceTaskStoreTest.php::testAnInternalAdviceRequestIsAnAssignedAdviceTask and ::testAdviceTasksReadAsAdviceRequests (phpunit)

- **GIVEN** `advice_store` is `task`
- **WHEN** a handler asks "Welstand" for advice on a case with deadline 20 November
- **THEN** one task of kind `advice` SHALL exist on the case, assigned to Welstand, due 20 November
- **AND** the case's advice card SHALL show it as Open

#### Scenario: A refused consultation writes nothing

@e2e exclude covered by tests/Unit/Service/ConsultationServiceTest.php::testARefusedConsultationLeavesNoRowObligationOrTask and ::testARowThatCannotBeTakenBackStillHoldsTheCase (phpunit); the refusal needs decidiq switched off, which the e2e stack cannot do per test

- **GIVEN** the decision app is not installed and `advice_store` is `task`
- **WHEN** a handler posts a consultation to `POST /api/consultations`
- **THEN** the call SHALL answer 400
- **AND** the case SHALL have no new consultation and no new advice task
- **AND** when the saved consultation cannot be deleted again, its mandatory obligation SHALL still be placed, so the case does not move on

#### Scenario: An external advisor is not notified as a user

@e2e exclude covered by tests/Unit/Service/Advice/AdviceTaskStoreTest.php::testAnExternalAdvisorIsNotTheAssignee (phpunit)

- **GIVEN** `advice_store` is `task`
- **WHEN** a handler asks the Veiligheidsregio for advice
- **THEN** the task SHALL have performer type `external` and nobody SHALL be notified as its assignee

#### Scenario: The old store is one setting away

@e2e exclude covered by tests/Unit/Service/Advice/AdviceTaskStoreTest.php::testTheSchemaStoreWritesNoTask and ::testOnlyTaskSelectsTheTaskStore and tests/Unit/Service/Advice/AdviceRequestFilingTest.php::testNoTaskStoreAnswerMeansTheRowsAreRead (phpunit)

- **GIVEN** advice requests created while `advice_store` was `task`
- **WHEN** the setting is changed back to `schema`
- **THEN** the case's advice card SHALL show the requests from the schema rows written alongside

#### Scenario: A new instance stores advice as tasks

- **GIVEN** an instance where `advice_store` was never set
- **WHEN** a handler asks "Welstand" for advice on a case with deadline 20 November
- **THEN** one task of kind `advice` SHALL exist on the case, assigned to Welstand, due 20 November, and the case's advice card SHALL show it as Open
- @e2e exclude {the default is a setting fallback; covered by AdviceTaskStoreTest::testAnUnsetSettingSelectsTheTaskStore, and the card under the task store by advice-on-the-case.spec.ts}

#### Scenario: An explicit choice of the schemas is kept

- **GIVEN** an instance where an administrator set `advice_store` to `schema`
- **WHEN** dossiq is upgraded to the release with the new default
- **THEN** advice requests SHALL still be stored in the schema rows, and the advice card SHALL read them as before
- @e2e exclude {setting fallback only; covered by AdviceTaskStoreTest::testOnlyTaskSelectsTheTaskStore}

#### Scenario: The repair step runs on upgrade

- **GIVEN** an upgraded instance with open `adviesAanvraag` and `consultation` rows and no explicit `advice_store`
- **WHEN** the repair step `MoveAdviceRequestsOntoTasks` runs
- **THEN** every row SHALL have one task with `metadata.legacyRef` `<slug>/<uuid>`, and running it again SHALL create none
- @e2e exclude {repair step; covered by AdviceTaskStoreTest::testARowIsMovedOnce, the step follows AdviceTaskStore::writesTasks()}

### Requirement: The objection's Awb record stays on dossiq (REQ-ADV-TASK-02)

A committee referral SHALL keep its bezwaar, committee, panel, signature evidence, hearing report, conclusion, recommendation and dissenting opinions on the dossiq `bacAdviceRequest` record, which SHALL reference the advice task that carries its deadline, advice text and documents.

#### Scenario: Referral links its task

@e2e exclude covered by tests/Unit/Service/Advice/AdviceTaskStoreTest.php::testAReferralIsAnAdviceTaskOnTheObjection (phpunit)

- **GIVEN** `advice_store` is `task`
- **WHEN** a bezwaar is referred to its committee
- **THEN** the `bacAdviceRequest` SHALL hold the committee and panel and reference one advice task due twelve weeks after the referral

### Requirement: The overdue-advice marker reads the advice the case holds (REQ-ADV-TASK-03)

The `advice-request-overdue` attention condition SHALL read the advice requests from the store advice requests are written to, so that a case with an advice request past its deadline shows the marker.

#### Scenario: Overdue advice marks the case

@e2e exclude covered by tests/Unit/Service/CaseAttentionConditionServiceTest.php::testOverdueAdviceRequestsAreCounted (phpunit)

- **GIVEN** a case with an advice request whose deadline has passed and which has not been received
- **WHEN** the case's attention markers are evaluated
- **THEN** the `advice-request-overdue` marker SHALL be on

#### Scenario: An expired advice stays overdue until a late answer

@e2e exclude covered by tests/Unit/Service/CaseAttentionConditionServiceTest.php::testOverdueAdviceRequestsAreCounted (phpunit)

- **GIVEN** a case with an advice request the advice timer stored as `expired`
- **WHEN** the case's attention markers are evaluated
- **THEN** the `advice-request-overdue` marker SHALL be on, because expiry is not an answer
- **AND WHEN** the advice arrives late and the request moves from `expired` to `received`
- **THEN** the marker SHALL clear on the next evaluation

### Requirement: The case advice card reads the store the setting names (REQ-ADV-TASK-04)

`GET /api/cases/{id}/advice-requests` SHALL answer the case's advice requests from the task store when `advice_store` is `task`, and from the `adviesAanvraag` rows otherwise or when the task engine cannot be asked. A task read this way SHALL carry the id of the row it stands for (so a reminder or transition posted on it reaches that row while both stores are written), its own task uuid, the advisor (the external party of an external advice, else the assignee), when it was asked, its deadline, when the answer came and its status. A consultation's or an objection referral's task on the same case SHALL NOT be read as advice on the case. The closing guard SHALL keep reading the rows until external advice is answered through the portal task.

#### Scenario: The card reads the tasks under the task store

@e2e exclude covered by tests/Unit/Service/Advice/AdviceRequestFilingTest.php::testTheCasesAdviceRequestsComeFromTheTaskStore (phpunit)

- **GIVEN** `advice_store` is `task` and a case with an advice request to Lars received on 10 November and an external advice to the Welstandscommissie still open
- **WHEN** the case's advice requests are asked for
- **THEN** two rows SHALL be answered, carrying the request rows' ids, Lars and the Welstandscommissie as advisors, the first received on 10 November and the second requested

#### Scenario: The rows answer when the engine cannot be asked

- **GIVEN** `advice_store` is `task` and the task engine cannot be reached
- **WHEN** the case's advice requests are asked for
- **THEN** the `adviesAanvraag` rows SHALL be answered

#### Scenario: The card lists what the endpoint answers, newest first

- **GIVEN** a case with an advice request asked on 1 November and one asked on 12 November, under either `advice_store` value
- **WHEN** a handler opens the case's advice card
- **THEN** the card SHALL read `GET /api/cases/{id}/advice-requests` and list the 12 November request first
- **AND** after the handler asks for advice from the card's title row, the card SHALL read the endpoint again and list the new request

### Requirement: The case's consultations read the store the setting names (REQ-ADV-TASK-05)

`GET /api/consultations/case/{caseId}` SHALL answer the case's consultations from the task store when `advice_store` is `task`, and from the `consultation` rows otherwise or when the task engine cannot be asked. Only tasks standing for a `consultation` row SHALL be read, each carrying that row's id, its own task uuid, the case, subject, consultation number, advice authority, advisory body, whether it is mandatory, the assignee, the latest response date and its status: `open` while nobody took it, `in_handling` once taken, `advice_uitgebracht` when answered, `closed` once the case worker processed the advice and `withdrawn` when cancelled. The blocking guard SHALL keep reading the rows, since the obligations it settles are kept on them.

#### Scenario: The case's consultations come from the tasks under the task store

- **GIVEN** `advice_store` is `task` and a case with a mandatory consultation of the Brandweer still open and an advice request to Lars
- **WHEN** the case's consultations are asked for
- **THEN** one row SHALL be answered, carrying the consultation row's id, the Brandweer as advice authority, mandatory and status `open`

#### Scenario: The rows answer when the engine cannot be asked

- **GIVEN** `advice_store` is `task` and the task engine cannot be reached
- **WHEN** the case's consultations are asked for
- **THEN** the `consultation` rows SHALL be answered

### Requirement: The department reports read the store the setting names (REQ-ADV-TASK-06)

The due-soon list (`GET /api/consultations/due-soon`) and the bottleneck report (`GET /api/consultations/bottlenecks`) SHALL be built from the advice tasks of every case when `advice_store` is `task`, and from the `consultation` rows otherwise or when the task engine cannot be asked. Only tasks standing for a `consultation` row SHALL count, each read as that row (as REQ-ADV-TASK-05 reads it, with the task's object as the case). The due-soon list SHALL keep only what the reader may read, as it does over the rows.

#### Scenario: The due-soon list comes from the open tasks under the task store

- **GIVEN** `advice_store` is `task`, the warning offset is 5 days, and an open consultation task of the Brandweer due in 2 days on a case the coordinator may read
- **WHEN** the coordinator opens the due-soon list
- **THEN** that consultation SHALL be listed with status `open` and the Brandweer as advice authority

#### Scenario: The rows answer when the engine cannot be asked

- **GIVEN** `advice_store` is `task` and the task engine cannot be reached
- **WHEN** the due-soon list or the bottleneck report is asked for
- **THEN** it SHALL be built from the `consultation` rows

### Requirement: An external advice answered outside closes its task (REQ-ADV-TASK-07)

When `advice_store` is `task`, an advice whose advisor has no engine identity SHALL still end its task when the answer is recorded: the handler marking an external advice request (`type: extern`) as received, and an answer collected from the case link onto its consultation, SHALL complete the advice task with outcome `received`, recorded as completed by `dossiq` with the reason on the task's audit. A task that is already closed SHALL be left as it ended. A request to the consultation's answer endpoint SHALL NOT be able to claim that its answer came in through the case link. Until an external advisory body can identify at the portal, the case link SHALL remain the external path.

#### Scenario: The handler records an external advice as received

@e2e exclude covered by tests/Unit/Service/Advice/AdviceTaskStoreTest.php::testAReceivedExternalAdviceIsClosedByDossiq (phpunit)

- **GIVEN** `advice_store` is `task` and an open external advice request to the Welstandscommissie on a case
- **WHEN** the handler records the advice as received
- **THEN** its advice task SHALL be completed with outcome `received` and `dossiq` as who completed it

#### Scenario: An answer collected from the case link closes the consultation's task

@e2e exclude covered by tests/Unit/Service/Advice/ConsultationTaskFollowerTest.php::testAnAnswerFromTheCaseLinkIsClosedByDossiq (phpunit)

- **GIVEN** `advice_store` is `task` and a consultation of the Brandweer answered through the case link
- **WHEN** the handler collects the answer
- **THEN** the consultation SHALL read `advice_uitgebracht` and its task SHALL be completed with outcome `received` by `dossiq`, not by the handler

#### Scenario: A request body cannot claim an outside answer

- **GIVEN** a case worker posts an answer to a consultation with `answeredOutside` in the body
- **WHEN** the answer is recorded
- **THEN** the key SHALL be dropped and the task SHALL follow as an answer by that case worker

### Requirement: An advisory body with a portal account answers through the portal task (REQ-ADV-TASK-08)

An `advisoryBody` SHALL be able to hold `portalSubject`, the `subjectRef` of the portal account that answers for it. An admin fills it through portaliq's generic `POST /api/accounts/for-object` for the advisory body object and its e-mail address; dossiq SHALL NOT call portaliq from its backend for it. When `advice_store` is `task` and a handler asks for external advice from an active advisory body that holds `portalSubject`, the advice task SHALL be assigned to `party:<portalSubject>`, name dossiq's portal action in `metadata.completeVia`, and SHALL be completed only for a signed-in portal subject whose `partyReference()` equals that assignee, with the advisor's conclusion as the task's outcome. An advisory body without `portalSubject` SHALL keep the case link as its external path (REQ-ADV-TASK-07). The case link of a request answered through the portal SHALL stop accepting an answer once its task is completed.

#### Scenario: Asking an advisory body with a portal account addresses the portal party

- **GIVEN** `advice_store` is `task` and the advisory body Welstandscommissie holds `portalSubject` `welstand@example.org`
- **WHEN** a handler asks the Welstandscommissie for advice on a case with deadline 20 November
- **THEN** one task of kind `advice` SHALL exist on the case, assigned to `party:welstand@example.org`, due 20 November, with dossiq's portal action in `metadata.completeVia`

#### Scenario: The advisory body answers in the portal

- **GIVEN** that open advice task
- **WHEN** the portal subject `welstand@example.org` completes it with conclusion `positive` and a PDF
- **THEN** the task SHALL be completed with outcome `positive`, the PDF as evidence and that subject as who completed it
- **AND** the case's advice card SHALL show the request as received

#### Scenario: Another portal subject cannot answer

- **GIVEN** that open advice task
- **WHEN** a different signed-in portal subject posts an answer for it
- **THEN** the answer SHALL be refused and the task SHALL stay open

#### Scenario: An advisory body without a portal account keeps the case link

- **GIVEN** `advice_store` is `task` and the advisory body Veiligheidsregio holds no `portalSubject`
- **WHEN** a handler asks the Veiligheidsregio for advice
- **THEN** the task SHALL have performer type `external` and the answer SHALL come in through the case link as REQ-ADV-TASK-07 describes


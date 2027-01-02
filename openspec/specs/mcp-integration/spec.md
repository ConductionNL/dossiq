---
status: done
---

# MCP Integration Specification

## Purpose

@e2e exclude Backend MCP tool surface; invoked by the AI orchestrator (Hermiq) over JSON-RPC and the chat facade, not via the browser UI.

dossiq writes no MCP tool code of its own. Per ADR-063 OpenRegister is the single MCP registry: dossiq declares a curated, read-only `x-openregister-mcp` dialect on 12 of its schemas, and OpenRegister derives 20 `dossiq.{schema}.{verb}` tools from it. Authorisation is OpenRegister RBAC in the caller's own session. The hand-written provider (`dossiq.listProcesses`, `dossiq.getProcessDetails`) was removed by the `dossiq-mcp-adoption` change; its tools map onto `dossiq.case.search`, `dossiq.case.get` and `dossiq.statusRecord.search`.

## Requirements

### Requirement: REQ-MCP-101 — Curated x-openregister-mcp dialect on exactly 12 schemas

Dossiq MUST declare `x-openregister-mcp` with `enabled: true` on exactly these 12 schemas and on no others: `case`, `caseType`, `statusType`, `statusRecord`, `decision`, `result`, `resultType`, `document`, `caseDocument`, `objectionProceeding`, `deadlineInstance`, `complaint`. (Amended 10 Oct 2026 at build: the draft named `task`, `bezwaar` and `termijnInstance`; `bezwaar` and `termijnInstance` were renamed to `objectionProceeding` and `deadlineInstance` by #849, and the case task moved onto OpenRegister's engine `Task`, which is not a register object and so cannot carry the dialect.) Every other schema owned by Dossiq MUST remain at the dialect default (absent / OFF). The block MUST live inside the schema's `configuration` object, which is where `SchemaDerivedToolProvider::mcpAnnotation()` reads it.

#### Scenario: Only the curated schemas are enabled
@e2e exclude covered by tests/Unit/Mcp/DossiqMcpDialectTest.php::testExactlyTheCuratedSchemasOptIn (phpunit)

- **WHEN** the Dossiq registers are imported into OpenRegister
- **THEN** exactly 12 Dossiq schemas SHALL carry `configuration["x-openregister-mcp"]["enabled"] === true`
- **AND** no other Dossiq schema SHALL carry an `x-openregister-mcp` block

#### Scenario: Personal-data and control-plane schemas stay off
@e2e exclude covered by tests/Unit/Mcp/DossiqMcpDialectTest.php::testExactlyTheCuratedSchemasOptIn (phpunit): exactly the curated schemas carry the dialect with exactly their verbs, so no personal-data, control-plane, mandate or audit-log schema is ever exposed

- **WHEN** any schema carrying persoonsgegevens (`brpPerson`, `contactmoment`, `customerContact`, the sociaal-domein set, the zaakportaal set), any tenant/SaaS control-plane schema, any mandate/authorisation schema, or any audit-log schema is inspected
- **THEN** it SHALL carry no `x-openregister-mcp` block and SHALL emit no MCP tool

### Requirement: REQ-MCP-102 — The derived Dossiq tool surface is read-only

Every verb Dossiq declares MUST be `search` or `get`, with `scope: "read"` and `readOnlyHint: true`. Dossiq MUST NOT declare `create`, `update`, or `delete` on any schema. Rationale (design.md §D6): every lawful Dossiq write passes through a service that enforces a state-machine guard, a mandate check, a statutory clock, or an Archiefwet retention rule, and a derived write verb writes straight through `ObjectService`, bypassing all of them.

#### Scenario: No write verb is emitted
@e2e exclude covered by tests/Unit/Mcp/DossiqMcpDialectTest.php::testEveryDeclaredBlockIsValidAndReadOnly (phpunit): every declared block passes the dialect's shape rules and the read-only posture, so no derived tool is a create, update or delete

- **WHEN** the derived tool list is enumerated for `appId = dossiq`
- **THEN** no tool id SHALL end in `.create`, `.update`, or `.delete`

#### Scenario: Case transitions are not agent-writable

- **WHEN** an agent attempts to advance or close a case
- **THEN** no MCP tool SHALL exist that writes `case.status` directly
- **AND** the agent SHALL be unable to bypass `StatusTransitionService` guard evaluation, `statusRecord` emission, automatic actions, or termijn recalculation

#### Scenario: Cases and dossiers cannot be destroyed by an agent

- **WHEN** an agent attempts to delete a case, decision, or document
- **THEN** no `delete` tool SHALL exist for any Dossiq schema, because destruction (vernietiging) of a zaakdossier is an authorised act governed by the selectielijst (`resultType.archivalPeriod` / `archivalAction`) under the Archiefwet

### Requirement: REQ-MCP-103 — Every declared search filter is a real schema property

Each `search.filters` entry MUST name a property that exists on that schema, because `McpAnnotationValidator::validateFilters()` rejects the schema at import otherwise. The declared filters SHALL be exactly: `case` → `status`, `caseType`, `assignee`, `priority`, `identifier`, `isFinalStatus`; `caseType` → `identifier`, `catalogus`, `isDraft`; `statusType` → `caseType`, `isFinal`; `statusRecord` → `case`, `statusType`; `decision` → `case`, `decisionType`, `decisionDate`; `resultType` → `caseType`, `archivalAction`; `document` → `documentType`, `status`, `confidentiality`; `caseDocument` → `case`, `document`; `objectionProceeding` → `case`, `status`, `objection`; `deadlineInstance` → `case`, `status`, `deadlineDefinition`. `result` and `complaint` declare `get` only and therefore no filters.

#### Scenario: Import accepts every declared filter
@e2e exclude covered by tests/Unit/Mcp/DossiqMcpDialectTest.php::testOpenRegistersValidatorAcceptsEveryBlock and ::testTheDeclaredSearchFiltersAreExactlyTheSpecifiedSet (phpunit): OpenRegister's annotation validator accepts every block when it is loadable (the test says when it is not) and the declared search filters are exactly the specified set

- **WHEN** the registers are imported
- **THEN** `McpAnnotationValidator` SHALL return zero errors for every Dossiq schema
- **AND** no `mcp-unknown-filter` / `mcp-filters-not-search` error SHALL be raised

#### Scenario: No identifying property is a filter
@e2e exclude covered by tests/Unit/Mcp/DossiqMcpDialectTest.php::testTheDeclaredSearchFiltersAreExactlyTheSpecifiedSet (phpunit)

- **WHEN** the `case` search filter list is inspected
- **THEN** it SHALL NOT contain `initiatorSourceId`, `initiatorDisplayName`, `initiatorType`, or `requester`
- **AND** an agent SHALL therefore be unable to look up or enumerate cases by BSN or by citizen name

### Requirement: REQ-MCP-104 — Personal-data posture of the enabled set (AVG)

Because the dialect offers no server-side field projection, an enabled schema returns everything it stores; Dossiq MUST therefore constrain exposure by schema and verb. `complaint` MUST declare `get` only — never `search` — because `complaint.complainant` is an embedded citizen record (naam + contactgegevens) and a search would let an agent sweep complainants. `case` MAY declare `search` and `get` despite `initiatorSourceId` potentially carrying a BSN, on the condition of REQ-MCP-103's filter restriction, OpenRegister RBAC in the caller's own session, and the immutable audit trail; this residual risk is recorded, not hidden.

#### Scenario: Complaint cannot be swept
@e2e exclude covered by tests/Unit/Mcp/DossiqMcpDialectTest.php::testAComplaintDeclaresGetAndNoSearch (phpunit)

- **WHEN** an agent calls the Dossiq tool surface looking for complaints
- **THEN** only `dossiq.complaint.get` SHALL exist, requiring an id the agent already holds from case context
- **AND** no `dossiq.complaint.search` tool SHALL exist

#### Scenario: BSN is never a lookup key
@e2e exclude covered by tests/Unit/Mcp/DossiqMcpDialectTest.php::testTheDeclaredSearchFiltersAreExactlyTheSpecifiedSet (phpunit)

- **WHEN** an agent supplies a BSN as a search filter on any Dossiq tool
- **THEN** the call SHALL be rejected as an undeclared filter by `SchemaDerivedToolProvider::search()`

### Requirement: REQ-MCP-105 — OpenRegister RBAC is the single authorisation gate

The Dossiq MCP surface MUST delegate all authorisation to OpenRegister RBAC, invoked in the caller's ambient Nextcloud session with no impersonation and no system account — identical to the REST path the Dossiq UI already uses (`/apps/openregister/api/objects` via `useObjectStore`, ADR-022). Dossiq MUST NOT re-implement a per-object ACL in the MCP path. The "cases I work on" question SHALL be served by `dossiq.case.search` with the declared `assignee` filter.

#### Scenario: MCP reads match UI reads

- **WHEN** a non-privileged user invokes `dossiq.case.search`
- **THEN** the result set SHALL be exactly the set of cases that user can already read through the Dossiq UI

#### Scenario: My cases

- **WHEN** an agent is asked which cases the current user is handling
- **THEN** it SHALL call `dossiq.case.search` with `filters: { assignee: <current user id>, isFinalStatus: false }`

### Requirement: REQ-MCP-201 — First IMcpScannableServices opt-in, exact enumeration

Dossiq MUST add `lib/Mcp/DossiqScannableServices.php` implementing `OCA\OpenRegister\Mcp\IMcpScannableServices`, registered in `lib/AppInfo/Application.php`, whose `getScannableServiceClasses()` returns exactly the service classes that carry at least one `#[McpTool]` method — no more (an over-broad list makes unrelated public methods reflection candidates) and no fewer. Dossiq MUST NOT reintroduce any `IMcpToolProvider` implementation (that is the seam `dossiq-mcp-adoption` closed: a hand-written provider shadows derived twins).

#### Scenario: Scanner discovers exactly the curated tools
@e2e exclude covered in part by tests/Unit/Mcp/DossiqScannableServicesTest.php::testTheListIsExactlyTheAttributedClasses and ::testEveryToolDeclaresWhatTheScannerAndTheGrantMatrixRead (phpunit): the scannable list is exactly the classes that carry a tool and the tool names equal the curated set; the count of 22 derived tools is not asserted (the dialect test asserts 20 derived tools) and tools/list itself is not run here

- **WHEN** `tools/list` is enumerated for `appId = dossiq` after this change
- **THEN** it SHALL contain the 22 derived tools from `dossiq-mcp-adoption` plus exactly the curated ids of REQ-MCP-202 and REQ-MCP-204
- **AND** no `IMcpToolProvider` implementation SHALL exist under `lib/`

### Requirement: REQ-MCP-202 — Curated aggregation reads

Dossiq MUST expose, via `#[McpTool]` on the named owning service, the read tools `dossiq.getDeadlineDashboard` (`DeadlineReportingService`), `dossiq.getDoorlooptijdMetrics` (`DoorlooptijdService`), `dossiq.getKpiOverview` (`KpiAggregationService`), `dossiq.getWorkload` (`WorkQueueService`), and `dossiq.listAvailableTransitions` (`StatusTransitionService`). Each MUST declare `scope: "read"`, `reach: "user"`, `readOnlyHint: true`, and MUST return aggregates or transition metadata — never citizen rows. Reads and writes MUST be separate tools: no curated tool both reports and mutates.

#### Scenario: Deadline-breach question is answerable

- **WHEN** an agent is asked which cases breach their deadline this week
- **THEN** it SHALL be able to answer from `dossiq.getDeadlineDashboard` (optionally joined with the derived `dossiq.termijnInstance.search`) without any write grant and without sweeping case rows

#### Scenario: Reads run under the caller's own RBAC

- **WHEN** a non-privileged user's agent invokes any REQ-MCP-202 tool
- **THEN** the result SHALL reflect only data that user can already read through the Dossiq UI (ambient session, no impersonation)

### Requirement: REQ-MCP-203 — Overdue complaints via redacted projection

Dossiq MUST expose `dossiq.listOverdueComplaints` via `#[McpTool]` on `ComplaintService` (`scope: "read"`, `reach: "user"`, `readOnlyHint: true`), returning per complaint at most: complaint number, subject, category, status, handler, `acknowledgementOfReceiptDeadline`, `afhandelDeadline`, and overdue flags. The projection MUST be applied in the method body and MUST NOT include `complainant` (an embedded citizen record) or any of its fields. The `complaint` schema's dialect posture from REQ-MCP-104 (get-only, no `search`) MUST remain unchanged.

#### Scenario: Overdue complaints without complainant exposure

- **WHEN** an agent asks which complaints are past their afhandeltermijn
- **THEN** `dossiq.listOverdueComplaints` SHALL return the overdue complaints' handling fields
- **AND** no result item SHALL contain `complainant` or any complainant contact detail
- **AND** `dossiq.complaint.search` SHALL still not exist

### Requirement: REQ-MCP-204 — Guard-enforcing write tools, one per action, on the owning service

Dossiq MUST expose exactly these write tools via `#[McpTool]`, each on the named owning service so that every guard, clock, mandate check and notification of the human path also runs on the agent path, and each declaring the listed `scope` and `reach` (Hermiq treats these declarations as the enforcement floor):

- `dossiq.transitionCase` — `StatusTransitionService` (guard evaluation, `statusRecord` emission, automatic actions, termijn recalculation); `scope: "update"`, `reach: "instance"`.
- `dossiq.reassignCase` — `CaseAssignmentService::reassign()` (the single-case form of the caseload release, coordinators only, the receiver notified); `scope: "update"`, `reach: "instance"`.
- `dossiq.completeTask` — workflow engine step completion (`CaseTaskActions::complete()`, the engine task verb the case page uses), never a raw `task` object write; `scope: "update"`, `reach: "instance"`.
- `dossiq.extendDeadline` — `DeadlineExtensionService`; `scope: "update"`, `reach: "instance"`.
- `dossiq.pauseDeadline` / `dossiq.resumeDeadline` — `DeadlinePauseService`; `scope: "update"`, `reach: "instance"`.
- `dossiq.scheduleAppointment` — `AppointmentService`; `scope: "create"`, `reach: "external"` (notifies the citizen).
- `dossiq.cancelAppointment` — `AppointmentService`; `scope: "update"`, `reach: "external"`.
- `dossiq.draftBeschikking` — `DecisionLifecycleService::compose()`, draft only; `scope: "create"`, `reach: "user"`.

No curated write MUST bypass its owning service to write through `ObjectService`, and no derived (`x-openregister-mcp`) write verb MUST be declared on any Dossiq schema (REQ-MCP-102 stands).

#### Scenario: Agent transition runs the full state machine
@e2e exclude covered in part by tests/Unit/Service/Mcp/CaseToolsTest.php::testTransitionRunsTheEngineAsTheCaller (the transition goes through the status transition engine as the caller, marked as made through the assistant); the engine's own guard evaluation, statusRecord, automatic actions and termijn recalculation are asserted in its own tests (phpunit)

- **WHEN** an agent invokes `dossiq.transitionCase` for a permitted transition
- **THEN** guard evaluation, `statusRecord` emission, automatic actions and termijn recalculation SHALL all occur exactly as for the same transition performed in the UI

#### Scenario: Guards can say no
@e2e exclude covered by tests/Unit/Service/Mcp/CaseToolsTest.php::testTransitionOnACaseTheCallerMayNotChangeIsRefusedBeforeTheEngine and ::testAFailedGuardComesBackAsAnEnvelope (a case the caller may not change is refused, a failed guard comes back as an error envelope naming the guard) (phpunit)

- **WHEN** a non-privileged user's agent invokes any REQ-MCP-204 tool on a case that user may not modify
- **THEN** the owning service SHALL deny the action and the tool SHALL return an error, not a partial effect

#### Scenario: Task completion goes through the engine
@e2e exclude covered in part by tests/Unit/Service/Mcp/CaseToolsTest.php::testATaskCompletesThroughTheEngineVerb (a task completes through the engine verb); that no tool creates or edits a task object directly is not asserted here (phpunit)

- **WHEN** an agent completes a task via `dossiq.completeTask`
- **THEN** the workflow engine SHALL advance the step and materialise `isTerminalStatus`
- **AND** no tool SHALL exist that creates or edits a `task` object directly

### Requirement: REQ-MCP-205 — Explicit reach on every curated tool; writes default-deny

Every curated (two-segment) Dossiq tool MUST explicitly declare a `reach` from the closed vocabulary `self`/`user`/`instance`/`external` — a two-segment id carries no verb for Hermiq's `ToolReachResolver` to infer from, and an undeclared reach resolves to `external` (fail-closed), silently over-gating the tool. Every write tool MUST be default-deny: invocable by an agent only after an operator grants that agent that tool (or its scope×reach class) in Hermiq — Dossiq MUST NOT mark any write tool as default-granted.

#### Scenario: Ungranted write is not invocable

- **WHEN** a freshly created agent with no write grants attempts `dossiq.reassignCase`
- **THEN** the invocation SHALL be denied by grant resolution before the Dossiq service is reached

#### Scenario: Declared reach matches the contract
@e2e exclude covered by tests/Unit/Mcp/DossiqScannableServicesTest.php::testEveryToolDeclaresWhatTheScannerAndTheGrantMatrixRead (phpunit): every curated tool declares the reach the contract names, and scheduleAppointment and cancelAppointment are external

- **WHEN** the tool catalogue is enumerated
- **THEN** every curated Dossiq tool SHALL carry an explicit valid `reach`, and `dossiq.scheduleAppointment` / `dossiq.cancelAppointment` SHALL resolve to `external`

### Requirement: REQ-MCP-206 — Human approval of AI writes is hermiq's policy

Whether an AI write waits for a human (Hermiq `ApprovalService`, EU AI Act Art. 14 human oversight) MUST be decided by hermiq's policy alone (decision 176). Dossiq MUST NOT declare an approval floor or an approval posture on any tool, and MUST NOT ship a grant or a `#noapproval` waiver. What dossiq owes is a classification hermiq can gate on: every curated write tool MUST declare `readOnlyHint: false` and its `scope`, so that `ToolGrantResolver::requiresGrant()` classifies it as a write: an agent not granted it is not offered it. A granted write waits for a human when hermiq's policy classifies it `confirm` (an organisation guardrail policy entry; hermiq confirms reach `external` by default), and one grant entry can waive that with hermiq's `#noapproval` fragment; both are hermiq settings, made in hermiq.

#### Scenario: An agent without the grant cannot reassign

- **GIVEN** an agent with no grant for `dossiq.reassignCase`
- **WHEN** it is asked to move a case to another handler
- **THEN** the tool SHALL NOT be offered to it and no case SHALL move

#### Scenario: Reassignment waits for a human when hermiq's policy says so

- **GIVEN** an agent granted `dossiq.reassignCase` and an organisation guardrail policy in hermiq that classifies it `confirm`
- **WHEN** it is told "Henk is out sick — move his open bezwaar cases to Fatima" and invokes `dossiq.case.search(filters: { assignee: "henk", isFinalStatus: false })` followed by `dossiq.reassignCase` per case
- **THEN** each reassignment SHALL pend as an approval in hermiq and no case SHALL move until a user approves it
- **AND** approved reassignments SHALL execute through `CaseAssignmentService::reassign()` with its normal notifications

#### Scenario: Dossiq declares no approval floor
@e2e exclude covered in part by tests/Unit/Mcp/DossiqScannableServicesTest.php::testEveryToolDeclaresWhatTheScannerAndTheGrantMatrixRead (phpunit): a write tool never claims readOnlyHint true and declares a scope, and the reads are read-only; that no tool carries an approval declaration and that no grant ships is not asserted here

- **WHEN** the curated tool attributes under `lib/` are inspected
- **THEN** every write tool SHALL declare `readOnlyHint: false` and a `scope`
- **AND** no tool SHALL carry an approval declaration, and no grant or waiver SHALL ship with dossiq

### Requirement: REQ-MCP-207 — Standing refusals

Dossiq MUST NOT expose, curated or derived: beschikking approval, signing, or dispatch (`akkoord`/`onderteken`/`verzend` — mandate via `MandaatCheckService`, parafering route, citizen dispatch; drafting per REQ-MCP-204 is the automation boundary); case creation or deletion (intake paths and the Archiefwet own them — REQ-MCP-102's reasoning stands); freeform or bulk status transitions (`StatusTransitionController::freeform`/`bulkExecute` — guard-bypassing and mass-effect variants); and any tool over tenant, mandate, parafering, or audit administration schemas/services.

#### Scenario: An agent cannot issue a beschikking
@e2e exclude covered by tests/Unit/Service/Mcp/DecisionDocumentToolsTest.php::testTheToolClassOffersNoApproveSignOrSend (the tool class has no approve, sign or send method) and ::testDraftingOnACaseTheCallerMayNotChangeIsRefused (phpunit)

- **WHEN** an agent is asked to sign and send the beschikking for a case
- **THEN** no tool SHALL exist for approval, signing, or dispatch — only `dossiq.draftBeschikking` (gated, draft only) — and the agent SHALL answer that signing and sending are human acts on the beschikking detail page

#### Scenario: No mass-effect surface

- **WHEN** the tool catalogue is enumerated
- **THEN** no curated tool SHALL accept a list of case ids for a single transition or reassignment invocation

### Requirement: REQ-MCP-208 — Every curated invocation is audited

Every curated tool invocation — including denied grants, pending approvals, approvals, rejections, and executed effects — MUST be traceable in the audit surfaces: the OpenRegister audit trail for object effects and Hermiq's run history / approval records for the invocation chain. Dossiq MUST NOT suppress or bypass audit emission on any curated path. (Known fleet limitation, inherited not widened: object-level audit attributes to the session user, not the agent principal — openregister #369.)

#### Scenario: A gated write leaves a full trail

- **WHEN** a `dossiq.extendDeadline` invocation is approved and executed
- **THEN** the approval record, the invocation, and the resulting termijn change SHALL each be retrievable from their respective audit surfaces after the fact

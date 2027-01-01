---
status: done
status-note: Reverse-synced 2026-06-13 from an archived fully-implemented change; capability code confirmed present on development.
---
# workflow-definition-engine Specification

## Purpose
Provides a configurable workflow engine where functional administrators define case lifecycles as OpenRegister objects, with process steps, guarded status transitions (checklist, required field, required document, role), and automatic actions (email, task, sub-case, webhook, set-field, notify). It supports workflow versioning that pins running cases to their bound version, workflow inheritance, JSON export/import, REST endpoints for CRUD and transition execution, and visual editing without developer involvement.

## Requirements

### Requirement: Workflow Definition Model

A workflow definition SHALL consist of:
- Process steps (ordered tasks within a status)
- Status transitions (permitted state changes with guards and actions)
- Guards (checklist items, required fields, required documents, role restrictions)
- Automatic actions (email, task creation, sub-case creation, webhooks, field updates, notifications)

All workflow definitions SHALL be stored as OpenRegister objects with schema validation.

#### Scenario: Workflow template defines status lifecycle with steps and transitions

@e2e exclude covered in part by tests/Unit/Service/Workflow/WorkflowDefinitionStepsStoredTest.php::testStepsAndTransitionsAreStoredInOrderAndReadBackIntact (a definition's ordered steps and transitions are stored and read back intact) (phpunit); the API route that serves it is not asserted here

- GIVEN a workflow definition for zaaktype "Omgevingsvergunning"
- WHEN the definition specifies three statuses: "Ontvangen", "In Behandeling", "Afgehandeld"
- AND each status contains ordered process steps (e.g. Step 1: Check completeness, Step 2: Technical review)
- AND transitions between statuses define allowed state changes (e.g. Ontvangen → In Behandeling after checklist)
- THEN the workflow SHALL be storable as an OR workflowTemplate object
- AND the workflow SHALL be retrievable via API with all steps and transitions intact

#### Scenario: Process step configuration includes checklist items and assignee role

@e2e exclude covered in part by tests/Unit/Service/Workflow/WorkflowStepConfigurationStoredTest.php::testAStepKeepsItsAssigneeRoleChecklistAndAutomaticActions (phpunit): a step is stored and read back with its assignee role, checklist and automatic actions; triggering the actions on a completed checklist and restricting execution to the role are not asserted here

- GIVEN a step "Determine Dispute Admissibility" in a bezwaar workflow
- WHEN the step is configured with:
  - assigneeRole: "BezwaarBeoordelaar" (roleType UUID)
  - checklist items: ["Assess timeliness", "Check procedural requirements", "Assign evaluator"]
  - automaticActions: [sendEmail with template "request-info"]
- THEN the step SHALL be stored with all attributes
- AND when a case handler completes the checklist, automaticActions SHALL be triggered
- AND the step SHALL only be executable by users in the "BezwaarBeoordelaar" role

#### Scenario: Status transition with multiple guards requires all to be satisfied

@e2e exclude covered by tests/Unit/Service/Transitions/GuardSnapshotDetailsTest.php::testSeveralGuardsAllMustHoldAndTheSnapshotNamesTheUnmetOnes (phpunit)

- GIVEN a transition from "In Behandeling" to "Besloten" 
- WHEN the transition is configured with guards:
  - Guard 1: checklist (all decision-review items must be checked)
  - Guard 2: requiredField (decision-details field must be populated)
  - Guard 3: requiredDocument (rechtsmiddelen-clausule document must be attached)
- THEN the transition SHALL be blocked if any guard is unmet
- AND when all guards are satisfied, the transition SHALL be available
- AND the system SHALL clearly indicate which guards are unmet if transition is attempted

---

### Requirement: Workflow Versioning

Workflow templates MUST support versioning. Each zaaktype MAY have multiple workflow versions. One version is marked "active" for new cases. Running cases preserve the workflow version bound at their creation time.

#### Scenario: New case uses active workflow version; running case preserves original version

- GIVEN zaaktype "Bouwtoezicht" with active workflowTemplate version 1 (created 2026-02-01)
- WHEN a new case "BT-2026-001" is created
- THEN the case SHALL be bound to workflowTemplate version 1
- WHEN a new workflowTemplate version 2 is created and marked active (2026-03-15)
- AND a new case "BT-2026-002" is created
- THEN "BT-2026-002" SHALL be bound to version 2
- AND "BT-2026-001" SHALL continue to use version 1
- AND status transitions in "BT-2026-001" SHALL enforce version 1's guards and actions

@e2e exclude covered by tests/Unit/Listener/CaseFlowPinListenerTest.php::testANewCaseIsPinnedToTheDefinitionItResolvesTo (a new case stores the workflowTemplate and workflowVersion of the definition that is active when it is created), tests/Unit/Listener/CaseFlowPinListenerTest.php::testAPinTheWriterGaveIsKept (a case that already carries a version is not re-pinned), tests/Unit/Service/WorkflowTemplateLoaderRegressionTest.php::testGetActiveTemplateUsesSearchObjectsWithSelfBlock (an unpinned case resolves to the case type's active template) and tests/Unit/Service/WorkflowTemplateLoaderVariantTest.php::testAPinnedCaseRunsItsOwnRouteAndNotTheDefault (a pinned case's transitions come from its own version, not the active one) (phpunit); a listener and a loader with no screen of their own

#### Scenario: Draft and active versions coexist; only active version used for new cases
@e2e exclude covered in part by tests/Unit/Service/CaseType/CaseTypeVersionChainTest.php::testTheCurrentVersionIsPublishedAndNotSuperseded and ::testTargetsAreThePublishedVersionsButItsOwn (phpunit): a draft beside a published version is never the current one and is never a version a case can move to, and the published version stays current until another one supersedes it; transitions on a running case and the publish step are not asserted here

- GIVEN a workflow with version 1 (active, created 2026-02-01) and version 2 (draft, created 2026-03-15)
- WHEN the admin views available workflows for a case type
- THEN only version 1 SHALL be usable for new cases
- WHEN a case handler opens case "BT-2026-001" (bound to version 1)
- THEN the system SHALL allow transitions using version 1's definition
- WHEN the admin publishes version 2 as the new active version
- THEN new cases created after publication SHALL use version 2
- AND "BT-2026-001" SHALL continue using version 1 (no impact on running case)

#### Scenario: Workflow with validFrom/validUntil dates respects temporal validity
@e2e exclude covered in part by tests/Unit/Service/CaseTypeLifecycleStateTest.php::testAVersionTakesNewCasesOnlyInsideItsWindow (phpunit): a version takes new cases from its validFrom to its validUntil day and not before or after, and the version before it takes them until the next one starts; that version 1 reverts to active after version 2 expires is not built, a closed version keeps its validUntil

- GIVEN a workflow version 2 with validFrom: 2026-04-01, validUntil: 2026-06-30
- WHEN the current date is 2026-03-15 (before validFrom)
- THEN version 1 SHALL remain active for new cases
- WHEN the current date advances to 2026-04-01
- THEN version 2 SHALL automatically become active
- WHEN the current date reaches 2026-07-01 (after validUntil)
- THEN version 2 SHALL expire and version 1 SHALL revert to active (if no newer version exists)

---

### Requirement: Pre-Condition Gating on Status Transitions

A status transition MAY be guarded by pre-conditions. The system MUST evaluate all guards before allowing the transition. If any guard is unmet, the transition SHALL be blocked and the system SHALL report which conditions are unmet.

#### Scenario: Transition blocked until all checklist items are completed

@e2e exclude covered by tests/Unit/Service/Transitions/ChecklistGuardTest.php::testTheRefusalNamesTheUntickedItemAndOpensOnceItIsTicked (phpunit)

- GIVEN a case in status "In Behandeling" with a transition "Complete Review → Advice Preparation"
- WHEN the transition has a guard: checklist (items: "technical-review", "public-consultation-summary", "impact-assessment")
- AND the checklist items are tracked as complete/incomplete on the case
- WHEN a case handler attempts the transition with only 2 of 3 items checked
- THEN the transition SHALL be blocked
- AND the system SHALL display: "1 checklist item not ticked: 'impact-assessment'"
- WHEN the case handler completes the third item
- THEN the transition SHALL become available

#### Scenario: Required field guard blocks transition until field is populated

@e2e exclude covered by tests/Unit/Service/Transitions/RequiredFieldGuardTest.php::testTheRefusalNamesTheFieldAndOpensOnceItIsSet (phpunit)

- GIVEN a case with a custom field "applicant-address-verified" (boolean)
- WHEN a transition "Submit Application → Under Review" requires this field to be set
- AND the field is currently empty
- THEN the transition SHALL be blocked with message: "Required field missing: applicant-address-verified"
- WHEN the field is set (a value of `false` or `0` counts as set)
- THEN the transition SHALL become available

#### Scenario: Required document guard enforces document attachment

@e2e exclude covered by tests/Unit/Service/Transitions/RequiredDocumentGuardTest.php::testTheRefusalNamesTheDocumentAndOpensOnceItIsAttached (phpunit)

- GIVEN a case in status "Received" with a transition "Register Intake → Technical Review"
- WHEN the transition requires document type "Situated Plan" (situatietekening) to be attached
- AND no document of that type is attached to the case
- THEN the transition SHALL be blocked
- AND the system SHALL display: "Required document missing: Situated Plan"
- WHEN a "Situated Plan" document is uploaded to the case
- THEN the transition SHALL become available

#### Scenario: Role guard restricts transition to specific role(s)
@e2e exclude covered by tests/Unit/Service/Transitions/RoleGuardTest.php::testFailsSilentlyOnRoleMismatch and ::testPassesOnDirectRoleAssignment (phpunit)

- GIVEN a transition "Decide on Objection → Send Decision" in a bezwaar workflow
- WHEN the transition is guarded by: allowedRoles: ["Decision Maker", "Delegated Authority"]
- AND user "Jan" has role "Technical Reviewer"
- AND user "Piet" has role "Decision Maker"
- WHEN "Jan" attempts the transition
- THEN the guard SHALL fail silently, so the transition is not offered to Jan at all, and its details SHALL name the allowed roles
- WHEN "Piet" attempts the transition
- THEN the transition SHALL be available and executable, and the guard SHALL name the role that matched

---

### Requirement: Automatic Actions on Status Transitions

A status transition MAY trigger automatic actions. The system MUST execute configured actions immediately upon successful status change. Supported action types: sendEmail, createTask, createSubCase, webhook, setField, notify.

#### Scenario: Email action sends configured message to zaakklant

- GIVEN a transition "Decision Made → Notify Applicant" with automaticAction: sendEmail
- WHEN the action is configured with:
  - template: "decision-letter" (email template)
  - recipient: "zaakklant-email" (from case)
  - subject: "Your application decision"
- AND a case handler completes the transition
- THEN the system SHALL:
  1. Render email template with case context
  2. Send email to zaakklant's registered email address
  3. Log the email send in case activity
- AND the email body SHALL include case-specific data (case ID, decision date, etc)

#### Scenario: Task creation action adds new task to case
@e2e exclude covered by tests/Unit/Service/Transitions/CreateTaskHandlerTest.php::testCreatesTaskWithCaseLinkAndAssigneeOnSuccess and tests/Unit/Service/Transitions/CreateTaskHandlerDeclarationTest.php::testAFullDeclarationLandsOnTheTask and ::testALeadTimeWithoutACalendarGivesNoDueDate (phpunit)

- GIVEN a transition "In Treatment → Advice Needed" with automaticAction: createTask
- WHEN the action specifies:
  - title: "Prepare Advisory Report"
  - assignee: "alice" (a user, or a template resolved against the case)
  - declaration: `leadTimeDays: 5`, `candidateGroups` and `candidateUsers`
- AND a case handler executes the transition
- THEN the system SHALL:
  1. Create a new task linked to the case
  2. Assign the task to the resolved assignee
  3. Set the task status to "available", the task schema's initial state
  4. Set the task dueDate to the lead time in working days from now, and write no dueDate when no calendar can answer
  5. Carry the declared candidate groups and users onto the task

#### Scenario: Sub-case creation action generates child case
@e2e exclude covered by tests/Unit/Service/Transitions/CreateSubCaseHandlerTest.php::testLinksSubCaseToParentViaHoofdzaak and ::testWritesTheHandoffSourceOntoTheSubCase (phpunit)

- GIVEN a transition "Processing → Request Information" with automaticAction: createSubCase
- WHEN the action specifies:
  - caseType: the sub-zaaktype "Information Request"
  - title: "Onderzoek BAG"
- AND a case handler executes the transition
- THEN the system SHALL:
  1. Create a new case of the action's case type with the action's title
  2. Link it as a deelzaak to the parent case through `hoofdzaak`

#### Scenario: Webhook action posts transition event to external system
@e2e exclude covered in part by tests/Unit/Service/Transitions/SideEffectDispatcherTest.php::testARetiredWebhookRunsAsASourceCall (the declared webhook POSTs the case and the transition to the URL's endpoint with the declared headers, as integriq's source call) and ::testAFailedActionDoesNotAbortTheRest (a failing action does not stop the others) (phpunit); the payloadTemplate, the Bearer authentication and the call log have no test, and the declaration the scenario names is a retired one (see webhook-steps-through-integriq)

- GIVEN a transition "Final Decision → Notify Registry" with automaticAction: webhook
- WHEN the action specifies:
  - url: "https://ketenregister.example.nl/api/cases/update"
  - method: "POST"
  - payloadTemplate: "{ caseId, status, decision }"
  - authentication: "Bearer {API_KEY_SECRET}"
- AND a case handler executes the transition
- THEN the system SHALL:
  1. Render payloadTemplate with case context
  2. POST to the webhook URL with authentication header
  3. Log the webhook call (URL, timestamp, HTTP status)
  4. If webhook fails (non-2xx), log error and optionally notify admin
- AND the transition SHALL NOT be rolled back if webhook fails (fire-and-forget semantics)

#### Scenario: Set field action updates case property on transition

- GIVEN a transition "In Treatment → Complete → Decision Made" with automaticAction: setField
- WHEN the action specifies:
  - targetField: "completed-date"
  - value: "today" (or a formula)
- AND a case handler executes the transition
- THEN the system SHALL:
  1. Evaluate the value expression (can be: "today", "now", formula, static value)
  2. Update case.completed-date to the evaluated value
  3. Record field update in activity log with "system-triggered" attribution

#### Scenario: Notify action sends in-app/dashboard notification to user group

- GIVEN a transition "Advice Received → Review Advice → Decide" with automaticAction: notify
- WHEN the action specifies:
  - notificationType: "dashboard"
  - audience: "roleType:DT-Voorzitter" (specific role)
  - title: "New Advice Ready for Review"
  - message: "Advice received for case {caseId}. See details."
- AND a case handler executes the transition
- THEN the system SHALL:
  1. Create a notification object
  2. Deliver to all users with role "DT-Voorzitter"
  3. Display in user dashboard / notification center
  4. Mark as unread until user dismisses

---

### Requirement: Workflow Inheritance (Enterprise Tier)

Workflows MAY inherit from a parent workflow. When a child workflow declares a `parentWorkflow`, the engine SHALL merge all parent steps and transitions into the child, and the child MAY override specific steps. This enables zaaktype hierarchies (e.g. generic Bezwaar → VTH-specific Bezwaar).

#### Scenario: Child workflow inherits parent steps and transitions

- GIVEN a parent workflow "Generic Bezwaar" with steps: Register, Schedule Hearing, Prepare Advice, Make Decision
- WHEN a child workflow "VTH Bezwaar" sets parentWorkflow: "Generic Bezwaar"
- AND the child workflow specifies only two custom steps: "Prepare VTH-specific Report", "Legal Review"
- THEN the child workflow SHALL:
  1. Include all parent steps from "Generic Bezwaar"
  2. Add the two custom steps from "VTH Bezwaar"
  3. Preserve parent transitions unless explicitly overridden
- AND when a case of VTH Bezwaar type is created, it SHALL execute the merged workflow

#### Scenario: Child workflow can override parent step configuration

- GIVEN the parent "Generic Bezwaar" step "Schedule Hearing" has a default dueDate of +30 days
- WHEN the child "VTH Bezwaar" workflow overrides this step with dueDate: +14 days
- THEN cases of type "VTH Bezwaar" SHALL use the 14-day deadline
- AND cases of type "Generic Bezwaar" SHALL continue using 30-day deadline

---

### Requirement: Workflow Execution Model

When a case transitions between statuses, the system MUST:
1. Load the case's bound workflowTemplate + version
2. Evaluate all guards on the transition
3. If all guards pass, perform the status change
4. Execute all automaticActions in order
5. Record the status change in case.statusHistory with transition metadata

#### Scenario: Case status transition follows workflow definition steps

- GIVEN a case "OM-2026-0042" of type "Omgevingsvergunning" bound to workflowTemplate version 3
- WHEN the case is in status "Ontvangen"
- AND a case handler attempts to transition to "In Behandeling"
- THEN the system SHALL:
  1. Load case.workflowTemplate and case.workflowVersion
  2. Find the transition definition in the workflow
  3. Evaluate all guards (checklist, required fields, documents, roles)
  4. If all pass: perform the transition
  5. Execute automaticActions (in order)
  6. Update case.status to "In Behandeling"
  7. Append entry to case.statusHistory: { fromStatus, toStatus, timestamp, transitionId, actor }
- AND subsequent calls SHALL reflect the new status
- AND activity log SHALL record the transition with actor and timestamp

---

### Requirement: Workflow Export and Import

Workflow definitions SHALL be exportable to a portable JSON format and importable to the same or different environment. Export/import MUST preserve all workflow semantics (steps, transitions, guards, actions, versioning metadata).

#### Scenario: Workflow exports to JSON; imports with full fidelity
@e2e exclude covered in part by tests/vitest/workflowStoreTransitionsAndEditing.spec.js::'exports the template with type ids replaced by names' and ::'imports as a new draft with fresh ids and type names mapped back to ids' (the export carries title, version, steps, transitions with roles and positions and a manifest of the types it names; the import creates a new draft with fresh ids and the names mapped back to the target's ids) (vitest); the guards, automatic actions, validFrom/validUntil and parentWorkflow are not asserted in the export

- GIVEN a workflow "Omgevingsvergunning - Versie 2" with 4 statuses, 12 steps, 8 transitions
- WHEN an admin exports the workflow as JSON
- THEN the export SHALL include:
  - Workflow metadata (title, version, validFrom/Until, parentWorkflow)
  - All steps with checklist items, assignee roles, automatic actions
  - All transitions with guards (checklist, requiredField, requiredDocument, roleGuard)
  - Automatic actions with full config (email templates, task titles, webhook URLs)
  - Canvas layout (nodePositions)
- WHEN the exported JSON is imported to a different environment
- THEN a new workflowTemplate SHALL be created with identical configuration
- AND all references to caseType and roleType UUIDs SHALL be mapped to the target environment
- AND the imported workflow SHALL be functional immediately (no additional setup required)

#### Scenario: Workflow import handles missing references gracefully
@e2e exclude covered in part by tests/vitest/workflowStoreTransitionsAndEditing.spec.js::'refuses an import that names types this case type does not have', ::'reports a missing document type too (dossiq#5835)' and ::'creates the missing types on the case type, statuses after the existing ones (dossiq#5835)' (a missing type is reported by name and nothing is saved until the missing types are created; it is never ignored silently) (vitest); suggesting similar role types and the pending-review marker are not built

- GIVEN an export file referencing roleType UUID "abc-123" (which does not exist in target environment)
- WHEN the import is attempted
- THEN the system SHALL:
  1. Report: "Reference error: roleType 'abc-123' not found in target environment"
  2. Suggest alternative roleTypes with similar names
  3. EITHER abort import and require user to resolve, OR
  4. Import with unresolved reference marked as "pending-review"
- AND the import SHALL NOT silently ignore missing references

---

### Requirement: API Contract

The workflow engine SHALL provide REST endpoints for the workflow lifecycle (clone to a draft, publish, deprecate, read the active definition) and for executing a case transition. CRUD on `workflowTemplate` objects is served by OpenRegister (`/api/objects/<register>/<schema>`), not by these routes.

#### Scenario: GET /api/workflow-definitions/active/{caseTypeId} returns the active definition of a case type
@e2e exclude covered by WorkflowDefinitionControllerLifecycleTest::testActiveAnswersTheDefinitionOrNotFound (phpunit)

@e2e exclude covered by tests/Unit/Service/Workflow/WorkflowDefinitionServiceReadsTest.php::testTheActiveDefinitionIsThePublishedActiveVersion (the active definition is the published, active version of the case type, never a draft or a retired one) and tests/Unit/Controller/WorkflowDefinitionControllerLifecycleTest.php::testActiveAnswersTheDefinitionOrNotFound (200 with the definition, 404 when none) (phpunit); the route is served as GET /api/workflow-definitions/active/{caseTypeId}

- GIVEN a case type with an active workflow definition
- WHEN an admin calls `GET /api/workflow-definitions/active/{caseTypeId}` (`workflowDefinition#active`)
- THEN HTTP 200 returns `{ success: true, definition }` with the definition that is published and active
- AND HTTP 404 returns `{ success: false, error: "No active workflow definition" }` when the case type has none

#### Scenario: POST /api/workflow-definitions/{id}/clone creates a new draft version
@e2e exclude covered by WorkflowDefinitionControllerLifecycleTest::testCloneReturnsTheNewDefinition and testCloneThatFailedIsABadRequest (phpunit)

@e2e exclude covered in part by tests/Unit/Service/Workflow/WorkflowDefinitionServiceReadsTest.php::testANewDraftTakesTheNextVersionAndIsNeitherActiveNorPublished (a new draft takes the next version of its case type and is neither active nor published) (phpunit); the route and its HTTP status are not asserted here

- GIVEN an existing workflow definition
- WHEN an admin calls `POST /api/workflow-definitions/{id}/clone` (`workflowDefinition#cloneDefinition`)
- THEN a new draft is created from it, on the same case type and route, with the next version number, `isDraft = true` and `isActive = false`
- AND HTTP 200 returns `{ success: true, definition }` with the new draft
- AND HTTP 400 returns `{ success: false, error: "Could not clone workflow definition" }` when the draft cannot be made

#### Scenario: POST /api/workflow-definitions/{id}/publish publishes a draft
@e2e exclude covered by WorkflowDefinitionPublishTest::testEveryPublishOutcome (phpunit)

- GIVEN a draft workflow definition
- WHEN an admin calls `POST /api/workflow-definitions/{id}/publish` (`workflowDefinition#publish`)
- THEN the draft becomes published and active (`isActive = true`, `isDraft = false`) and the previously active definition of its route is deprecated
- AND HTTP 200 returns `{ success: true, definition }`
- AND a refusal answers `{ success: false, error }`: 422 when a task declaration or a step configuration is not valid, 400 (`Could not publish workflow definition`) otherwise

#### Scenario: POST /api/case/{caseId}/transition executes a workflow transition
@e2e exclude covered by StatusTransitionControllerExecuteTest::testTheEngineGetsTheTransitionCommentAndResult and testAFailedGuardIsAConflict (phpunit)

- GIVEN a case with available transitions
- WHEN a signed-in user calls `POST /api/case/{caseId}/transition` (`statusTransition#execute`) with body `{ transitionId, comment?, resultTypeId? }`
- THEN the engine executes the guarded transition and HTTP 200 returns its result
- AND HTTP 400 is returned when `transitionId` is missing, HTTP 401 when nobody is signed in
- AND HTTP 409 returns `{ error: "transition-guard-failed", code, failedGuards, message }` when a guard is not met, and the case does not move

---

### Requirement: No Developer Involvement

Workflow definitions are user-configurable through a visual editor. Functional administrators SHALL be able to create, edit, publish, and export workflows WITHOUT writing code or involving developers.

#### Scenario: Admin creates new workflow entirely through UI

- GIVEN an admin in the workflow editor
- WHEN they:
  1. Drag status nodes onto the canvas
  2. Connect with transition arrows
  3. Configure steps (checklist items, assignee role)
  4. Configure transition guards (drag-drop selection from UI)
  5. Configure automatic actions (email template, task config, etc)
  6. Click "Publish"
- THEN a complete, functional workflow SHALL be created and deployed
- AND no code deployment, git commit, or developer intervention is required
- AND the workflow is immediately usable for new cases

### Requirement: You start an allowed flow from the case (REQ-WDE-01)

You start an allowed sub-process for the case from its page. A case type SHALL
list the flows a handler may start in `startableFlows`. The Actions menu of
`CaseDetail` SHALL offer Start, listing those flows by title. Running one
SHALL post the case as the flow's subject, and the run SHALL appear in the
case's flow runs.

**Feature tier**: V1

#### Scenario: The Start list follows the case type
@e2e tests/e2e/case-actions-menu.spec.ts

- **GIVEN** a case type whose `startableFlows` names the flow Create sub-case
- **AND** a case of that type
- **WHEN** the handler opens Start on the case page
- **THEN** the list SHALL show Create sub-case
- **AND** SHALL NOT show flows the type does not list

#### Scenario: A run appears on the case
@e2e exclude running a flow needs an ADOPTED, published and enabled flow, and a fresh install deliberately has none: OpenRegister stores a shipped flow ownerless and disabled, and adoption is an administrator's separate act, so arranging one would make this a test of the adoption path instead

- **GIVEN** the same case
- **WHEN** the handler runs Create sub-case
- **THEN** the Flow runs widget SHALL list one new run with this case as subject

#### Scenario: A type without startable flows hides Start
@e2e tests/e2e/case-actions-menu.spec.ts

- **GIVEN** a case type with an empty `startableFlows`
- **WHEN** the handler opens the Actions menu on a case of that type
- **THEN** Start SHALL NOT be offered

### Requirement: You plan a follow-up case (REQ-WDE-02)

You plan a follow-up case for a later date. It appears when it is due. The
Actions menu and the Related cases tab of `CaseDetail` SHALL offer Plan
follow-up, asking for a case type, a date and a title. Confirming SHALL write
one scheduled flow that creates the case on that date, related to this one,
running as the person who planned it. Until it fires, the Related cases tab
SHALL show the planned case with its date.

**Feature tier**: V1

#### Scenario: A planned case shows on the tab
@e2e tests/e2e/case-actions-menu.spec.ts

- **GIVEN** an open case
- **WHEN** the handler plans a follow-up of type Controle for a date next month
- **THEN** the Related cases tab SHALL show a planned row with that type and date
- **AND** no case of type Controle SHALL exist yet

#### Scenario: The follow-up is created when due

- **GIVEN** a planned follow-up whose date has arrived
- **WHEN** OpenRegister runs the scheduled flow
- **THEN** a case of the planned type SHALL exist with this case under related cases
- **AND** the planned row SHALL be gone from the Related cases tab

#### Scenario: A follow-up dated in the past is refused
@e2e exclude API refusal with no screen state of its own; asserted by phpunit:CaseFlowActionsTest::testAFollowUpDatedBeforeTodayIsRefused and testAFollowUpDatedTodayIsAllowed

- **GIVEN** an open case
- **WHEN** the handler plans a follow-up dated before today
- **THEN** `POST /api/case/{id}/plan` SHALL answer 400 with code `date_in_past`
- **AND** no scheduled flow SHALL be written
- **AND** a follow-up dated today SHALL still be accepted

#### Scenario: A follow-up of an unknown case type is refused
@e2e exclude API refusal with no screen state of its own (the dialog offers existing case types only); asserted by phpunit:PlannedFollowUpDocumentEdgesTest::testAPlannedCaseTypeMustExist

- **GIVEN** an open case
- **WHEN** the handler plans a follow-up whose case type id names no case type
- **THEN** `POST /api/case/{id}/plan` SHALL answer 400 with code `invalid_case_type`
- **AND** no scheduled flow SHALL be written

### Requirement: A planned follow-up can repeat (REQ-WDE-PS-1)

You plan a follow-up once and it comes back on schedule. The plan-follow-up
form SHALL offer a recurrence of none, monthly, quarterly, half-yearly or
yearly, and an end as a date or a count. The planned follow-up document SHALL
express the recurrence as the scheduled flow's cron fields and SHALL keep
`runAs` on every occurrence. A document with recurrence none SHALL behave as
today.

#### Scenario: A yearly inspection is planned once
@e2e tests/e2e/planned-case-series.spec.ts

- **GIVEN** an open case of a type that allows a follow-up
- **WHEN** you plan a follow-up with recurrence yearly and an end after 3 occurrences
- **THEN** one scheduled flow SHALL exist for the case with yearly cron fields
- **AND** the Related tab SHALL show the series with its next occurrence

#### Scenario: A single follow-up is unchanged
@e2e tests/e2e/planned-case-series.spec.ts

- **GIVEN** an open case
- **WHEN** you plan a follow-up with recurrence none
- **THEN** the flow SHALL carry the planned date as before
- **AND** the sweep SHALL switch it off after it fires

### Requirement: The sweep stops a series when it is spent (REQ-WDE-PS-2)

The sweep SHALL keep a recurring series armed until its end date has passed
or its count of occurrences is reached, and SHALL then switch the flow off
with the reason recorded on the flow.

#### Scenario: The third occurrence is the last
@e2e exclude covered by tests/Unit/Service/Flow/PlannedFollowUpSweepTest.php::testTheThirdOccurrenceEndsACountOfThree (phpunit)

- **GIVEN** a series with a count of 3 and two occurrences created
- **WHEN** the third occurrence fires and the sweep runs
- **THEN** the flow SHALL be switched off with reason "series complete"

### Requirement: Occurrences are findable as a series (REQ-WDE-PS-3)

Every case an occurrence creates SHALL carry `handoffSource` naming the
series flow, and the Related tab SHALL list those cases under the series.

#### Scenario: Two occurrences show under one series
@e2e tests/e2e/planned-case-series.spec.ts

- **GIVEN** a series that has created two cases
- **WHEN** you open the Related tab of the source case
- **THEN** both cases SHALL be listed under the series row
- **AND** Stop series SHALL be offered on that row

---
status: done
retrofit_extensions:
  - REQ-001
  - REQ-002
  - REQ-003
  - REQ-004
  - REQ-005
---

## Purpose


## Requirements

### Requirement: Automatic Action Framework

The system SHALL support configurable automatic actions that execute when a status transition occurs or a step is completed. Actions are defined as part of the workflow template and executed by the frontend or delegated to n8n webhooks.

**Feature tier**: V1

Action types:
- `sendEmail`: Send a templated email to a case participant
- `createTask`: Create a new task for a specified role
- `createSubCase`: Create a deelzaak of a specified type
- `webhook`: Call an n8n webhook URL with case data
- `setField`: Set a case property to a computed value
- `notify`: Create a Nextcloud notification for a user or role

#### Scenario: Configure email action on transition

- **WHEN** an administrator configures transition "Afhandelen" with action `sendEmail`
- **THEN** the configuration panel SHALL allow setting: recipient (role or specific field), email template, subject template
- **AND** templates SHALL support variable substitution: `{{case.title}}`, `{{case.handler}}`, `{{transition.label}}`

#### Scenario: Email action executes on transition
@e2e exclude covered by tests/Unit/Service/Transitions/SendTemplateMessageHandlerTest.php::testTheMessageGoesToTheRole (phpunit)

- **WHEN** transition "Afhandelen" is executed on case "ZK-2024-001"
- **AND** the transition has a `sendEmail` action configured for the "zaakklant" role
- **THEN** the system SHALL send the templated email to the email address of the user with role "zaakklant" on the case

#### Scenario: Task creation action on step completion
@e2e exclude covered in part by tests/Unit/Service/Transitions/CreateTaskHandlerTest.php::testCreatesTaskWithCaseLinkAndAssigneeOnSuccess and ::testATemplatedAssigneeIsResolvedAgainstTheCase (phpunit): a `createTask` action creates a task with the configured title, linked to the case and assigned to the configured assignee, in the task schema's initial state. Not asserted: the description, and that the step's completion is what triggers the action

- **WHEN** step "Toets ontvankelijkheid" is completed
- **AND** the step has a `createTask` action configured for role "Vakspecialist"
- **THEN** the system SHALL create a new task with the configured title and description, assigned to role "Vakspecialist"

#### Scenario: Webhook action delegates to n8n
@e2e exclude depends on an external system (tax authority, rate feed, gateway or portal) the browser rig cannot run

- **WHEN** a transition has a `webhook` action configured with URL `https://n8n.example.com/webhook/abc123`
- **AND** the transition is executed
- **THEN** the system SHALL POST the case data (id, title, status, transition details) to the webhook URL
- **AND** the webhook response SHALL be logged but SHALL NOT block the transition

### Requirement: Action Execution Error Handling

The system SHALL handle action execution failures gracefully without rolling back the transition.

**Feature tier**: V1

#### Scenario: Email action fails
@e2e exclude covered in part by tests/Unit/Service/StatusTransitionServiceFailedActionsTest.php::testAFailingEmailActionLeavesTheMoveStandingAndIsLogged (phpunit): a failing `sendEmail` leaves the move recorded, answers `partial` naming the action and logs a warning. Not built: the handler warning notification "Automatische e-mail kon niet worden verzonden" and the case audit-trail entry

- **WHEN** a `sendEmail` action fails (SMTP error, invalid recipient)
- **THEN** the status transition SHALL still complete successfully
- **AND** the error SHALL be logged in the case audit trail
- **AND** a warning notification SHALL be created for the case handler: "Automatische e-mail kon niet worden verzonden"

#### Scenario: Webhook action times out
@e2e exclude depends on an external system (tax authority, rate feed, gateway or portal) the browser rig cannot run

- **WHEN** a `webhook` action does not respond within 10 seconds
- **THEN** the action SHALL be marked as failed in the audit trail
- **AND** the transition SHALL still complete successfully

#### Scenario: The History tab lists what failed on the case (board DqZaakHistorie, dossiq#5378)

- **GIVEN** a case with a flow run that ended `failed` or `dead_letter`
- **WHEN** the handler opens the case's History tab
- **THEN** its last card "Failed automatic actions" SHALL list each such run with the rule, the time and the reason its run log gives, marked as a line the requester does not see
- **AND** a failed run SHALL offer Try again, which queues a fresh run through OpenRegister's `POST /api/flow-runs/{uuid}/retry` and leaves the failed run as it was
- **AND** an `acknowledgementDuty` with status `unmet` SHALL show as an open Awb 4:3a duty
- **AND** a case where nothing failed SHALL say so

<!-- BEGIN retrofit-2026-05-24-automatic-actions -->

### REQ-001: Action handlers SHALL implement a common contract

Every automatic-action handler SHALL implement `OCA\Dossiq\Service\Actions\ActionHandlerInterface`, exposing a `type(): string` discriminator (matching the `actionConfig.type` value in the workflow definition) and a `handle(array $actionConfig, array $case, array $transitionContext): ActionResult` method. The handler SHALL be stateless across invocations: all per-invocation state is passed via the three method arguments. It SHALL return a `ActionResult` value object containing success flag, output payload, and optional error message via `toArray()`.

#### Scenario: Handler routed by type
@e2e exclude a PHP service call with no screen of its own
- **GIVEN** a workflow defines an action with `type: "sendEmail"`
- **WHEN** the action runner asks `ActionRegistry::get('sendEmail')` for a handler
- **THEN** an instance of `SendEmailHandler` SHALL be returned, whose `type()` SHALL equal `'sendEmail'`

### REQ-002: ActionRegistry SHALL provide handler lookup and listing for admin UI

`OCA\Dossiq\Service\Actions\ActionRegistry` SHALL accept all 7 built-in handler implementations via constructor injection, expose a `get(string $type): ActionHandlerInterface` lookup that throws when no handler matches the discriminator, and expose a `list()` method returning the available handler types for the admin Automatic-Actions settings page (`/settings/automatic-actions`). The registry SHALL be read-only: the handler set is fixed at boot.

#### Scenario: Unknown action type
@e2e exclude a PHP service call with no screen of its own
- **WHEN** `ActionRegistry::get('unknown-type')` is called
- **THEN** the registry SHALL throw with an error identifying the missing handler type

### REQ-003: Notification-family handlers SHALL deliver outbound messages

`SendEmailHandler` (type `sendEmail`), `CallWebhookHandler` (type `callWebhook`) and `NotifyRoleHandler` (type `notifyRole`) SHALL each accept their respective `actionConfig` shape and dispatch an outbound message: email via `CaseEmailService::sendEmail()`, HTTP POST to a configured URL, or in-product notification to all users currently assigned to a role on the case. Failures SHALL be logged with full context and returned as a static failure `ActionResult` rather than thrown: the transition SHALL still complete.

`CaseEmailService` is the app's only outbound mail path. It owns the `IMailer` message, the from-address, the recipient policy and the record of the send on the case, so an action that sends mail any other way sends it without any of those.

This requirement named `NotificatieService::sendEmail()` until 2026-09-09. That method has never existed: `NotificatieService` is a webhook and subscription dispatcher, and `git log --all -S` finds no commit that added or removed a `sendEmail` on it. Three handlers were written against the name anyway, and each shipped a call that could not resolve. A requirement is a target, so a requirement that names a method nobody wrote is how a handler comes to be written against nothing.

#### Scenario: Webhook timeout does not fail the transition
@e2e exclude depends on an external system (tax authority, rate feed, gateway or portal) the browser rig cannot run
- **GIVEN** a `callWebhook` action whose target URL does not respond within the configured timeout
- **WHEN** `CallWebhookHandler::handle(...)` runs
- **THEN** the returned `ActionResult` SHALL have `success: false` and the transition SHALL continue to its next action

#### Scenario: Email is handed to the mail service
@e2e exclude a PHP service call with no screen of its own
- **GIVEN** a `sendEmail` action on a case that resolves a recipient
- **WHEN** `SendEmailHandler::handle(...)` runs outside dry-run
- **THEN** `CaseEmailService::sendEmail()` SHALL be called with the case id, the recipient and the rendered subject and body
- **AND** an `ActionResult` SHALL report `succeeded: true` ONLY when that call returned

#### Scenario: Notify all users in role
@e2e exclude a PHP service call with no screen of its own
- **GIVEN** a case with role `behandelaar` resolving to two users
- **WHEN** `NotifyRoleHandler::handle({type: 'notifyRole', roleSlug: 'behandelaar', messageTemplate: '...'}, $case, $ctx)` runs
- **THEN** both users SHALL receive an in-product notification through Nextcloud's notification manager

#### Scenario: A dispatched subject is a subject the notifier renders
@e2e exclude a PHP service call with no screen of its own
- **GIVEN** a handler that dispatches a notification under subject key `K`
- **WHEN** Nextcloud asks `OCA\Dossiq\Notification\Notifier::prepare()` to render it
- **THEN** `K` SHALL be listed in `Notifier::KNOWN_SUBJECTS` and SHALL have its own wording
- **AND** an unlisted `K` SHALL be refused with `UnknownNotificationException` and dropped before the recipient sees it, so a dispatch alone is NOT a delivery

### REQ-004: Content-family handlers SHALL render templates against the case

`CreateDocumentHandler` (type `createDocument`) and `MergeTemplateHandler` (type `mergeTemplate`) SHALL render template content against the case payload using the shared `HandlesTemplates` trait. `CreateDocumentHandler` SHALL file the rendered content in the case dossier through `CaseDocumentsService::uploadDocument()`, which writes an `informatieobject` and the `zaakinformatieobject` that links it to the case: the two writes an interactive upload makes, so a generated document lands on the Documents tab beside the files people dropped there. `MergeTemplateHandler` SHALL return the rendered content as the `ActionResult.output` payload so a subsequent action can consume it.

`templateSlug` carries the template BODY on both handlers. It is passed straight to the renderer, and a document template register does not exist. A `createDocument` action SHALL also carry a `documentType`, because the dossier schema requires an `informatieobjecttype` and guessing one for a letter that goes out under the council's name is worse than refusing.

#### Scenario: Create a document from a template
@e2e exclude a PHP service call with no screen of its own
- **WHEN** `CreateDocumentHandler::handle({type: 'createDocument', templateSlug: '<body>', outputName: 'besluit.md', documentType: '<type>'}, $case, $ctx)` runs
- **THEN** the rendered file SHALL be filed on the case and the returned `ActionResult.output` SHALL contain the new document's id

#### Scenario: A template with an unresolvable placeholder files nothing
@e2e exclude covered by tests/Unit/Service/CaseDocumentGenerationServiceTest.php::testAHoleInTheLetterRefusesBeforeAnythingIsAsked (phpunit): the refusal is `missing_template_field:<path>` and neither the document request nor the filing happens
- **GIVEN** a `createDocument` action whose template names a case field the case does not hold
- **WHEN** the handler runs outside dry-run
- **THEN** it SHALL refuse with `missing_template_field:<path>` BEFORE the first write, and the dossier SHALL be unchanged

### REQ-005: The reminder action SHALL NOT be offered

Dossiq SHALL NOT register a `scheduleReminder` action handler or flow node. The former handler queued a background job class that never existed, so no reminder ever fired. A stored `automaticAction` of that type SHALL be kept as data, reported by the upgrade repair step, and skipped by the flow migration.

#### Scenario: A stored reminder action is reported, not run
@e2e exclude a repair step or migration run at install/upgrade, no screen
- **GIVEN** a stored `automaticAction` whose `type` is `scheduleReminder`
- **WHEN** the upgrade repair step runs
- **THEN** it SHALL log a warning naming the action
- **AND** the stored object SHALL be unchanged

#### Scenario: A stored flow step of the retired node is removed and named
@e2e exclude a repair step or migration run at install/upgrade, no screen
- **GIVEN** a stored flow owned by dossiq with a `dossiq.action.scheduleReminder` step
- **WHEN** the upgrade repair step runs
- **THEN** the step and its edges SHALL be removed from the flow
- **AND** a warning SHALL name the flow and the step

Notes
- `lib/Service/Transitions/SendEmailHandler.php` (separate file) is a parallel implementation for the status-transition-engine framework and is NOT part of this cluster.

<!-- END retrofit-2026-05-24-automatic-actions -->

### Requirement: A transition writes an object in a register

A transition's `automaticActions` SHALL accept the action type `writeObject`, whose config is OpenRegister's
object-write config (`register`, `schema`, `operation`, `match`, `fields` and its other keys). The action SHALL run
OpenRegister's `openregister.object-write` node on the case, with the case's answers available as `answers.<name>`,
as the user who made the move. An answer stored as JSON list or map text SHALL be available as that list or map.

#### Scenario: Finishing a registration upserts the organisation
@e2e exclude covered in part by tests/Unit/Service/Transitions/WriteObjectHandlerTest.php::testTheNodeGetsTheAnswersByNameAndRunsAsTheActor (phpunit): the transition's `writeObject` config reaches the write node without its `type` and with its `upsert` operation, the case's answers addressable by name and the actor as the run identity. Creating or updating the matching object is the register write node's work in OpenRegister, not asserted here

- **GIVEN** a case type whose transition "Inschrijven" declares `{"type": "writeObject", "register": "dossiq", "schema": "kvkCompany", "operation": "upsert", "match": {"kvkNumber": "{{answers.kvkNummer}}"}, "fields": {"kvkNumber": "{{answers.kvkNummer}}", "tradeName": "{{answers.handelsnaam}}"}}`
- **AND** a case whose answers are kvkNummer `99000123` and handelsnaam `Bakkerij De Gouden Korst`
- **WHEN** the clerk moves the case through "Inschrijven"
- **THEN** the kvkCompany object with kvkNumber `99000123` SHALL exist with tradeName `Bakkerij De Gouden Korst`
- **AND** it SHALL be created when none matched, and updated when one did

#### Scenario: Answers are addressed by name
@e2e exclude covered by tests/Unit/Service/Transitions/WriteObjectHandlerTest.php::testTheNodeGetsTheAnswersByNameAndRunsAsTheActor (phpunit)

- **WHEN** the case's `properties` list holds `{"name": "handelsnamen", "value": ["A", "B"]}`
- **THEN** `{{answers.handelsnamen}}` SHALL resolve to the list `["A", "B"]`

#### Scenario: A multi-value answer stored as JSON text is a list
@e2e exclude covered by tests/Unit/Service/Transitions/WriteObjectHandlerTest.php::testAMultiValueAnswerStoredAsJsonTextIsAList (phpunit)

- **GIVEN** the edit form stored the trade names as `{"name": "handelsnamen", "value": "[\"Bakkerij De Gouden Korst\",\"De Gouden Korst Banket\"]"}`
- **WHEN** the transition's `writeObject` action runs
- **THEN** `{{answers.handelsnamen}}` SHALL resolve to the list `["Bakkerij De Gouden Korst", "De Gouden Korst Banket"]`

#### Scenario: Other text stays text
@e2e exclude covered by tests/Unit/Service/Transitions/WriteObjectHandlerTest.php::testScalarTextIsNotDecoded and tests/Unit/Service/Transitions/WriteObjectHandlerTest.php::testAMultiValueAnswerStoredAsJsonTextIsAList (phpunit)

- **WHEN** an answer's value is `12`, `true`, `"x"` or `[let op] geen JSON`
- **THEN** `{{answers.<name>}}` SHALL resolve to that text unchanged

#### Scenario: The write runs as the actor
@e2e exclude covered by tests/Unit/Service/Transitions/WriteObjectHandlerTest.php::testTheNodeGetsTheAnswersByNameAndRunsAsTheActor (phpunit)

- **WHEN** user `sanne` makes the move
- **THEN** the object-write node SHALL run with `runAs` `sanne`

#### Scenario: A failed write does not undo the move
@e2e exclude covered by tests/Unit/Service/Transitions/WriteObjectHandlerTest.php::testARefusedWriteIsAFailedResult and tests/Unit/Service/StatusTransitionExecuteGoldenTest.php::testGoldenExecute (phpunit)

- **WHEN** the object-write node refuses (for example the match resolves to two objects)
- **THEN** the action row SHALL be `ok: false` with the node's message
- **AND** the status move and the other actions SHALL stand

#### Scenario: Without OpenRegister
@e2e exclude covered by tests/Unit/Service/Transitions/WriteObjectHandlerTest.php::testWithoutOpenRegisterItFailsByName (phpunit)

- **WHEN** OpenRegister's node catalogue is not available
- **THEN** the action SHALL fail with `write_object_needs_openregister`

### Requirement: A transition can generate a document from a template and open a related case (REQ-CRS-03)

A transition or step SHALL be able to carry an action that generates a document from a named template and files it on the case, and an action that creates a related case of a named case type linked to this one. Both SHALL run when the transition runs, without a handler starting them.

Rows: `3.9` (dossiq matrix).

#### Scenario: A transition files a letter and opens a follow-up case
- **GIVEN** a transition configured to generate the acknowledgement letter and to open a related enforcement case
- **WHEN** a handler moves a case through that transition
- **THEN** the letter is in the case documents and a new enforcement case links back to the case

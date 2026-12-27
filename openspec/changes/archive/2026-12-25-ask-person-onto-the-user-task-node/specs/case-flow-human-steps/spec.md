## ADDED Requirements

### Requirement: A case flow asks a person through the engine's user-task node

Shipped case flows SHALL ask a person through `openregister.user-task`, with a
typed assignee, and dossiq SHALL NOT register `dossiq.askPerson`. A repair
step SHALL rewrite every stored `dossiq.askPerson` node it can map, and SHALL
report every node it cannot map as retired, leaving that node untouched.

#### Scenario: A shipped flow names no dossiq ask

- **GIVEN** the register and example sets dossiq ships
- **WHEN** their flows are read
- **THEN** no node has type `dossiq.askPerson`, and every ask is an `openregister.user-task` node with a typed assignee

#### Scenario: The case handler is declared, not implied

- **GIVEN** a shipped ask whose assignee is the case's own assignee
- **WHEN** a case without an assignee reaches it
- **THEN** the step resolves through its declared `routingFallback`, and when that names nobody too the step refuses rather than creating an unassigned task

#### Scenario: A withdrawn ask still fails the step

- **GIVEN** a shipped ask whose task is cancelled before anyone answers it
- **WHEN** the run re-enters the step
- **THEN** the step fails naming the task as withdrawn (`failOnWithdraw: true`), and the case does not move past the question

#### Scenario: A stored ask that cannot be mapped is reported, not dropped

- **GIVEN** a stored flow whose `dossiq.askPerson` assignee names neither a group, a role nor a template the migration knows
- **WHEN** the repair step runs
- **THEN** that node is left as it was and the step's report names the flow and the node

## MODIFIED Requirements

### Requirement: An ask may ask for fields, and the engine resolves them

An `openregister.user-task` step in a case flow SHALL accept an optional form
declaration as the six flat keys `TaskFormReader::fromConfig()` reads
(`formKind` `fields` with `formSchema` and `formFields` or `formAction`, or
`formKind` `external` with `formId`). A nested `form` block SHALL NOT be used:
it resolves to no form. dossiq SHALL NOT copy the declaration onto the task;
the engine SHALL resolve it from the run's pinned flow version, so a later
publish changes no open task. A step without form keys SHALL ask with no
fields.

**Feature tier**: MVP

#### Scenario: A declared field reaches the person who has to answer it
@e2e tests/e2e/ask-step-form.spec.ts

- **GIVEN** a flow whose ask step declares `formKind: "fields"` over the case schema with `verslag` required
- **WHEN** the assignee opens the task the run created
- **THEN** the task SHALL show the `verslag` field
- **AND** completing the task without filling it SHALL be refused naming that field

#### Scenario: A published edit leaves an open task alone

- **GIVEN** an open ask task raised by version 3 of its flow, whose step declared one field
- **WHEN** an author adds a second field to that step and publishes version 4
- **THEN** the open task SHALL still present version 3's single field

#### Scenario: A step with no form is unchanged
@e2e tests/e2e/ask-step-form.spec.ts

- **GIVEN** a flow whose ask step declares no form key
- **WHEN** the assignee opens the task
- **THEN** the task SHALL show the question and no fields
- **AND** completing it SHALL be accepted with no payload

### Requirement: A form the performer could not fill is refused while it is being saved

The `openregister.user-task` node's configuration check SHALL refuse a `form` declaration that
cannot render, and the refusal SHALL name the schema, the field and the
reason. It SHALL refuse:

- a `formKind` that is neither `fields` nor `external`;
- a `fields` declaration naming no schema, or an empty field list;
- a form key orphaned from any `formKind`, which is the shape an author lands
  in by copying the transition path's nested block;
- a field that is not a property of the named schema;
- a field the schema marks read only, or marks invisible;
- an `external` declaration naming no form.

The refusals SHALL be OpenRegister's own. dossiq SHALL NOT paraphrase
them: an author who reads one wording here and another in
openregister can search for neither.

The refusal SHALL reach the author at save time. A declaration that only
fails when the task opens lands on the performer, who can neither fill the
field nor skip it, and who is not the person who can fix it.

**Feature tier**: MVP

#### Scenario: A field the schema does not have is refused at save
@e2e tests/e2e/ask-step-form.spec.ts

- **GIVEN** an author editing an ask step that declares the field `verslagje` over the case schema
- **WHEN** they save the flow
- **THEN** the save SHALL be refused
- **AND** the message SHALL name the case schema, the field `verslagje` and the reason

#### Scenario: A read-only field is refused at save
@e2e tests/e2e/ask-step-form.spec.ts

- **GIVEN** an author declaring the generated field `identifier` on an ask step
- **WHEN** they save the flow
- **THEN** the save SHALL be refused naming the field and the fact that nobody can write it

## REMOVED Requirements

### Requirement: An ask advances on its task, not on a signal

**Reason**: the behaviour belonged to `dossiq.askPerson`, which is retired.
A case flow asks a person through `openregister.user-task`, which creates one
task, re-reads it on every pass and fails a withdrawn task when the step opts
in with `failOnWithdraw`.

**Migration**: OpenRegister's `flow-user-task-node` and
`flow-heartbeat-recovery` specs now hold these rules. Shipped case asks
declare `failOnWithdraw: true`; stored flows are rewritten by the repair step.

### Requirement: The task decides the answer and the wake decorates it

**Reason**: the answer bag was written by `dossiq.askPerson`, which is
retired. The user-task node writes its own outcome bag under `outcomeKey`.

**Migration**: shipped asks set `outcomeKey` to the old `signalKey` (default
`answer`), so downstream conditions read the same field (design D2, D4).

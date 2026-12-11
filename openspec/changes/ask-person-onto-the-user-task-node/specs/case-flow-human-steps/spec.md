## ADDED Requirements

### Requirement: A case flow asks a person through the engine's user-task node

Shipped case flows SHALL ask a person through `openregister.user-task`, with a
typed assignee, and SHALL NOT declare `dossiq.askPerson`. A stored flow that
still carries `dossiq.askPerson` SHALL be rewritten by a repair step, which
SHALL report every node it cannot map and SHALL leave that node untouched.
For one release `dossiq.askPerson` SHALL keep running and SHALL log a
deprecation warning naming the flow and the node.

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

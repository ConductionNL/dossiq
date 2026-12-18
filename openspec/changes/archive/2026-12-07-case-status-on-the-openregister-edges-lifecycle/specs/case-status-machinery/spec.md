## MODIFIED Requirements

### Requirement: one write path for case status

`case.status` MUST change only through OpenRegister's lifecycle engine, which
reads the case's routes from its workflow template. No dossiq class may perform
a status move of its own; the administrator's free-form move is the one
exception, and only while ADR-005 names it.

#### Scenario: no second entry point to the transition engine

- GIVEN the tree after this change
- WHEN `lib/` is scanned for the retired classes
- THEN `WorkflowEngineService`, `StatusTransitionService` and `CaseActionProvider` do not exist as files
- AND the scanner test fails naming any file that brings one back

`@e2e exclude` structural backend assertion; pinned by
LocalStatusMachineryTest.

## ADDED Requirements

### Requirement: a case moves only along its own template's routes (REQ-CSE-01)

The `case` schema's `x-openregister-lifecycle` MUST declare `edges` over
`workflowTemplate`: the case's pinned template when it names one, otherwise the
one active template of its case type and route. A status write that is not an
edge out of the current status MUST be refused by OpenRegister, and a case that
resolves to no template or to two MUST NOT move.

#### Scenario: a listed edge moves the case

- GIVEN a case in status Ontvangen whose template lists an edge Ontvangen to In behandeling
- WHEN a handler allowed by that edge performs it
- THEN the case is In behandeling
- AND one case status record names the handler and the edge

#### Scenario: an off-route write is refused

- GIVEN a case in status Ontvangen whose template has no edge to Afgehandeld
- WHEN a client writes status Afgehandeld on the case
- THEN OpenRegister refuses the write with `lifecycle-invalid-transition`
- AND the case stays Ontvangen

#### Scenario: a case on an older template version keeps its routes

- GIVEN a case pinned to version 3 of its template while version 4 is active
- WHEN the available moves are read
- THEN they are version 3's edges out of the current status

### Requirement: a refused or withheld move keeps its reason (REQ-CSE-02)

`CaseEdgeGuard` MUST run the checks dossiq ran before a move, in the same order
(roles and routing rule, `requiresSettled`, `notPerformedBy`, typed guards,
capacity), and MUST answer the first refusal with the reason a handler read
before this change.

#### Scenario: an unsettled dependency withholds the move with its reason

- GIVEN an edge that requires the obligation "Zienswijze" to be settled
- AND the obligation is open
- WHEN the case page lists the moves
- THEN the edge is shown withheld with the reason the template declares
- AND performing it anyway is refused with that reason

#### Scenario: a move after a failing automatic action reports it

- GIVEN an edge whose automatic action sendEmail fails
- WHEN the handler performs the edge
- THEN the case moves
- AND the response names the action that did not run (REQ-STE-14)

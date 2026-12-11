## ADDED Requirements

### Requirement: REQ-FNO-006 A decision a flow raises about a case names the body its case type declares

A case type MAY declare a `governanceBody`: the decidiq governance body under
which the decisions a flow raises about its cases are decided. Every save of a
case SHALL carry its case type's `governanceBody` on the case, and SHALL clear
it when the case type declares none; nobody sets it by hand. decidiq's
`decidiq.request-decision` step, when the step itself names no body, decides
under the body the case carries. A case type that declares none keeps decidiq's
fail-closed refusal, which names the missing body (decision 30 Nov 2026,
option a).

#### Scenario: A flow-raised decision can be decided under the declared body
@e2e tests/e2e/case-flow-live-journeys.spec.ts

- **GIVEN** the flow's case type declares an operations-domain governance body
- **AND** a case of that type walks the shipped `Case behandeling` flow
- **WHEN** the flow raises a decision about the case in decidiq
- **THEN** the decision SHALL name that governance body
- **AND** concluding it SHALL move the run on to the next step

#### Scenario: The case follows its type
@e2e exclude CaseGovernanceBodyListenerTest covers the stamp on every save.

- **GIVEN** a case carries the governance body of its case type
- **WHEN** the case is saved under a case type that declares none
- **THEN** the case SHALL carry no governance body

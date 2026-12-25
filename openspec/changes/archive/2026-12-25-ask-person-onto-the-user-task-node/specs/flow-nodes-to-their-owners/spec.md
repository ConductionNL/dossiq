## MODIFIED Requirements

### Requirement: REQ-FNO-001 dossiq offers flow steps only for what no other app owns

dossiq SHALL NOT contribute flow nodes for sending mail, sending
notifications, writing object fields, evaluating decision tables, generating
documents, raising decisions or calling webhooks. It SHALL contribute
`dossiq.setStatus`, `dossiq.createTask`, `dossiq.createSubCase`,
`dossiq.ensureCommittee` and `dossiq.besluitvormingPublish`, among its other
case steps. Asking a person is OpenRegister's `openregister.user-task`, so
dossiq SHALL NOT register `dossiq.askPerson`.

#### Scenario: The catalogue carries no copy of another app's step
@e2e exclude The node catalogue is backend registration; DossiqFlowNodeListenerTest asserts it against the real listener.

- **WHEN** OpenRegister collects the flow node catalogue
- **THEN** dossiq SHALL register its case steps
- **AND** none of `dossiq.sendEmail`, `dossiq.webhook`, `dossiq.notify`, `dossiq.setField`, `dossiq.evaluateDecision`, `dossiq.requestDecision`, `dossiq.askPerson` or any `dossiq.action.*` type SHALL be registered

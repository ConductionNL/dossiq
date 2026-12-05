## ADDED Requirements

### Requirement: An advice request runs as an OpenRegister task (REQ-ADV-TASK-01)

When the `advice_store` setting is `task`, asking for advice, opening a consultation and referring an objection SHALL each create one OpenRegister task of kind `advice` on the case, with the advisor as assignee or candidate group, the deadline as due date and the question as description. While the setting is `schema` (the default), the existing schemas SHALL stay the store.

#### Scenario: Asking for advice creates a task

- **GIVEN** `advice_store` is `task`
- **WHEN** a handler asks "Welstand" for advice on a case with deadline 20 November
- **THEN** one task of kind `advice` SHALL exist on the case, assigned to Welstand, due 20 November
- **AND** the case's advice card SHALL show it as Open

#### Scenario: An external advisor is not notified as a user

- **GIVEN** `advice_store` is `task`
- **WHEN** a handler asks the Veiligheidsregio for advice
- **THEN** the task SHALL have performer type `external` and nobody SHALL be notified as its assignee

#### Scenario: The old store is one setting away

- **GIVEN** advice requests created while `advice_store` was `task`
- **WHEN** the setting is changed back to `schema`
- **THEN** the case's advice card SHALL show the requests from the schema rows written alongside

### Requirement: The objection's Awb record stays on dossiq (REQ-ADV-TASK-02)

A committee referral SHALL keep its bezwaar, committee, panel, signature evidence, hearing report, conclusion, recommendation and dissenting opinions on the dossiq `bacAdviceRequest` record, which SHALL reference the advice task that carries its deadline, advice text and documents.

#### Scenario: Referral links its task

- **GIVEN** `advice_store` is `task`
- **WHEN** a bezwaar is referred to its committee
- **THEN** the `bacAdviceRequest` SHALL hold the committee and panel and reference one advice task due twelve weeks after the referral

### Requirement: The overdue-advice marker reads the advice the case holds (REQ-ADV-TASK-03)

The `advice-request-overdue` attention condition SHALL read the advice requests from the store advice requests are written to, so that a case with an advice request past its deadline shows the marker.

#### Scenario: Overdue advice marks the case

- **GIVEN** a case with an advice request whose deadline has passed and which has not been received
- **WHEN** the case's attention markers are evaluated
- **THEN** the `advice-request-overdue` marker SHALL be on

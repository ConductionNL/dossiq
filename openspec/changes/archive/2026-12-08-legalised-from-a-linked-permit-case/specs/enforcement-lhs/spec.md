# Delta: enforcement-lhs

## ADDED Requirements

### Requirement: The violation says whether it is legalised

On an enforcement advice, the card "The violation" SHALL say whether the violation is legalised. Nobody types it: it SHALL be derived from the cases linked to the enforcement case. A linked case counts as an application when its case type `legalisesViolations`. While that case has no result the answer SHALL be "No, an application is pending"; closed with a result whose result type `grantsRequest` it SHALL be "Yes, the permit was granted"; closed with any other result "No, the application was refused". With no such linked case it SHALL be "No, no application filed". When several applications are linked, legalised SHALL win over pending, and pending over refused. The card SHALL name the application by its case number, linked to the case. The answer comes from `GET /api/lhs/recommendations/{id}/violation`, which SHALL answer only a reader of the advice's case (404 otherwise).

#### Scenario: No application filed
@e2e exclude derived server-side; pinned by tests/Unit/Service/Enforcement/CaseLegalisationTest.php, a browser run needs an example set with a linked permit case

- **GIVEN** an enforcement case with no linked case of a type that legalises violations
- **WHEN** the handler opens its advice
- **THEN** "The violation" SHALL read "Legalised: No, no application filed"

#### Scenario: A permit application is pending
@e2e exclude derived server-side; pinned by tests/Unit/Service/Enforcement/CaseLegalisationTest.php

- **GIVEN** the enforcement case is linked to an open case of a type that legalises violations, number 2026-0042
- **WHEN** the handler opens its advice
- **THEN** "The violation" SHALL read "Legalised: No, an application is pending" and "Application: 2026-0042", linked to that case

#### Scenario: The permit was granted
@e2e exclude derived server-side; pinned by tests/Unit/Service/Enforcement/CaseLegalisationTest.php

- **GIVEN** that application closed with a result whose result type grants the request
- **WHEN** the handler opens the advice
- **THEN** "The violation" SHALL read "Legalised: Yes, the permit was granted"

#### Scenario: A reader of another case learns nothing
@e2e exclude access answer pinned by tests/Unit/Controller/ViolationFactsControllerTest.php

- **GIVEN** a user who may not read the enforcement case
- **WHEN** they ask `GET /api/lhs/recommendations/{id}/violation`
- **THEN** the answer SHALL be 404

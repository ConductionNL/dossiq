## MODIFIED Requirements

### Requirement: A case type declares a first-response term, and the overrun is stored (REQ-TCF-01)

A case type SHALL be able to declare a first-response term as an ordinary
term definition. The outcome SHALL be recorded on the case whether it was met
or missed, and a miss SHALL store the size of the overrun in the term's own
counting mode. A flag alone SHALL NOT stand in for the size.

#### Scenario: A missed first response stores how late it was
@e2e tests/e2e/term-configuration-beyond-the-case-type.spec.ts

- **GIVEN** a case type with a first-response term of three working days
- **WHEN** the first response is sent on the sixth working day
- **THEN** the case SHALL record the term as missed
- **AND** the overrun SHALL be stored as three working days

#### Scenario: A met first response is recorded too
@e2e tests/e2e/term-configuration-beyond-the-case-type.spec.ts

- **GIVEN** the same case type
- **WHEN** the first response is sent on the second working day
- **THEN** the case SHALL record the term as met with no overrun

#### Scenario: The complaint acknowledgement keeps its dates
@e2e exclude the acknowledgement term is the case type's declaration, read on the case (REQ-CMP-CT-10); asserted in tests/vitest/complaintSideColumnBoard.spec.js. ComplaintService and its private constant retired (complaints-are-a-case-type 3.2)

- **GIVEN** a case of the `klacht-behandeling` case type
- **WHEN** its acknowledgement term is read
- **THEN** it SHALL be the case type's declared `acknowledgementTerm`, materialised on the case

#### Scenario: The overrun is reportable
@e2e exclude asserted in tests/Unit/Service/Term/FirstResponseOutcomeTest.php::testTheOverrunIsReportedFromTheStoredNumbers

- **GIVEN** eleven missed first responses across a quarter
- **WHEN** the overrun is reported per case type
- **THEN** the count and the average overrun SHALL be returned from the stored numbers

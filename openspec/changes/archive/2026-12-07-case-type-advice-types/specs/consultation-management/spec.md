## ADDED Requirements

### Requirement: A case type lists its advice types and places the mandatory ones (REQ-CN-CT-01)

A case type SHALL hold the advice types its cases know (`caseType.adviceTypes`): for each, a name, whether it is mandatory, a default advisor from the advisory body registry and a default term. When a case of the type is received (created as anything but a draft, or a draft sent), the system SHALL place one mandatory consultation for each mandatory advice type that the case does not carry yet. The consultation goes to the default advisor and is due after the default term, or after the instance's default advice term when the type names none. Placing SHALL run off the request, so that a failure to place does not stop the case being received, and running it twice SHALL NOT place a second request of the same type. An optional advice type SHALL place nothing.

#### Scenario: a mandatory advice is placed on receipt

- **GIVEN** case type Omgevingsvergunning with advice types Brandveiligheid (mandatory, Brandweer, 4 weeks) and Welstandstoets (optional)
- **WHEN** a case of the type is received on 7 December 2026
- **THEN** the case carries one mandatory consultation Brandveiligheid for the Brandweer, due on 4 January 2027
- **AND** no Welstandstoets consultation

#### Scenario: placing twice places once

- **GIVEN** a received case that already carries a Brandveiligheid consultation
- **WHEN** the placing runs again
- **THEN** no second Brandveiligheid consultation is placed

#### Scenario: a draft is not received

- **GIVEN** a case of the type saved as a draft
- **WHEN** it is saved
- **THEN** no consultation is placed until the draft is sent

### Requirement: The case type page lists its advice types (REQ-CN-CT-02)

The Phases and tasks tab of the case type page SHALL show the case type's advice types as a table of advice type, mandatory or optional, default advisor and default term. An administrator SHALL be able to add, edit and remove an entry there, picking the advisor from the advisory body registry.

#### Scenario: the board's table

- **WHEN** an administrator opens Phases and tasks of the Omgevingsvergunning case type
- **THEN** "Adviezen bij dit zaaktype" reads Brandveiligheid · Verplicht · Brandweer · 4 weken
- **AND** "Adviestype toevoegen" adds an entry

# organisation-page Delta

## ADDED Requirements

### Requirement: The organisation page shows what the business register says

A dossiq organisation (`kvkCompany`) SHALL carry OpenRegister's `registered-organisation` profile, and its page SHALL
show its key facts, its establishments, its officers with role, authority and start date, and its beneficial owners
with the nature and size of their interest. The beneficial owners card SHALL show only while the reader receives them.

#### Scenario: Groenwerk Van Dijk B.V. shows its two directors

- **GIVEN** organisation 90733105 with officers Gerrit and Mila van Dijk, "Bestuurder", "Alleen/zelfstandig bevoegd"
- **WHEN** a registration employee opens it
- **THEN** the Officers table shows both, with their authority and the date they took office
- @e2e exclude {needs the kvk example set data; checked live after the cast lands}

#### Scenario: a reader without the right to beneficial owners sees no card

- **GIVEN** an organisation whose beneficial owners the reader's response does not carry
- **WHEN** the page opens
- **THEN** no beneficial owners card is shown
- @e2e exclude {visibleWhen on an absent field; property authorization is deployment configuration}

# organisation-page Specification

**OpenSpec changes**: [organisation-register-profile-adoption](../../changes/archive/2026-12-01-organisation-register-profile-adoption/) _(archived 2026-12-01)_

## Purpose

What dossiq's organisation page shows of the business register, over OpenRegister's `registered-organisation`
profile and nextcloud-vue's `cn:organisation-detail`.

## Requirements

### Requirement: The organisation page shows what the business register says

A dossiq organisation (`kvkCompany`) SHALL carry OpenRegister's `registered-organisation` profile, and its page SHALL
show its key facts, its establishments, its officers with role, authority and start date, and its beneficial owners
with the nature and size of their interest. The beneficial owners card SHALL show only while the reader receives them.

#### Scenario: Groenwerk Van Dijk B.V. shows its two directors

- **GIVEN** organisation 90733105 with officers Gerrit and Mila van Dijk, "Bestuurder", "Alleen/zelfstandig bevoegd"
- **WHEN** a registration employee opens it
- **THEN** the Officers table shows both, with their authority and the date they took office
- @e2e exclude covered by tests/vitest/organisationRegisterCards.spec.js::shows each officer with role, authority and the date they took office (vitest; the card and its columns are asserted, the live kvk example data is checked after the cast lands)

#### Scenario: a reader without the right to beneficial owners sees no card

- **GIVEN** an organisation whose beneficial owners the reader's response does not carry
- **WHEN** the page opens
- **THEN** no beneficial owners card is shown
- @e2e exclude covered by tests/vitest/organisationRegisterCards.spec.js::hides the card when the response does not carry the beneficial owners (vitest; property authorization itself is deployment configuration)

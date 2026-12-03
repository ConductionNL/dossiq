# case-page Delta: case-type-transition-actions

**Status**: proposed
**Scope**: dossiq
**OpenSpec changes**:

- [case-type-transition-actions](../../)

## ADDED Requirements

### Requirement: A case type declares its transition buttons

The caseType schema SHALL declare an optional `transitionActions` list of `{ id, label, to | transition, reason?, icon?, successMessage? }`. The case page SHALL read it through `transitionActionsFrom: "@context.caseType.transitionActions"`, so each entry becomes a header button of type `transition` that the case type's `headerActions` and `primaryAction` can name. A button SHALL move the case through OpenRegister's `/transition`, as a stage click does. It SHALL show only while its move is open from the case's status, and SHALL be disabled with the guard's sentence while a guard blocks it. A case type that declares none SHALL keep today's header.

#### Scenario: Confirming a registration

- **GIVEN** the case type Inschrijving eenmanszaak declares `confirm-registration` (to Ingeschreven) as its primary action
- **WHEN** a handler who claimed a case in Beoordeling with every guard met clicks "Inschrijving bevestigen"
- **THEN** the dialog asks for the result, and the case moves to Ingeschreven

#### Scenario: A required document is missing

- **WHEN** the Identiteitsbewijs document is missing
- **THEN** "Inschrijving bevestigen" is greyed out, with the guard's sentence

#### Scenario: Refusing asks for the ground

- **WHEN** the handler clicks "Weigeren (Hrb 5)"
- **THEN** a dialog asks for the ground (required) and the result, and the ground is the move's comment

#### Scenario: The editor offers the field

- **WHEN** an administrator opens a case type's Case page card
- **THEN** it lists `transitionActions` beside `tabs`, `sideCards`, `headerActions` and `primaryAction`

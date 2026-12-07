# case-type-header-actions delta

## ADDED Requirements

### Requirement: A case type's transition actions are edges of its active flow

Every `transitionActions` entry a shipped case type declares with a `to` SHALL be the target of
an edge in the one active workflow definition the case schema's `edges` block selects for that
case type on its default route. A shipped case type whose actions no edge reaches SHALL fail
the unit suite, because OpenRegister never offers such a move and the button never appears.

#### Scenario: A registration case in Beoordeling shows its three actions

- **GIVEN** the registration case type of a sole proprietorship with its shipped flow
- **AND** a case in the status Beoordeling, read by its handler
- **WHEN** the edges block selects the case type's flow
- **THEN** the status SHALL have exactly three outgoing edges
- **AND** their targets SHALL be those of Aanvulling vragen, Weigeren and Inschrijving bevestigen

#### Scenario: An action no edge reaches fails the suite

- **GIVEN** a shipped case type whose transition action moves to a status no edge of its flow reaches
- **WHEN** the unit suite runs
- **THEN** it SHALL fail and name the case type and the action

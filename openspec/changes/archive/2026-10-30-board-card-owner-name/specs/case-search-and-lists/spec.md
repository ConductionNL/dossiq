# case-search-and-lists Delta

**Status**: proposed
**Scope**: dossiq
**OpenSpec changes**:

- [board-card-owner-name](../../)

## ADDED Requirements

### Requirement: A board card's owner reads as the handler's name

The Cases board view SHALL draw a card's owner as the handler's display name and its initials.

#### Scenario: DqWorkBoard

- GIVEN a case assigned to pieter (Pieter Jansen)
- THEN its card shows the owner "PJ", titled "Pieter Jansen"

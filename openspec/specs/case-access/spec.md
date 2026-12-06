# case-access Specification

## Purpose
Dossiq asks OpenRegister who may read or act on a case; the case schema declares the answer and OpenRegister enforces it.

## Requirements

### Requirement: Dossiq asks OpenRegister whether a caller may read or change a case (REQ-CADG-001)

Dossiq SHALL decide whether a caller may read or change a case only by asking OpenRegister, which enforces the case
schema's `authorization` block, and SHALL NOT keep a guard of its own that answers the same question. An undecidable
question SHALL deny (`closed`).

#### Scenario: a handler opens a case of their team

- **GIVEN** a case of a case type whose rights matrix lets team Vergunningen read it
- **WHEN** a member of Vergunningen opens the case in dossiq
- **THEN** dossiq shows the case because OpenRegister's read answered it, with no dossiq check after the read

#### Scenario: OpenRegister cannot answer

- **GIVEN** OpenRegister is not reachable
- **WHEN** any caller asks dossiq for a case
- **THEN** the request is refused, never allowed

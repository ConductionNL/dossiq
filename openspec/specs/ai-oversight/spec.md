---
status: done
status-note: Synced 2026-11-29 from the archived changes assistant-card-board and ai-activity-rows-and-download; both read live on 2026-11-29 (tasks 1.2).
---
# ai-oversight Specification

## Purpose

What the case's AI oversight tab shows: the assistant in a card that says what it sees, and hermiq's records about the case, downloadable only by the AI oversight role. Hermiq answers both; dossiq places them.

## Requirements

### Requirement: The case assistant stands in a card that says what it sees

On the AI oversight tab the side column SHALL show the assistant in a card titled Assistant, with the assistant's name as a pill, a line saying it sees only what the reader sees on the case, and an input asking about the case.

#### Scenario: a handler opens the AI oversight tab
@e2e exclude covered by tests/vitest/assistantCardBoard.spec.js::names the assistant, says what it sees and asks + reads as the board in Dutch (vitest)

- **GIVEN** hermiq is installed and answers
- **WHEN** a handler opens the AI oversight tab of a case
- **THEN** the side column SHALL show "Assistent" with a "Hermiq" pill
- **AND** the line "De assistent ziet alleen wat u op deze zaak ziet. Is Hermiq er niet, dan staat dit paneel uit."
- **AND** an input "Vraag iets over deze zaak" with a "Vragen" button

### Requirement: The AI oversight card offers its records for download to the oversight role

The AI oversight tab SHALL list hermiq's records about the case and SHALL offer their download only to members of the ai-oversight group, with a line saying so. It SHALL offer no Add.

#### Scenario: an oversight member on the AI oversight tab
@e2e exclude covered by tests/vitest/aiActivityRowsAndDownload.spec.js::reads the records about this case from hermiq + downloads the records for the AI oversight role only (vitest)

- **GIVEN** a member of ai-oversight who may open the case
- **WHEN** they open the AI oversight tab
- **THEN** the card SHALL list the assistant's suggestions on this case
- **AND** offer Downloaden, with the line "Downloaden mag alleen wie de rol AI-toezicht heeft."

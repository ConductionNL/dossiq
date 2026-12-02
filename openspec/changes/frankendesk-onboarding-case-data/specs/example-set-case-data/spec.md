# Example set case data

## ADDED Requirements

### Requirement: The La Frankendesk onboarding case carries its people, documents, checklist and note
The frankendesk example set SHALL seed case 2026-0412 with the people, documents, intake checklist and note that
board DqCase draws, through the installer's generic object, task and note rows.

#### Scenario: Inês opens the onboarding case of Stadt Freiburg
- GIVEN the frankendesk example set is installed
- WHEN Inês opens case 2026-0412
- THEN the people read Mathilde Lefèvre as Aanvrager, Inês Carvalho as Behandelaar and Jonas Weber as Techniek
- AND the files list the four documents of the board
- AND the Intake task shows six checklist points, four of them done
- AND the notes show her note on the Keycloak coupling, left yesterday at 16:40

# example-set-case-data Specification

## Purpose
What dossiq does for example set case data. The requirements were first written by the change `frankendesk-case-list-rows` (archived 2026-12-26 under `openspec/changes/archive/2026-12-26-frankendesk-case-list-rows/`) and cover: Dossiq ships the generic case types for managing a shared workplace, and the La Frankendesk example set seeds the cases board DqCases lists. The change `frankendesk-onboarding-case-data` (archived 2026-12-26 under `openspec/changes/archive/2026-12-26-frankendesk-onboarding-case-data/`) added the people, documents, checklist and note of the onboarding case.

## Requirements

### Requirement: Dossiq ships generic case types for managing a shared workplace
Dossiq SHALL ship an on-request package `werkplek-beheer` with the case types SLA-wijziging, Gedeelde werkplek,
Toegangsaudit, Uitbreiding licenties and Beëindiging werkplek, each starting at its first status, ending at a final
status with role closed, and showing step progress.

#### Scenario: an administrator installs the package
- GIVEN Dossiq is enabled
- WHEN an administrator runs `occ dossiq:package:install werkplek-beheer`
- THEN the five case types exist with their statuses, roles and results
- AND installing it again changes nothing

### Requirement: The La Frankendesk case list holds the cases board DqCases draws
The frankendesk example set SHALL seed the cases of board DqCases and case 2026-0420 of board PqOrganisation, with
offset dates, so that Inês Carvalho has five open cases, one due today and one waiting on the organisation.

#### Scenario: Inês opens Mijn zaken
- GIVEN the packages organisatie-onboarding and werkplek-beheer and the frankendesk example set are installed
- WHEN Inês opens My cases
- THEN the list shows 2026-0398, 2026-0412, 2026-0405, 2026-0377 and 2026-0401 as open
- AND 2026-0398 is due today
- AND 2026-0405 is under the tab Wacht op organisatie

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

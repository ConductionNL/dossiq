# Example set case data

## ADDED Requirements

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

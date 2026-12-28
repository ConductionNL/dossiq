# cases-on-team-pages Specification

## Purpose
A case shows on the Nextcloud team page of the team that handles it, through OpenRegister's team resource provider.

## Requirements

### Requirement: The case schema opts onto team pages with its handling team (REQ-COTP-001)

The `case` schema SHALL declare `x-openregister-team-resources` with `teamProperty: assignedGroup`, the property
that already names the team handling the case. Dossiq SHALL NOT register a team resource provider of its own, and
SHALL NOT opt any other schema onto team pages.

#### Scenario: a team's page lists its cases
@e2e exclude a Nextcloud team page drawn by OpenRegister's team resource provider; dossiq's part is the declaration, covered by tests/Unit/Settings/CaseTeamResourcesDeclarationTest.php::testCaseDeclaresAssignedGroupAsItsTeam (the case schema names assignedGroup as its team) (phpunit)

- **GIVEN** a case whose `assignedGroup` names team Vergunningen
- **WHEN** a member of Vergunningen opens that team's page
- **THEN** OpenRegister's provider lists the case with its name, icon and link, to readers who may read it

#### Scenario: other dossiq records stay off
@e2e exclude a declaration read, no screen of dossiq's; covered by tests/Unit/Settings/CaseTeamResourcesDeclarationTest.php::testOnlyCasesOptIn (no schema but case declares x-openregister-team-resources) (phpunit)

- **GIVEN** a task, a decision or a case type
- **WHEN** a team page is opened
- **THEN** none of them is listed

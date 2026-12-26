## ADDED Requirements

### Requirement: Conduction's issues run as a case type (REQ-CTP-ISSUE-01)

The package `conduction-issues` SHALL ship one case type `conduction-issue` with the statuses Nieuw, Refinement, Opgepakt, In behandeling, In review, Te deployen, Opgelost and Gesloten, and the fields type, prioriteit, component, klant, melder, behandelaar, sprint and externeSleutel. It SHALL contain no issue-specific code.

#### Scenario: An issue follows the Jira-like flow

@e2e exclude covered by tests/Unit/Settings/ConductionIssuesPackageTest.php::testAnApprovedReviewResolvesAndAResolvedIssueClosesOrReopens (phpunit)

- **GIVEN** an issue in status In review
- **WHEN** the reviewer approves it
- **THEN** the case SHALL move to Opgelost, and from there to Gesloten or back to In behandeling

#### Scenario: A refined issue and a fix waiting for deployment

@e2e exclude covered by tests/Unit/Settings/ConductionIssuesPackageTest.php::testARefinedIssueAndAFixWaitingForDeployment (phpunit)

- **GIVEN** an issue in Nieuw that needs working out before anyone can pick it up
- **WHEN** a handler refines it
- **THEN** the case SHALL move to Refinement, and from there to Opgepakt, In behandeling or Gesloten
- **AND** a fix approved in In review MAY move to Te deployen first, and from there to Opgelost, or back to In behandeling

#### Scenario: A former Jira key is searchable

@e2e exclude checked by hand on a dev instance with the package and the example set installed (dossiq#10358, 25 Dec 2026: `_search=WOO-589` finds the issue); that the example set writes `externeSleutel` is asserted by tests/Unit/Settings/ConductionIssuesPackageTest.php::testExampleSetUsesDeclaredFields (phpunit)

- **GIVEN** an issue with externeSleutel WOO-589
- **WHEN** a user searches for WOO-589
- **THEN** the issue SHALL be found

### Requirement: Jira issue types with their own workflow get their own case type (REQ-CTP-ISSUE-05)

The package `conduction-issues` SHALL also ship the case types `conduction-epic` (Epic), `conduction-beheermelding` (Beheermelding), `conduction-partnerbesluit` (Partnerbesluit) and `conduction-iso-registratie` (ISO-registratie), each with its own statuses, exactly one final status, its own flow and an `externeSleutel` field, because the Jira issue types they replace run a workflow of their own. The Issue case type SHALL declare `acceptatiecriteria`, `schatting` and `tshirt`. A Jira global transition (from any status) SHALL be written as one explicit move per source status, never as a wildcard. It SHALL contain no case-type-specific code.

#### Scenario: A service request waits on the client

@e2e exclude covered by tests/Unit/Settings/ConductionIssuesPackageTest.php::testAServiceRequestWaitsOnTheClientAndTheClientApproves (phpunit)

- GIVEN the package is installed
- WHEN a Beheermelding moves from Te deployen with "Naar klant"
- THEN its status is Wacht op klant
- AND "Klant akkoord" moves it to Opgelost

#### Scenario: A partner decision is recorded

@e2e exclude covered by tests/Unit/Settings/ConductionIssuesPackageTest.php::testARejectedPartnerDecisionIsAfgewezenAndClosesAsGesloten (phpunit)

- GIVEN a Partnerbesluit in Besluit
- WHEN the partners reject it
- THEN its status is Afgewezen and "Sluiten" moves it to the final status Gesloten

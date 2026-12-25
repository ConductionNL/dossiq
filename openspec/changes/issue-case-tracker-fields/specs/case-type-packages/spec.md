## ADDED Requirements

### Requirement: The Issue case type carries the issue-tracker fields (REQ-CTP-ISSUE-02)

The package `conduction-issues` SHALL declare on case type `conduction-issue` the fields repository, issueNummer, issueUrl, trackerStatus (open or gesloten), labels, toegewezen and mijlpaal, so an issue-tracker sync can keep a case and its issue together. It SHALL contain no sync-specific code.

#### Scenario: A synced issue's details are on the case
@e2e exclude package configuration with no screen of its own; covered by PHPUnit ConductionIssuesPackageTest, and the case page by the Playwright run of integriq's issue-tracker-sync
- **GIVEN** the package installed and an issue-tracker sync that links issue 42 of `example-org/example-repo`
- **WHEN** the sync creates the case
- **THEN** the case SHALL carry repository `example-org/example-repo`, issueNummer 42, the issue URL and trackerStatus open

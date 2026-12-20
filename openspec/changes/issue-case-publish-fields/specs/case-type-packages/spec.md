## ADDED Requirements

### Requirement: The Issue case type carries the publish fields (REQ-CTP-ISSUE-03)

The package `conduction-issues` SHALL declare on case type `conduction-issue` the fields publishTarget (`<owner>/<repo>`, `private:<repo>` or `archive`), publicatieStatus (nog-niet, klaar, review-nodig or gepubliceerd), publicatieVoorstel (the redacted proposal) and publicatieGoedgekeurd (the reviewer's approval), so integriq can publish a reviewed case as a new issue. It SHALL contain no publish-specific code.

#### Scenario: A case is marked for publication
@e2e exclude package configuration with no screen of its own; covered by PHPUnit ConductionIssuesPackageTest, and the publish flow by integriq's case-publish-to-github tests
- **GIVEN** the package installed
- **WHEN** a case worker sets publishTarget `example-org/example-repo` and publicatieStatus `klaar`
- **THEN** the case SHALL carry both values, and integriq's publisher SHALL read it as ready to publish

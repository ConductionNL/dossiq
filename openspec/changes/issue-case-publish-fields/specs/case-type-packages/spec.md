## ADDED Requirements

### Requirement: The Issue case type carries the publish fields (REQ-CTP-ISSUE-03)

The package `conduction-issues` SHALL declare on case type `conduction-issue` the fields publishTarget (`<owner>/<repo>`, `private:<repo>` or `archive`), publicatieStatus (nog-niet, klaar, review-nodig or gepubliceerd), publicatieVoorstel (the redacted proposal) and publicatieGoedgekeurd (the reviewer's approval), so integriq can publish a reviewed case as a new issue. It SHALL contain no publish-specific code.

#### Scenario: A case is marked for publication
@e2e exclude package configuration with no screen of its own; covered by PHPUnit ConductionIssuesPackageTest, and the publish flow by integriq's case-publish-to-github tests
- **GIVEN** the package installed
- **WHEN** a case worker sets publishTarget `example-org/example-repo` and publicatieStatus `klaar`
- **THEN** the case SHALL carry both values, and integriq's publisher SHALL read it as ready to publish

### Requirement: The Cases index publishes a selection to GitHub through integriq (REQ-CTP-ISSUE-04)

The Cases index SHALL offer a bulk action "Publish to GitHub" (under More) that sends the selected case ids to integriq's admin-only `POST /apps/integriq/api/issue-tracker/publish` in batches of at most 100, and SHALL show integriq's per-case outcome counts (published, needs review, skipped) above the list. dossiq SHALL decide nothing about a case's readiness, target or content: integriq answers that per case, so a selection that mixes ready and unready cases is safe. A refused call SHALL stop the run and say why (not an administrator, no integriq, request budget paused, unreachable); batches sent before the refusal stay counted.

#### Scenario: A mixed selection is published
@e2e exclude needs integriq's publish endpoint (ConductionNL/integriq#4934) on the instance; covered by vitest casePublish.spec.js and bulkActionsMandateAndCopy.spec.js until the Playwright test of task 1.3 lands
- **GIVEN** three selected Issue cases, one ready with a target, one whose text the outbound content guard holds, one not ready
- **WHEN** an administrator chooses More, Publish to GitHub
- **THEN** integriq SHALL be called once with the three ids
- **AND** the notice SHALL read "1 case published, 1 case needs review, 1 case skipped" as a warning

#### Scenario: A non-administrator is refused
@e2e exclude needs integriq on the instance; covered by vitest casePublish.spec.js
- **GIVEN** a case worker who is not an administrator
- **WHEN** they choose Publish to GitHub
- **THEN** integriq SHALL answer 403 and the notice SHALL say only an administrator can publish cases to GitHub, and nothing SHALL be published

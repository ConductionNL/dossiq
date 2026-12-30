## ADDED Requirements

### Requirement: The outside reference fields are marked deprecated (REQ-CTP-ISSUE-07)

The package `conduction-issues` SHALL mark the fields `externeSleutel`, `repository`, `issueNummer` and `issueUrl` deprecated on every case type that declares them: their description SHALL start with `Verouderd:` and SHALL name integriq's synchronisation contract (`originKey`, `originUrl`) as the place the value lives. The fields SHALL stay declared, so a case that still carries a value keeps it. The package version SHALL move to 1.4.0.

#### Scenario: Every declaration says the field is deprecated
@e2e exclude package configuration with no screen of its own; covered by PHPUnit ConductionIssuesPackageTest::testOutsideReferenceFieldsAreDeprecated
- **GIVEN** the package `conduction-issues` at version 1.4.0
- **WHEN** an admin reads the declaration of `externeSleutel`, `repository`, `issueNummer` or `issueUrl` on any of its case types
- **THEN** the description SHALL start with `Verouderd:` and name `originKey, originUrl`

#### Scenario: A case that still has a value keeps it
@e2e exclude package configuration with no screen of its own; the field stays declared, which ConductionIssuesPackageTest asserts for every case type
- **GIVEN** a case written before the cleanup with externeSleutel WOO-589
- **WHEN** the package is updated to 1.4.0
- **THEN** the case SHALL still carry externeSleutel WOO-589

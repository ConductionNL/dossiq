# case-types Delta

## ADDED Requirements

### Requirement: The case types overview shows the case types per package

The `CaseTypes` page SHALL show the case types in sections by `package`, each headed by the package's title and summary and a line "{count} zaaktypen · versie {version}", in the order `/api/packages` lists them, with the case types without a package last under "Eigen zaaktypen". Each row SHALL show its steps (its status types' names in `order`) and its fee (the default of its property in group `Kosten`).

#### Scenario: Three KVK packages
- **GIVEN** handelsregister-inschrijving, -mutaties and -kwaliteit are installed
- **WHEN** an employee opens the case types overview
- **THEN** the page shows a section per package with 5, 9 and 7 case types
- **AND** the row of a registration case type reads its steps and a fee of € 85,15
- @e2e exclude needs the on-request packages installed; covered by the manifest config and nextcloud-vue's unit tests

### Requirement: Every user can read the names of the shipped packages

`GET /api/packages` SHALL answer every signed-in user. It SHALL decide whether the caller is an administrator before it reads the catalogue. An administrator SHALL get the full catalogue; any other user SHALL get only each package's `id`, `title`, `summary` and `version`. A request without a user SHALL get 401. Install and reload SHALL stay admin-only.

#### Scenario: A non-admin reads the names
- **GIVEN** a signed-in user who is not an administrator
- **WHEN** they GET `/api/packages`
- **THEN** each result holds only id, title, summary and version
- @e2e exclude covered by `PackageControllerTest::testANonAdminReadsOnlyTheNames`

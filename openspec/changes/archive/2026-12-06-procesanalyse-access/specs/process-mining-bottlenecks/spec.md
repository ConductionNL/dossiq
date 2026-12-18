# Delta: process-mining-bottlenecks

## MODIFIED Requirements

### Requirement: Report endpoint authorization
The process-mining report endpoint and the complaint patterns endpoint (the two reports of the Procesanalyse page)
MUST be restricted to the controllers/beheerders/dossiq-coordinators/admin roles: the reports span the whole
tenant's case population, not the caller's own work. Board DqProcessAnalysis draws the Woo-coordinator reading the
page, so the coordinators read it; every other fleet-wide report keeps the controllers/beheerders/admin audience.
A refused caller MUST read a sentence naming who the page is for, and the page MUST show that sentence instead of
an empty page.

#### Scenario: A coordinator receives the report
- **GIVEN** an authenticated user in the `dossiq-coordinators` group (not an NC admin, not in `controllers`)
- **WHEN** they call `GET /api/reports/process-mining` or `GET /api/complaints/patterns`
- **THEN** the response MUST be `200 OK`

#### Scenario: A refused reader is told who the page is for
- **GIVEN** an authenticated user outside the four roles
- **WHEN** they open the Procesanalyse page
- **THEN** the reports MUST answer `403` with `Process analysis covers every case, so it is for the controller, beheerder and coordinator roles.`
- **AND** the page MUST show that sentence and no Download action

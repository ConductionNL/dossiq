# portal-contribution Delta: case-page-shows-the-outcome

**Status**: draft
**Scope**: the `mijnZaken` collection dossiq contributes to the resident portal.

## ADDED Requirements

### Requirement: The case collection MUST name its outcome fields

The `mijnZaken` collection SHALL declare `outcome` with `labelField` `resultPublicLabel` and `descriptionField` `resultPublicDescription`, and both fields SHALL be among the fields the collection projects, so the portal's case page shows what was decided and why on an ended case.

#### Scenario: An ended case shows its outcome

- **GIVEN** a resident's case on a final status with `resultPublicLabel` "Vergunning verleend" and an explanation in `resultPublicDescription`
- **WHEN** the resident opens the case page
- **THEN** the page shows "Uitkomst" with "Vergunning verleend" and the explanation above the status steps

### Requirement: The case page MUST place the outcome above its steps

The resident's case page SHALL mount portaliq's case screen with `display: outcome` directly above its `steps` block, because the steps, facts and documents are the page's own blocks and the case screen at the bottom keeps `display: actions`, which shows no outcome (portaliq `case-outcome-block`, REQ-COC-003; board CaseCompleted).

#### Scenario: The closed Woo request of the Zuiddrecht set

- **GIVEN** Sanne de Vries's Woo request "Verlichting fietspad Lindelaan" on its final status with `resultPublicLabel` "Deels openbaar gemaakt"
- **WHEN** she opens it from Mijn zaken, Afgerond
- **THEN** "Uitkomst", "Deels openbaar gemaakt" and the explanation show above "Waar staat uw aanvraag?"

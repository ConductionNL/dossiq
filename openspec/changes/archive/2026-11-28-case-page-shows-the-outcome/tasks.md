# Tasks: case-page-shows-the-outcome

## 1. The declaration

- [x] 1.1 `outcome` on `mijnZaken` naming `resultPublicLabel` and `resultPublicDescription`
  - Spec ref: specs/portal-contribution/spec.md, "The case collection MUST name its outcome fields"
  - Files: lib/Portal/CitizenCaseCollection.php, tests/Unit/golden/citizen-manifest.json
  - Test: tests/Unit/Portal/PortalCasePageTest.php (`testTheCaseNamesItsOutcomeFields`)

## 2. Open

- [x] 2.1 Live check against the CaseCompleted board on the Zuiddrecht example site (portaliq `case-outcome-on-the-case-page` T06; needs a live instance)
  - Live 28 Nov 2026 (sandbox NC 34.0.6 + MariaDB, OpenRegister main, dossiq/portaliq/opencatalogi/thematiq development, Zuiddrecht set + site): Sanne de Vries's closed Woo request showed the outcome only as two "Gegevens" rows; board CaseCompleted draws it above the steps. Fixed: portaliq#2907 (`display: outcome`, REQ-COC-003) and the case page mounts it above `steps` (below). After: "Uitkomst", "Deels openbaar gemaakt" and the explanation above "Waar staat uw aanvraag?".
- [x] 2.2 The case page mounts portaliq's case screen with `display: outcome` directly above its steps block
  - Spec ref: specs/portal-contribution/spec.md, "The case page MUST place the outcome above its steps"
  - Files: lib/Portal/PortalPages.php, tests/Unit/golden/portal-contribution-manifests.json
  - Test: tests/Unit/Portal/PortalCasePageTest.php (`testTheOutcomeSitsAboveTheSteps`), PortalContributionProviderTest

# Tasks: obligations-placed-at-intake

### Task 1: Register
- **spec_ref**: `openspec/changes/archive/2026-12-03-obligations-placed-at-intake/specs/obligations-placed-at-intake/spec.md#requirement-a-case-opened-with-intake-obligations-waits-on-them`
- **files**: `lib/Settings/dossiq_register.json`, `lib/Settings/register.d/99-case-intake-obligations.json`
- [x] `case.intakeObligations` (with the entry's `holderSubject`), `obligation.holderName`, `settledBySubject`, `settledTrust`, `caseType.obligationKinds[].whenUnmet`; register 0.20.87

### Task 2: Place on receipt
- **spec_ref**: `openspec/changes/archive/2026-12-03-obligations-placed-at-intake/specs/obligations-placed-at-intake/spec.md#requirement-a-case-opened-with-intake-obligations-waits-on-them`
- **files**: `lib/Service/Obligations/IntakeObligations.php`, `lib/Service/Obligations/IntakeObligationCase.php`, `lib/Listener/IntakeObligationListener.php`, `lib/AppInfo/Registrar/IntakeObligationListenerRegistrar.php`
- [x] Implement
- [x] Test: `tests/Unit/Service/Obligations/IntakeObligationsTest.php`

### Task 3: Settle from the portal
- **spec_ref**: `openspec/changes/archive/2026-12-03-obligations-placed-at-intake/specs/obligations-placed-at-intake/spec.md#requirement-the-holder-settles-an-intake-obligation-from-the-portal`
- **files**: `lib/Controller/PortalObligationController.php`, `appinfo/routes.php`, `lib/Service/Obligations/ObligationService.php`
- [x] Implement
- [x] Only the entry's `holderSubject` settles it; any other subject, or an entry without one, is refused 403
- [x] Test: `tests/Unit/Service/Obligations/IntakeObligationsTest.php`, `tests/Unit/Controller/PortalObligationControllerTest.php`

### Task 3b: Claim by the mailed code (Ruben, 3 Dec 2026, option a)
- **spec_ref**: `openspec/changes/archive/2026-12-03-obligations-placed-at-intake/specs/obligations-placed-at-intake/spec.md#requirement-the-holder-settles-an-intake-obligation-from-the-portal`
- **files**: `lib/Settings/register.d/99-intake-obligation-claim.json`, `lib/Service/Obligations/IntakeObligations.php`, `lib/Service/Obligations/IntakeObligationCase.php`, `lib/Controller/PortalObligationController.php`, `appinfo/routes.php`
- [x] An entry may carry `claimDigest` (case 1.75.0); settle takes `code`, and a matching code binds the asserting subject (never the case's own) as `holderSubject` and clears the digest
- [x] `POST /api/portal/obligations/open`: the same refusals, read-only, answers what the holder signs
- [x] Test: `tests/Unit/Service/Obligations/IntakeObligationsTest.php`, `tests/Unit/Controller/PortalObligationControllerTest.php`

### Task 4: Refusal and lapse
- **spec_ref**: `openspec/changes/archive/2026-12-03-obligations-placed-at-intake/specs/obligations-placed-at-intake/spec.md#requirement-a-refused-or-lapsed-intake-obligation-follows-its-kinds-rule`
- **files**: `lib/Service/Obligations/ObligationDeclaration.php`, `lib/BackgroundJob/IntakeObligationLapseJob.php`, `appinfo/info.xml`
- [x] Implement
- [x] Test: `tests/Unit/Service/Obligations/IntakeObligationsTest.php`

### Task 5: Live check
- [x] With portaliq's cosign-waits-on-the-case on a live instance: submit, sign as a second DigiD, refuse, and a lapse.
  - 3 Dec 2026 (helper-portaliq-3, Nextcloud 34.0 on PostgreSQL 16, OpenRegister main c9ebbcb5, dossiq development + this fix, portaliq development 6e45f005, Zuiddrecht example site): cases created through portaliq's real CaseCosign + DestinationIntake (closed write as app:portaliq for the portal's organisation), sessions at substantial for the applicant, the co-signer and a stranger, then the portal's /portal/api/cosign routes over HTTP. Sign: review shows reference, title and due day; a wrong code and a stranger 404 unknown; the applicant with the right code 403 same_subject; unconfirmed 400; signed 200, entry `signed` with the co-signer as holderSubject and no claimDigest, obligation `met` with settledBySubject and settledTrust substantial; a second answer 404. Refuse: kind `stay` entry `refused`, obligation open; kind `withdraw` entry `refused`, obligation `withdrawn`. Lapse: obligation due 1 Dec, the daily job marks the entry `expired`, obligation stays open (`stay`).
  - Found live and fixed in the same PR: (1) the obligation was never placed for a case filed from the portal: the listener runs inside OpenRegister's anonymous app scope, where the system scope is refused ("User 'Anonymous' does not have permission to 'create' objects in schema 'Obligation'"); it now queues `IntakeObligationPlaceJob` when nothing could be placed inline. (2) the lapse job ran as the background service account, which is outside the portal's organisation and does not see the case; it lapsed nothing. `lapse()` now runs inside the system scope and both jobs run with no user.

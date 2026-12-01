# Tasks: a-portal-filed-case-opens-like-a-staff-created-one

- [x] 1.1 `CaseOpeningDefaults`: empty opening fields from the case type
  - Files: lib/Service/Intake/CaseOpeningDefaults.php
- [x] 1.2 `CaseCreationAnnouncer`: dispatch the withheld `ObjectCreatedEvent` inside a system operation
  - Files: lib/Service/Intake/CaseCreationAnnouncer.php
- [x] 1.3 `SystemCaseStore::write()` applies both; `DisclosureRequestIntake` hands it the announcer
  - Files: lib/Service/Intake/SystemCaseStore.php, lib/Disclosure/DisclosureRequestIntake.php
- [x] 1.4 Test through the real caller, `DisclosureRequestIntake::start()`, ending at the real acknowledgement listener
  - Test: tests/Unit/Disclosure/PortalFiledCaseOpensLikeAStaffCaseTest.php
- [x] 1.6 The case schema grants create to `app:portaliq` (decision 29 Nov 2026, option (a); OpenRegister half openregister#11435, `runForOrganisationAsApp`), create only
  - Files: lib/Settings/register.d/99-case-create-by-portaliq.json
  - Test: tests/Unit/Settings/CaseCreateByPortaliqRuleTest.php
- [ ] 1.5 Live: file a Woo request on :8080 after the upgrade and see the receipt mail and the case in the `behandelaars` list (needs the dossiq #3865 upgrade there)
  - 28 Nov (own NC 34 + MariaDB, OpenRegister main 4d96808d, portaliq development): since decision 179
    portaliq writes the case itself, inside `runForOrganisation()` with nobody signed in, so `SystemCaseStore`
    is not on the path. Before: case 2026-4840 opened with no `assignedGroup`, no confidentiality and no
    `currentStatusEnteredAt`. With `CaseTypeStore`'s RBAC-off read for an anonymous request (this PR), case
    2026-4842 opened with `behandelaars`, `intern` and its status time. Still refused on that save: the
    statutory term (`CaseTypeSlugResolver`), the case plan and the custody holding (`custody_unwritable`).
    Their `runAsSystem()` does not count as the system inside OpenRegister's anonymous evaluation
    (`isTrustedSystemCaller()` is false while `AnonymousEvaluationContext` is active). That is queued as a
    question. The `behandelaars` list also waits on the `GroupRightsReconciler` question. Tick this task after both.

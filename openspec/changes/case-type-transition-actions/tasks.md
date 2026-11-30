# Tasks: case-type-transition-actions

### Task 1: A case type declares its transition buttons
- **spec_ref**: `openspec/changes/case-type-transition-actions/specs/case-page/spec.md#requirement-a-case-type-declares-its-transition-buttons`
- **files**: `lib/Settings/register.d/92-case-type-transition-actions.json`, `src/manifest.json`, `l10n/`
- [x] caseType declares `transitionActions` (caseType 1.55.0); test `tests/Unit/Settings/CaseTypeTransitionActionsTest.php`
- [x] CaseDetail reads `transitionActionsFrom: @context.caseType.transitionActions`; test `tests/vitest/caseTypeTransitionActions.spec.js`
- [x] Case page card includes `transitionActions`; test `tests/vitest/caseTypePicksItsTabs.spec.js`
- [x] The seed check accepts a case type's own transition ids; test `tests/vitest/caseTypeHeaderActionsSeed.spec.js`
- [x] Bump `@conduction/nextcloud-vue` to the release that carries nextcloud-vue #2593 (2.273.0, #7616)
- [ ] Live: an eenmanszaak case shows the buttons, a blocked one greyed out, the reason dialog, the claim-first refusal
  - 30 Nov 2026, sandbox (NC 34.0.6 tarball, MariaDB, php -S, OpenRegister main ca9d8d15, dossiq development 385374d7, package handelsregister-inschrijving): red, not ticked.
    - Green: a claimed Inschrijving eenmanszaak case in Beoordeling shows "Aanvulling vragen", "Weigeren (Hrb 5)" and the primary "Inschrijving bevestigen"; the two moves the engine blocks (missing kvkNummer, datumInschrijving, Identiteitsbewijs; weigeringsgrond, Weigeringsbesluit) are greyed out; "Aanvulling vragen" opens the reason dialog with "Welke aanvulling is nodig? *", submit disabled until filled, and the move goes through (200, "Done.").
    - Red 1 (nextcloud-vue): a greyed header button does not say why. CnActionButtons carries the guard's sentence as the entry's `disabledReason`, but CnDetailPage's quick-action and primary-action buttons render no `title` from it; only the stage strip shows the sentence.
    - Red 2 (dossiq): the claim-first refusal is not drawn. A handling-team member (kvk-registratie, dossiq-medewerkers) on an unclaimed case is offered "Aanvulling vragen" as open by /available-actions; the click is refused by OpenRegister with "You do not have permission to transition object <uuid>" (403) in the dialog, where /api/case/{id}/acts already says "Claim this case first: only its handler acts on it."

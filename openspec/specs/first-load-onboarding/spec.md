# first-load-onboarding Specification

## Purpose
What dossiq does for first load onboarding. The requirements were first written by the change `case-page-dutch-labels-one-history-tour-first` (archived 2026-10-30 under `openspec/changes/archive/2026-10-30-case-page-dutch-labels-one-history-tour-first/`) and cover: The welcome tour comes before the support note (REQ-FLO-001).

## Requirements

### Requirement: The welcome tour comes before the support note (REQ-FLO-001)

A user who has not finished or skipped the welcome tour SHALL NOT see the
support note. The tour SHALL start on their first load. The support note SHALL
show at most once, on a load after the tour is behind them.

#### Scenario: A new user's first load
@e2e exclude covered by tests/vitest/casePageLabelsHistoryAndTourFirst.spec.js::holds the support note back while the tour is not yet seen and ::keeps the library default when the page sent no answer (vitest); the tour itself starting is nextcloud-vue's CnAppRoot, which holds the tour behind the support note only while the note is open

- **GIVEN** a user who has never opened Dossiq
- **WHEN** they open it
- **THEN** the welcome tour SHALL start
- **AND** the support note SHALL NOT show on that load

#### Scenario: After the tour
@e2e exclude {same as above}

- **GIVEN** a user who finished or skipped the welcome tour
- **WHEN** they open Dossiq again
- **THEN** the support note SHALL show once, as before

### Requirement: An administrator can switch the support note off (REQ-FLO-002)

dossiq SHALL read the app config `show_support_note`. When it is `false`, `0`, `no` or `off`, the support note SHALL NOT open for any user. Any other value, and no value, SHALL leave the note's behaviour unchanged (REQ-FLO-001).

#### Scenario: A demo instance never shows the note
@e2e exclude covered by tests/Unit/Listener/SupportNoteInitialStateListenerTest.php::testAnAdministratorSwitchesItOff (phpunit)
- **GIVEN** `occ config:app:set dossiq show_support_note --value=false`
- **WHEN** a user who finished the tour loads dossiq
- **THEN** the support note does not open

#### Scenario: Unset, nothing changes
@e2e exclude covered by tests/Unit/Listener/SupportNoteInitialStateListenerTest.php::testTheNoteShowsByDefault (phpunit) and tests/vitest/casePageLabelsHistoryAndTourFirst.spec.js 'holds the note back on every load when an administrator switched it off' (vitest); with no setting the page is told to show the note, and after the tour supportDialogForThisLoad(true, null) shows it
- **GIVEN** no `show_support_note`
- **WHEN** a user who finished the tour loads dossiq for the first time after it
- **THEN** the support note opens once, as before

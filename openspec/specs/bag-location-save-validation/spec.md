# bag-location-save-validation Specification

## Purpose
The check on saving a case location that comes from the BAG: a syntactically valid nummeraanduiding id is required, and where the check is switched on the address is verified through integriq. Created by change bag-location-save-validation, extended by bag-client-retired (2026-10-30).

## Requirements

### Requirement: LocationBagValidationListener MUST reject a `source=bag` location that lacks a syntactically valid `nummeraanduidingId`

For any `location`-schema object being created or updated with `source = bag`, `nummeraanduidingId` SHALL be present and SHALL match `^\d{16}$`, else the save SHALL be rejected.

A payload that fails either check SHALL be rejected pre-persist (`stopPropagation()` on the OpenRegister `ObjectCreatingEvent`/`ObjectUpdatingEvent`) with a translated error message; the row SHALL NOT be written to the database. Objects on schemas other than `location`, and `location` payloads whose `source` is not `bag`, SHALL NOT be inspected by this rule.

#### Scenario: Non-location schema is ignored
@e2e exclude covered by tests/Unit/Listener/LocationBagValidationListenerTest.php::testNonLocationSchemaIsIgnored (phpunit)

- **GIVEN** an OpenRegister object being created on any schema other than `location`
- **WHEN** the pre-persist event fires
- **THEN** `LocationBagValidationListener` MUST NOT stop propagation, regardless of the payload
  contents

#### Scenario: source absent or not bag is ignored
@e2e exclude covered by tests/Unit/Listener/LocationBagValidationListenerTest.php::testAbsentSourceIsIgnored (phpunit)

- **GIVEN** a `location` payload with no `source` field, or `source` set to `pdok-reverse` / `gps`
  / `free`
- **WHEN** the pre-persist event fires
- **THEN** `LocationBagValidationListener` MUST NOT stop propagation

#### Scenario: source=bag with missing nummeraanduidingId is rejected
@e2e exclude covered by tests/Unit/Listener/LocationBagValidationListenerTest.php::testBagSourceWithMissingIdIsRejected (phpunit)

- **GIVEN** a `location` payload `{source: 'bag', case: 'uuid-x'}` (no `nummeraanduidingId`)
- **WHEN** the pre-persist event fires
- **THEN** `LocationBagValidationListener` MUST call `stopPropagation()`
- **AND** the event errors MUST include a translated message referencing the missing BAG id

#### Scenario: source=bag with a malformed nummeraanduidingId is rejected
@e2e exclude covered by tests/Unit/Listener/LocationBagValidationListenerTest.php::testBagSourceWithMalformedIdIsRejected (phpunit)

- **GIVEN** a `location` payload `{source: 'bag', nummeraanduidingId: '12345'}` (not 16 digits)
- **WHEN** the pre-persist event fires
- **THEN** `LocationBagValidationListener` MUST call `stopPropagation()`

#### Scenario: source=bag with a well-formed nummeraanduidingId and a dormant adapter is accepted
@e2e exclude covered by tests/Unit/Listener/LocationBagValidationListenerTest.php::testCheckOffSavesAndMarksNotChecked (phpunit)

- **GIVEN** a `location` payload `{source: 'bag', nummeraanduidingId: '0363200000123456'}`
- **AND** the BAG check is switched off (`integration.bag.check` is not `on`, the default)
- **WHEN** the pre-persist event fires
- **THEN** `LocationBagValidationListener` MUST NOT call `stopPropagation()`
- **AND** integriq MUST NOT be asked

### Requirement: A BAG location is checked through integriq where the check is switched on

Where the app config key `integration.bag.check` is `on`, the listener SHALL ask integriq whether
the BAG holds the location's nummeraanduiding, and SHALL refuse the save when the BAG holds none.
It SHALL also refuse the save, with a message saying the address could not be checked, when no
clear answer comes: integriq is not installed or has no BAG read, PDOK does not answer, the answer
is about another object, or the answer is simulated. A confirmed location SHALL be saved with
`bagCheck` set to `checked`. Where the key holds any other value, integriq SHALL NOT be asked and
the location SHALL be saved with `bagCheck` set to `not-checked`.

#### Scenario: The check is off
@e2e exclude covered by tests/Unit/Listener/LocationBagValidationListenerTest.php::testCheckOffSavesAndMarksNotChecked (phpunit)

- **GIVEN** `integration.bag.check` is not `on`
- **WHEN** a `source=bag` location with a well-formed id is saved
- **THEN** the save SHALL go through and integriq SHALL NOT be asked
- **AND** the location SHALL carry `bagCheck: not-checked`

#### Scenario: The BAG confirms the address
@e2e exclude covered by tests/Unit/Listener/LocationBagValidationListenerTest.php::testCheckOnAndFoundSavesAndMarksChecked (phpunit)

- **GIVEN** `integration.bag.check` is `on` and integriq answers that the BAG holds the id
- **WHEN** the location is saved
- **THEN** the save SHALL go through and the location SHALL carry `bagCheck: checked`

#### Scenario: The BAG does not hold the address
@e2e exclude covered by tests/Unit/Listener/LocationBagValidationListenerTest.php::testCheckOnAndNotFoundIsRefused (phpunit)

- **GIVEN** `integration.bag.check` is `on` and integriq answers that the BAG holds no such id
- **WHEN** the location is saved
- **THEN** the save SHALL be refused with a message saying the id was not found in the BAG

#### Scenario: No clear answer is a refusal, not a pass
@e2e exclude covered by tests/Unit/Listener/LocationBagValidationListenerTest.php::testCheckOnWithoutAnAnswerIsRefusedNotPassed and ::testCheckOnWithASimulatedAnswerIsRefused (phpunit)

- **GIVEN** `integration.bag.check` is `on`
- **AND** integriq is not installed, PDOK does not answer, the answer is about another object, or the answer is simulated
- **WHEN** the location is saved
- **THEN** the save SHALL be refused with a message saying the address could not be checked in the BAG

#### Scenario: Integriq too old or absent is named in the refusal
@e2e exclude covered by tests/Unit/Listener/LocationBagValidationListenerTest.php::testCheckOnWithoutAnAnswerIsRefusedNotPassed (phpunit)

- **GIVEN** `integration.bag.check` is `on`
- **AND** integriq is installed in a version without the BAG read, or is not installed
- **WHEN** the location is saved
- **THEN** the save SHALL be refused
- **AND** the message SHALL say that integriq must be updated, or installed, for the check

### Requirement: An instance that checked BAG locations before the upgrade keeps checking them

On upgrade, a repair step SHALL set `integration.bag.check` to `on` where dossiq's own BAG client
was switched on: `integration.bag.mode` at `test` or `live` (read as the deleted client read it,
trimmed and case-insensitive), or `integration.bag.source` at `pdok`. It SHALL write nothing on any
other instance, so the check stays off there. It SHALL write only while `integration.bag.check` does
not exist, so running it twice changes nothing more and an administrator's own choice is kept. A
failure SHALL be logged and SHALL NOT abort the upgrade. The step SHALL be registered under
post-migration in `appinfo/info.xml`, with the app version moved so the upgrade runs it.

#### Scenario: An instance that ran the check keeps it
@e2e exclude covered by tests/Unit/Repair/CarryBagCheckSettingTest.php::testAnInstanceThatCheckedBeforeKeepsChecking (phpunit)

- **GIVEN** `integration.bag.mode` is `live` (or `test`), or `integration.bag.source` is `pdok`
- **AND** `integration.bag.check` does not exist
- **WHEN** the app is upgraded
- **THEN** `integration.bag.check` SHALL be `on`

#### Scenario: Every other instance stays off
@e2e exclude covered by tests/Unit/Repair/CarryBagCheckSettingTest.php::testEveryOtherInstanceIsLeftOff (phpunit)

- **GIVEN** no old BAG setting switched the client on
- **WHEN** the app is upgraded
- **THEN** no app config key SHALL be written

#### Scenario: An administrator's choice is kept
@e2e exclude covered by tests/Unit/Repair/CarryBagCheckSettingTest.php::testAnExistingChoiceIsKept (phpunit)

- **GIVEN** `integration.bag.mode` is `live` and `integration.bag.check` is `off`
- **WHEN** the app is upgraded again
- **THEN** `integration.bag.check` SHALL stay `off`

### Requirement: A refused location save names why by code

A location save refused by the BAG check SHALL carry `code: bag-address-unknown` with the `addressId` when the BAG does
not know the address, and `code: bag-check-unavailable` when the check could not run while it is on. The location
schema the register declares (`case-location`) SHALL back `location_schema`, so the check runs.

#### Scenario: Unknown address
@e2e exclude covered by tests/Unit/Listener/LocationBagValidationListenerTest.php::testCheckOnAndNotFoundIsRefused (phpunit)

- **GIVEN** the BAG check is on
- **WHEN** a location is saved with a nummeraanduiding the BAG does not know
- **THEN** the save is refused with `bag-address-unknown` and that id

### Requirement: The location dialog shows the BAG check state

`GET /api/locations/bag-check` SHALL answer a signed-in user with `{ state, reason }`: `off` when `integration.bag.check` is not `on`; `on` when it is and integriq can read the BAG; `unavailable` with the reason (`integriq-not-installed`, `integriq-has-no-bag-read`) when it is on and integriq cannot. It SHALL ask the BAG nothing. The Add location dialog (board DqCaseLocation) SHALL show, before saving: a "Checked through integriq" badge on the BAG card when the check is on and a BAG address is chosen; the pill "BAG check: on" with "A saved location carries checked or not checked." while the check is on; and, when the check is unavailable, the warning that the check itself could not run, with saving a BAG address held back. The BAG card SHALL show the year built (the WOZ object's `bouwjaar`, else the PDOK result's). When the address search is down the dialog SHALL replace the BAG hint and the register cards with the pill "BAG check: not run" and its two lines, and offer an optional description that is saved on the `case-location`.

#### Scenario: The check is on
@e2e exclude needs integriq with its BAG read; covered by tests/vitest/caseLocationDialog.spec.js ('says the address is checked through integriq when the check is on (dossiq#6055)') (vitest)

- **GIVEN** `integration.bag.check` is `on` and integriq is installed with its BAG read
- **WHEN** a handler opens Add location and picks a BAG address
- **THEN** the BAG card carries "Checked through integriq" and the pill reads "BAG check: on"

#### Scenario: The check cannot run
@e2e exclude covered by tests/vitest/caseLocationDialog.spec.js::says before saving that the check cannot run, and holds a BAG address back (dossiq#6055) (vitest)

- **GIVEN** `integration.bag.check` is `on` and integriq is not installed
- **WHEN** a handler picks a BAG address
- **THEN** the dialog says the check itself could not run before saving, and Save location stays disabled

#### Scenario: The address search is down (dossiq#6054)
@e2e exclude a PDOK outage no browser run can force; covered by tests/vitest/caseLocationDialog.spec.js ('swaps the BAG hint and the register cards for a note on the BAG check when the search is down (dossiq#6054)', 'saves the description typed with a manual address (dossiq#6054)') (vitest)

- **GIVEN** the PDOK search answers 503
- **WHEN** the handler types "Molenweg 4" and a description "Tree in the back garden"
- **THEN** the dialog shows "BAG check: not run" instead of the register cards, and the saved `case-location` is `source: free` with that description

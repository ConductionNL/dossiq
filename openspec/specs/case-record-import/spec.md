# case-record-import Specification

## Purpose
What dossiq does for case record import. The requirements were first written by the change `record-import-moves-in-app-records` (archived 2026-10-30 under `openspec/changes/archive/2026-10-30-record-import-moves-in-app-records/`) and cover: A declaration reads nested, typed source values and answers the case type's fields (REQ-CRI-005); A case type without a statutory term imports without one (REQ-CRI-006); Declared imports run on upgrade (REQ-CRI-007); Records sharing a number become one case (REQ-CRI-008); and 1 more.

## Requirements

### Requirement: A declaration reads nested, typed source values and answers the case type's fields (REQ-CRI-005)

A `fields` entry's `from` SHALL be read as a dot path on the source record. `as` SHALL also accept
`boolean` (true for `true`, `1`, `"true"`, `"1"`, `"yes"`), `number` and `json` (a list or object
written as JSON text; an empty list or object is no value). An entry carrying
`property: {definition, name}` SHALL be appended to the list at its `to` path as
`{propertyDefinition: definition, name, value}`, with the value as text (`true`/`false` for a
boolean, JSON for a list or object); an entry whose `property` names no definition SHALL be appended
as `{name, value}`, the answer a case type's overview sections read by name. An entry carrying
`lookup: {schema, field, register}` SHALL read its top-level `from` as a reference to an object of
that schema (in `register`, else the source register), by uuid or slug, and take that object's
`field` (default `name`) as the value; a reference to no object SHALL give no value, and an
unreadable lookup schema SHALL leave the whole run unread, so no record moves without it. A record
whose status is not declared SHALL take `statuses["*"]` when declared, and is refused otherwise.

#### Scenario: A nested, typed record lands in the case type's fields
@e2e exclude covered by tests/Unit/Service/Import/RecordCaseMappingTest.php::testANestedTypedRecordAnswersTheCaseTypesFields (phpunit)
- **GIVEN** a declaration with a `property` entry over a nested boolean, a `json` entry over a list of objects and `statuses["*"]`
- **WHEN** a record without a status is mapped
- **THEN** `case.properties` SHALL hold one entry per answered field with its definition, name and text value
- **AND** the case SHALL carry the `*` status

#### Scenario: Existing declarations map as before
@e2e exclude a mapping read, no screen; covered by tests/Unit/Service/Import/RecordCaseMappingWooDeclarationTest.php::testAWooRequestMapsAsBefore (the shipped Woo request declaration maps a record to every case and term value it writes) (phpunit)
- **GIVEN** the Woo declaration
- **WHEN** a record is mapped
- **THEN** every value SHALL land as it did before this change

### Requirement: A case type without a statutory term imports without one (REQ-CRI-006)

A declaration with `carriesTerm: false` SHALL NOT carry a term: the case is written and the source
stamped, and the record counts as moved whatever the term engine would answer.

#### Scenario: A record moves onto a case type with no term
@e2e exclude covered by tests/Unit/Service/Import/CaseRecordImportTest.php::testACaseTypeWithoutATermImportsWithoutOne (phpunit)
- **GIVEN** a declaration with `carriesTerm: false`
- **WHEN** a running record is imported
- **THEN** it SHALL be in `migrated` and the term engine SHALL NOT be asked

### Requirement: Declared imports run on upgrade (REQ-CRI-007)

`CaseRecordImport::runOnUpgrade()` SHALL run, as the system, every declaration flagged
`runOnUpgrade: true` of every case type version in use (not superseded, not a draft), and answer
one entry per declaration as `run()` does. The repair step `RunUpgradeRecordImports` SHALL call it
after `InstallShippedPackages` and print the counts per declaration, warning on each failure
without failing the upgrade.

#### Scenario: An upgrade moves the flagged records once
@e2e exclude covered by tests/Unit/Service/Import/CaseRecordImportTest.php::testAnUpgradeRunsOnlyTheFlaggedImportsOnce (phpunit)
- **GIVEN** a case type in use whose declaration is flagged `runOnUpgrade`, and one that is not
- **WHEN** the upgrade runs twice
- **THEN** only the flagged declaration SHALL run, and the second run SHALL import nothing

### Requirement: Records sharing a number become one case (REQ-CRI-008)

A declaration with `dedupeBy` SHALL treat a source record whose `dedupeBy` value is already kept as
a former reference (of the declared application) on a case of the type, or was imported earlier in
the same run, as that case: it is stamped with that case, its references are moved onto it, and it
is listed in `duplicates`, not in `migrated`.

#### Scenario: A seeded record twice is one case
@e2e exclude covered by tests/Unit/Service/Import/CaseRecordImportTest.php::testADuplicateNumberBecomesOneCaseAndIsReported (phpunit)
- **GIVEN** two source records with the same case number
- **WHEN** the import runs twice
- **THEN** one case SHALL exist, the second record SHALL be in `duplicates` and stamped with that case, and the second run SHALL import nothing

#### Scenario: A half-finished record whose number became another case is a conflict
@e2e exclude covered by tests/Unit/Service/Import/CaseRecordImportTest.php::testAHalfFinishedRecordWhoseNumberIsOnAnotherCaseIsAConflict (phpunit)
- **GIVEN** a half-finished record whose number became another case
- **WHEN** the import runs
- **THEN** it SHALL be listed in `failed` naming both cases, SHALL NOT be stamped or counted, and a later record with that number SHALL join the first case

### Requirement: References to a moved record move onto its case (REQ-CRI-009)

For each `references` entry `{schema, field, register?}`, every record whose field holds the moved
record's id or slug SHALL hold the case id afterwards, before the record is stamped; `repointed`
counts them. A record whose references could not all be moved SHALL NOT be stamped.

#### Scenario: Consent follows its case
@e2e exclude an import run, no screen; covered by tests/Unit/Service/Import/CaseRecordImportTest.php::testReferencesToAMovedRecordPointAtItsCase (consents by id and by slug point at the case, the third is unchanged) (phpunit)
- **GIVEN** consents pointing at a moved record by id and by slug, and one pointing elsewhere
- **WHEN** the record moves
- **THEN** the first two SHALL point at the case and the third SHALL be unchanged

### Requirement: A case type declares how another app's records become its cases (REQ-CRI-001)

The case type schema SHALL carry `recordImports`, a list of declarations, each with: `key`;
`sourceApp`, `sourceRegister` and `sourceSchema` (slugs); `statusField` (default `status`) and
`statuses`, mapping each source status onto `{status, term, result}` where `term` is `running`,
`suspended` or `closed` and `result` an optional result type; `fields`, a list of
`{to, from | value, as, maxLength, values, default, required}` where `to` is a dot path on the case,
`from: "@id"` reads the record's uuid, `as` is `text`, `date`, `dateTime` or `integer`, `values`
maps source values onto case values (an unlisted value refuses the record, an empty one takes
`default`) and `maxLength` cuts text at the last whole word; `matchField`, the case dot path that
holds the source uuid; `formerReference` `{application, from}`, kept in the case's
`formerReferences`; `term`, the source field names of `endDate`, `extensions`, `extensionReason`
and `closedOn`; `stamp` `{caseId, at}`, the source fields written once a record has moved; and
`sourceTimerField`.

`OCA\Dossiq\Service\Import\RecordCaseMapping::map()` SHALL read one record by one declaration into
`{case, term, result}`, refusing (and naming why) a record with an undeclared status, an unknown
term state, an empty required field or a value outside its list.

#### Scenario: Every declared shape lands on the case
@e2e exclude covered by tests/Unit/Service/Import/RecordCaseMappingTest.php::testEveryDeclaredShapeLandsOnTheCase (phpunit), with each shape on its own in RecordCaseMappingShapesTest: a server-side mapping with no screen of its own
- **GIVEN** a declaration with a fixed value, an `@id`, an integer, a date, a moment, a listed value and a cut text
- **WHEN** a record is mapped
- **THEN** each value SHALL be at its dot path in its shape, with the case type and the declared status

#### Scenario: A record the declaration cannot read is refused
@e2e exclude covered by tests/Unit/Service/Import/RecordCaseMappingTest.php::testARecordTheDeclarationCannotReadIsRefused (phpunit)
- **GIVEN** a record with an undeclared status, or an empty required field, or a value outside its list
- **WHEN** it is mapped
- **THEN** the mapping SHALL refuse it with a reason naming the status, the field or the allowed values

### Requirement: Every declared source record is imported exactly once (REQ-CRI-002)

`OCA\Dossiq\Service\Import\CaseRecordImport::run(string $caseType, string $importKey = '')` and
`dryRun()` SHALL run the declarations of the case type (by uuid or identifier) as the system and
answer `{caseType, imports}`, one entry per declaration:
`{key, sourceApp, installed, imported, alreadyImported, failed: list<{requestId, reference, reason}>, unmigrated, migrated: list<{requestId, reference, caseId, sourceTimer}>}`.
The command `occ dossiq:case:import-records <caseType> [--import=<key>] [--dry-run]` SHALL call it
and print the same numbers per import, exiting 1 when a record failed or the case type is unknown.

For each source record without a stamp it SHALL find a case of that type whose `matchField` holds
the source uuid and skip the create when one exists; otherwise write the mapped case (and the
declared result of a closed status); carry the term (REQ-CRI-003); and only after the case and its
timer both exist, stamp the source and read the stamp back. A record whose case, timer or stamp
could not be completed SHALL NOT count as moved, SHALL be listed in `failed` with the reason, and
SHALL be completed by the next run without a second case. The import SHALL never stop or alter the
source app's own timer; it SHALL answer it in `migrated`. A source app that is not installed SHALL
answer `installed: false` and zeros and write nothing. A dry run SHALL count unmoved records and
write nothing.

#### Scenario: Running the import twice changes nothing
@e2e exclude covered by tests/Unit/Service/Import/CaseRecordImportTest.php::testASecondRunImportsNothingAndArmsNothing (phpunit): a second run imports 0, counts every record as already imported, arms no timer, leaves nothing unmigrated and writes no case; an import run with no screen of its own
- **GIVEN** an import that already moved every record
- **WHEN** it runs again
- **THEN** `imported` SHALL be 0, `alreadyImported` SHALL equal the number of records, no timer SHALL be armed and `unmigrated` SHALL be 0

#### Scenario: A half-finished record is completed, not duplicated
@e2e exclude covered by tests/Unit/Service/Import/CaseRecordImportTest.php::testAHalfFinishedRequestIsCompletedNotDuplicated (phpunit)
- **GIVEN** a record whose case was written but whose timer failed to arm in the last run
- **WHEN** the import runs again with the engine available
- **THEN** the existing case SHALL get its timer, the source SHALL be stamped, and only one case SHALL refer to that source

#### Scenario: A refused or dropped stamp is a failure
@e2e exclude covered by tests/Unit/Service/Import/CaseRecordImportTest.php::testARefusedStampIsAFailureNotAMigration (phpunit)
- **GIVEN** a source schema that refuses the stamp, or drops its keys
- **WHEN** the import runs
- **THEN** the record SHALL be in `failed`, not in `migrated`

### Requirement: An imported record's running term is carried onto the case (REQ-CRI-003)

`OCA\Dossiq\Service\Term\TermCarryOver::carry(string $caseId, array $term, string $definitionSlug, int $extensionDays)`
SHALL put the case's statutory term on the source's state. For `closed` it SHALL complete the term
on `closedOn` (which cancels its timers). For `running` or `suspended`, when the term already ends on
the source's `endDate` with the same extension count and status and a timer, it SHALL keep it.
Otherwise it SHALL cancel the fresh timer, write `endDateCurrent`, `countExtensions` and the status
(`paused` when suspended, `verlengd` when extended, else `lopend`), arm the timer through the
arming code every in-flight term uses (REQ-TOT-006: SLA from the start date to the current end,
breach after the last day), suspend it at once when suspended, and record one `verdaging` event per
extension with the source's reason, the definition's legal basis and the case type's
`extensionPeriod` as its days, so a later rebind keeps it. When the source gives no `endDate` (a
suspended source has no fire moment), the end SHALL be the term's current end moved by the
`extensionPeriod` for every carried extension the term does not count yet. An engine that refuses
the timer SHALL answer `not-armed`; a case without a statutory term `missing`.

#### Scenario: An extended, suspended source keeps both
@e2e exclude covered by tests/Unit/Service/Import/CaseRecordImportTest.php::testAnExtendedSuspendedRequestKeepsBoth (phpunit)
- **GIVEN** a source term with one extension, suspended, ending 2026-11-23
- **WHEN** it is carried onto a case whose fresh term ends 28 days after receipt
- **THEN** the term SHALL end 2026-11-23 with one extension, status `paused`, a new timer armed at that end and suspended, and the fresh timer cancelled

#### Scenario: A suspended source without an end date keeps its extension
@e2e exclude covered by tests/Unit/Service/Term/TermCarryOverTest.php::testASuspendedRequestWithoutAnEndKeepsItsExtension (phpunit)
- **GIVEN** a source term with one extension, suspended, without an end date
- **WHEN** it is carried onto a case whose fresh term ends 2026-12-08, with an extension period of 14 days
- **THEN** the term SHALL end 2026-12-22 with one extension, status `paused`, and a new timer armed at that end and suspended

#### Scenario: A carried term is not armed twice
@e2e exclude covered by tests/Unit/Service/Term/TermCarryOverTest.php::testATermCarriedBeforeIsKept (phpunit)
- **GIVEN** a term carried by an earlier run
- **WHEN** it is carried again with the same source state
- **THEN** nothing SHALL be cancelled, armed or recorded

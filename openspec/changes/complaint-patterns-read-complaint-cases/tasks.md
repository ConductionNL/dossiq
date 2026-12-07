# Tasks: complaint-patterns-read-complaint-cases

## 1. The patterns read complaint cases

- [x] 1.1 `ComplaintCaseRows` reads a complaint case as the row `ComplaintPatternFigures` counts (received, category and department properties, channel, deadline) and a closed case as its disposition with the latest finding's verdict (`tests/Unit/Service/Complaint/ComplaintCaseRowsTest.php`).
- [x] 1.2 `ComplaintPatterns::forQuarter()` searches the case schema for `caseTypeIdentifier` `klacht-behandeling` on `startDate`, and the findings of the closed ones; the legacy complaint and disposition schemas are no longer read (`tests/Unit/Service/Complaint/ComplaintPatternsTest.php`).

## 2. Data that feeds the patterns

- [x] 2.1 The carry-over (`recordImports` `klachten`) writes the legacy `involvedDepartment` as the case property `afdeling` and the category's name as `klachtCategorie`. Needs property definitions on `klacht-behandeling` (or a confirmed live check that an answer without a definition validates) and a name lookup for the `complaintCategory` reference.
  > Done 7 Dec 2026 (help-dossiq-2): no property definitions are added; the answers are kept by name alone, as the Zuiddrecht set's board case already stores them (`RecordValues::answer` leaves `propertyDefinition` out when the field names none, since the case schema holds it as a uuid). A field may declare `lookup: {schema, field, register?}`: `RecordImportStore::sources()` resolves the reference (`RecordLookups`) to that object's field before mapping, each schema read once per run, an unreadable one leaving the run unread (spec delta case-record-import REQ-CRI-005). The `klachten` declaration now maps `involvedDepartment` to `afdeling` and `category` (name looked up) to `klachtCategorie`; klacht-behandeling 1.13.0. Complaints already carried over keep their cases as they are (the import skips stamped records). Tests: `RecordValuesTest`, `RecordLookupsTest`, `RecordImportStoreBehaviourTest`.
- [x] 2.2 The Zuiddrecht set seeds the quarter board DqProcessAnalysis draws (about 15 complaint cases in the last full quarter, about 8 in the one before, Wachttijd balie +150 %), each with `klachtCategorie`, `afdeling`, `intakeChannel` and, for the closed ones, `endDate` and a finding.
  > Done 7 Dec 2026 (help-dossiq-2): `lib/Settings/example-sets/zuiddrecht.d/76-complaint-quarters.json`, 15 complaint cases received in the last full quarter (Wachttijd balie 5, Bejegening 3, Informatievoorziening 3, Niet tijdig handelen 2, Procedures 2; 11 handled, 4 at the hearing) and 8 in the one before (all handled; Wachttijd balie 2, so +150 %, the only category past the 50 % flag), each with `klachtCategorie`, `afdeling`, `intakeChannel`, a deadline 42 days after receipt and, when handled, `endDate` and a `finding` with its verdict. Dates are anchored to the quarter (`{{date:q-1+n}}`), which needs OpenRegister REQ-EXS-026 (openregister#13661) on the instance: merge this after that one.

## 3. Verification

- [ ] 3.1 Live: on an instance with the Zuiddrecht set, the process analysis page's complaint cards show the seeded quarter (live pass).

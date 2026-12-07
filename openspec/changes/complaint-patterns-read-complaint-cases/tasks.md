# Tasks: complaint-patterns-read-complaint-cases

## 1. The patterns read complaint cases

- [x] 1.1 `ComplaintCaseRows` reads a complaint case as the row `ComplaintPatternFigures` counts (received, category and department properties, channel, deadline) and a closed case as its disposition with the latest finding's verdict (`tests/Unit/Service/Complaint/ComplaintCaseRowsTest.php`).
- [x] 1.2 `ComplaintPatterns::forQuarter()` searches the case schema for `caseTypeIdentifier` `klacht-behandeling` on `startDate`, and the findings of the closed ones; the legacy complaint and disposition schemas are no longer read (`tests/Unit/Service/Complaint/ComplaintPatternsTest.php`).

## 2. Data that feeds the patterns

- [ ] 2.1 The carry-over (`recordImports` `klachten`) writes the legacy `involvedDepartment` as the case property `afdeling` and the category's name as `klachtCategorie`. Needs property definitions on `klacht-behandeling` (or a confirmed live check that an answer without a definition validates) and a name lookup for the `complaintCategory` reference.
- [ ] 2.2 The Zuiddrecht set seeds the quarter board DqProcessAnalysis draws (about 15 complaint cases in the last full quarter, about 8 in the one before, Wachttijd balie +150 %), each with `klachtCategorie`, `afdeling`, `intakeChannel` and, for the closed ones, `endDate` and a finding.

## 3. Verification

- [ ] 3.1 Live: on an instance with the Zuiddrecht set, the process analysis page's complaint cards show the seeded quarter (live pass).

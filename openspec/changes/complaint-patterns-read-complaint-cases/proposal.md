# Complaint patterns read complaint cases

## Why

`complaints-are-a-case-type` (archived 3 Dec) made a complaint a case of the shipped type `klacht-behandeling` and left the legacy `complaint` schema only as the source the upgrade carries into cases. The complaint half of the process analysis page (`GET /api/complaints/patterns`, `ComplaintPatterns` and `ComplaintPatternFigures`) still read that legacy schema, so on every instance past the carry-over its KPIs, the breakdowns per category, department, channel and month, and the system report stay empty: the Zuiddrecht set shows 0 complaints where board DqProcessAnalysis draws "Derde kwartaal 2026, 15 klachten" (found live by live-dossiq-4, 7 Dec 2026).

## What changes

- The patterns read the cases of the complaint case type (`caseTypeIdentifier` `klacht-behandeling`), filtered on `startDate`. A case gives: received = `startDate` (else `receivedAt`), category = case property `klachtCategorie`, department = case property `afdeling` (the properties board DqComplaints's Gegevens section reads), channel = `intakeChannel`, its own deadline = `deadline`.
- A case is handled once it has an `endDate`; the handling time runs from received to `endDate`, "within the Awb term" compares `endDate` with the case's deadline (else 42 days), and "upheld" takes the latest finding recorded on the case (`upheld` and `partly-upheld` count).
- The legacy `complaint` and `complaintDisposition` records are no longer read by the patterns: after the carry-over they would count a complaint twice.

## Impact

- `lib/Service/Complaint/ComplaintPatterns.php`, new `lib/Service/Complaint/ComplaintCaseRows.php`; `ComplaintPatternFigures` unchanged.
- Spec: `complaint-management` "The complaint patterns sit on the process analysis page" MODIFIED.
- Left open (tasks 2.x): the carry-over does not yet write `afdeling` or `klachtCategorie` (the legacy category is a reference to `complaintCategory`, and the case type declares no property definitions for either), and the Zuiddrecht set seeds one complaint case where the board draws a quarter of them.

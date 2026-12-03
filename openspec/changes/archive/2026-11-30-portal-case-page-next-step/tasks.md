# Tasks: portal-case-page-next-step

- [x] **T01**: `CitizenManifest::questionsCollection()` declares `caseField: case`; golden updated (REQ-PCN-001)
- [x] **T02**: `case.plannedDecisionDate` (format date, read-only) in `register.d/85-woo-dossier-shared.json`; `ApplicantTermNoteListener` writes the date part of `plannedEndDate` into it on every case save; `mijnZaken` projects it; unit tests (REQ-PCN-002)
- [x] **T03**: `caseType.portalStatusActions` (object of `{label, kind, target}`) in `register.d/76-portal-citizen-writes.json`, in the shape of portaliq's `portalCaseType` 0.3.0 (REQ-PCN-003)

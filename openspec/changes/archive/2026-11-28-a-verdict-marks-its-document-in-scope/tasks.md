# Tasks: a-verdict-marks-its-document-in-scope

- [x] 1.1 `DocumentRelevance::markInScopeWhereUnmarked()`: mark the unmarked documents among a set in scope, once per case read
  - Files: lib/Review/DocumentRelevance.php
- [x] 1.2 The assessment save marks the documents whose verdict it saved
  - Files: lib/Service/WOODocumentAssessmentService.php
- [x] 1.3 Tests: a verdict clears the document and only that one, an out-of-scope marking is kept, a refused verdict marks nothing
  - Test: tests/Unit/Service/WOODocumentAssessmentServiceTest.php
- [x] 1.4 Live: assess the document of a Woo request on the rehearsal instance and move the case to the next stage
  - Live 2026-11-28 on a sandbox Nextcloud 34 + MariaDB, OpenRegister main, dossiq development, through the handler's
    HTTP routes: a woo-verzoek (version 2) case taken on, one informatieobject linked through zaakinformatieobject.
    Before the verdict: review summary `relevance.unmarked: 1`, outstanding 1, and "Naar Besluit" answers 409
    `1 of 1 documents are still waiting for an assessment`. After `POST /woo/assessment` with `openbaar` (200):
    `relevance.inScope: 1, unmarked: 0`, outstanding 0, and "Naar Besluit" answers 200 with all three
    documentAssessment guards passed (gathered, assessed, redacted). The rehearsal's stuck case moves on.

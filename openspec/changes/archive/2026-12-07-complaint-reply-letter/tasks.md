# Tasks: complaint-reply-letter

## 1. Approval

- [x] 1.1 `findingApproval` on caseType and the approval fields on finding (`register.d/99-finding-approval-and-letter.json`, caseType 1.71.0, finding 1.1.0)
- [x] 1.2 `FindingOnCase`, `FindingApproval`, `FindingRefused`; `POST /api/cases/{caseId}/findings/{findingId}/approve` (`CaseFindingFollowUpController::approve`, openapi.json)
  - Test: tests/Unit/Service/Finding/FindingApprovalTest.php, tests/Unit/Controller/CaseFindingFollowUpControllerTest.php

## 2. Letter

- [x] 2.1 `findingLetter` on caseType; `CaseDocumentGenerationService::generateFromFilinqSlug()` (templateSlug + templateNamespace, caller-built data)
- [x] 2.2 `FindingLetter`; `POST /api/cases/{caseId}/findings/{findingId}/letter` (`CaseFindingFollowUpController::letter`, openapi.json)
  - Test: tests/Unit/Service/Finding/FindingLetterTest.php, tests/Unit/Service/CaseDocumentGenerationServiceTest.php

## 3. Card

- [x] 3.1 Overview section `actions` (`actionsOf` in src/utils/caseOverviewSections.js; buttons in CaseOverviewSections.vue; l10n)
  - Test: tests/vitest/caseOverviewSectionsActions.spec.js
- [x] 3.2 klacht-behandeling 1.16.0 declares `findingApproval` (coordinator), `findingLetter` (filinq antwoord-op-klacht, block complaint) and the Oordeel card's actions and rows

## 4. Live

- [x] 4.1 Live: on a complaint, record a verdict, approve it as the Klachtencoördinator, make the reply letter, and find the PDF under Documenten (needs filinq with #2711)
  - Done 7 Dec 2026 (helper-dossiq-5) on NC 34 + PostgreSQL 16 (php -S), OpenRegister main, dossiq development 67539171, filinq development 2223429, `occ dossiq:demo:seed`. API on complaint 2026-4835: the handler's approval answers 403 (no coordinator role; admin rights do not bypass it), the letter before approval 400 "The verdict is not approved yet.", the coordinator (bound as Klachtencoördinator) approves 200 (approvedByName Joris Vink), a second approval 400, the letter 201, a second letter 400. The PDF is filed under the case as an outgoing Brief and reads "Klachtnummer: 2026-4835", "Wij vinden uw klacht gegrond.", the explanation with its line break, the Nationale ombudsman and "Joris Vink". UI (Playwright) on complaint 2026-4838: recorded, Approve verdict enabled and Write reply letter disabled; after the coordinator approves, only Write reply letter, enabled; after clicking it, no buttons, and the rows Approved by Joris Vink and Letter made.
  - Seen on the way, not this change: on the seeded complaints (no assignedGroup) a coordinator bound by role cannot read the case (403 "You may not read this case."), so they need read access through the case's team or rights row; queued as a NOTE.

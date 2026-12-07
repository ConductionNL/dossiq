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

- [ ] 4.1 Live: on a complaint, record a verdict, approve it as the Klachtencoördinator, make the reply letter, and find the PDF under Documenten (needs filinq with #2711)

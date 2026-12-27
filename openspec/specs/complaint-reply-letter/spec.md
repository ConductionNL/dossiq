# complaint-reply-letter Specification

## Purpose
What follows a recorded finding is configuration on its case type: approval by a generic role on the case (`findingApproval`) and the letter that answers the verdict (`findingLetter`, a Filinq template by slug). The complaint type uses both for board DqComplaints, Oordeel and step 5 Antwoordbrief. Archived from change complaint-reply-letter.

## Requirements

### Requirement: A case type may ask for its findings to be approved by a role on the case (REQ-CRL-001)

A case type MAY declare `findingApproval.genericRole`. A finding on a case of that type SHALL be approved only by a person who holds that generic role on the case, and only once; the finding SHALL record who approved it and when. A case type that declares no approval SHALL refuse an approval as having nothing to approve.

#### Scenario: The complaints coordinator approves the verdict
@e2e exclude covered by tests/Unit/Service/Finding/FindingApprovalTest.php::testTheHolderOfTheNamedRoleApproves and tests/vitest/caseOverviewSectionsActions.spec.js::enables the letter once approved, and drops both once the letter is made (phpunit, vitest)

- **GIVEN** a complaint whose handler recorded the verdict Gegrond, and Joris Vink holds the Klachtencoördinator role (generic role coordinator) on it
- **WHEN** Joris approves the verdict
- **THEN** the finding records Joris as approver with the moment
- **AND** the Oordeel card shows "Goedgekeurd door" Joris and no longer offers "Oordeel goedkeuren"

#### Scenario: Someone without the role cannot approve
@e2e exclude covered by tests/Unit/Controller/CaseFindingFollowUpControllerTest.php::testApproveRefusalsAnswerWithTheirStatus (phpunit)

- **GIVEN** the same complaint
- **WHEN** the handler, who holds no coordinator role on it, approves the verdict
- **THEN** the request is refused with 403 and the finding stays unapproved

### Requirement: A case type may declare the letter that answers a finding (REQ-CRL-002)

A case type MAY declare `findingLetter` (a Filinq template by slug and namespace, the block it reads, and the case fields that fill each key). Writing the letter SHALL render that template with the block, the finding's verdict, label and motivation, today's date and the approver as signatory, and SHALL file it on the case as an outgoing letter. When the case type asks for approval the letter SHALL wait for it, and a finding SHALL get one letter.

#### Scenario: The handler writes the reply letter after approval
@e2e exclude covered by tests/Unit/Service/Finding/FindingLetterTest.php::testAnApprovedVerdictGetsItsLetter and tests/vitest/caseOverviewSectionsActions.spec.js::enables the letter once approved, and drops both once the letter is made (phpunit, vitest)

- **GIVEN** a complaint with an approved verdict
- **WHEN** the handler presses "Antwoordbrief maken" on the Oordeel card
- **THEN** filinq renders "Antwoord op klacht" from the complaint block (number, subject, verdict, explanation)
- **AND** the letter is filed under the case's documents and the card shows "Brief gemaakt"

#### Scenario: The letter waits for the approval
@e2e exclude covered by tests/Unit/Service/Finding/FindingLetterTest.php::testTheLetterWaitsForTheApproval and tests/vitest/caseOverviewSectionsActions.spec.js::offers approval for a recorded verdict and keeps the letter waiting (phpunit, vitest)

- **GIVEN** a complaint whose verdict is recorded but not approved
- **WHEN** the handler opens the Oordeel card
- **THEN** "Antwoordbrief maken" is drawn disabled, and a request to the letter endpoint is refused with "The verdict is not approved yet."

# woo-llm-anonymisation Specification

## Purpose
Help with finding personal data in Woo documents: deterministic rules that always apply, LLM-assisted detection that fails closed, and redaction proposals that a person reviews before anything is handed on, each call audited and authorised as a case change. Created by change woo-llm-anonymisation.

## Requirements

### Requirement: Deterministic PII spans are exposed, not just scrubbed
The system MUST provide a method returning the existing PII regex pattern
set's matches as position-addressable spans (`{start, end, category, text}`)
rather than only scrubbing them in place.

#### Scenario: Text containing a BSN-shaped number is scanned
@e2e exclude covered by tests/Unit/Service/AiServicePiiDetectionTest.php::testDetectsBsn (phpunit)
- **GIVEN** text containing a 9-digit number
- **WHEN** `AiService::detectDeterministicPiiSpans()` is called
- **THEN** the system MUST return a span with `category: 'bsn'` and correct
  `start`/`end` offsets into the input text

### Requirement: The deterministic rules floor is never removable by the LLM layer
The system MUST guarantee that every span detected by the deterministic
rules floor is present, unchanged, in the final merged redaction proposal —
regardless of what an LLM-assisted layer returns, fails to return, or
appears to contradict.

#### Scenario: The LLM-assisted layer returns no spans at all
@e2e exclude covered by tests/Unit/Service/Redaction/AnonymisationAssistTest.php::testAnEmptyLlmAnswerKeepsBothRuleSpans (phpunit; no UI)
- **GIVEN** the deterministic rules floor detected 2 spans for a document
- **WHEN** Hermiq's detection call returns an empty spans array
- **THEN** the merged proposal MUST still contain both original rule spans,
  unchanged

#### Scenario: The LLM-assisted layer returns a span overlapping a rule span
@e2e exclude covered by tests/Unit/Service/Redaction/AnonymisationAssistTest.php::testAnOverlappingLlmSpanLeavesTheRuleSpanUnchanged (phpunit; no UI)
- **GIVEN** the deterministic rules floor detected a `bsn` span at `[0,9)`
- **WHEN** Hermiq's detection call returns a different, overlapping span at
  the same general location
- **THEN** the merged proposal MUST still contain the original rule span at
  `[0,9)`, unchanged, alongside the LLM span

### Requirement: LLM-assisted detection is fail-closed
The system MUST NOT let any failure of the LLM-assisted layer (Hermiq
unavailable, misconfigured service account, transport failure, guardrail
block, or malformed model output) block, error, or return a partial result
from a redaction-proposal request — it MUST degrade to a rules-only
proposal with a clear signal (`llmAvailable`, `llmError`).

#### Scenario: Hermiq is unavailable
@e2e exclude covered by tests/Unit/Service/Redaction/AnonymisationAssistTest.php::testFeatureGateAbsentReturnsRulesOnly and tests/Unit/Service/Redaction/RulesFloorProposalTest.php::testWithoutTheAssistantTheRulesAreTheProposal (phpunit)
- **GIVEN** Hermiq is not installed/enabled on this instance
- **WHEN** a redaction proposal is requested for an assessed document
- **THEN** the system MUST return a proposal containing only the
  deterministic rule spans, with `source: 'rules_only'` and
  `llmAvailable: false`

#### Scenario: Hermiq's detection call fails
@e2e exclude covered by tests/Unit/Service/Redaction/AnonymisationAssistTest.php::testHermiqFailureFallsBackToRulesOnly and tests/Unit/Service/Redaction/RulesFloorProposalTest.php::testAFailingAssistantFallsBackToTheRules (phpunit)
- **GIVEN** Hermiq is available but the detect-pii call raises a coded
  failure (any HTTP status)
- **WHEN** a redaction proposal is requested
- **THEN** the system MUST return a proposal containing only the
  deterministic rule spans, with `source: 'rules_only_fallback'` and a
  non-empty `llmError`
- **AND** the document's assessment MUST NOT be marked anything other than
  `pending_review`

### Requirement: Redaction proposals require explicit human review before any hand-off

The system MUST NOT treat a redaction proposal's spans as approved without an explicit, authenticated reviewer decision of `approve` on a proposal currently in `pending_review` status. Approving or rejecting a proposal MUST NOT write a redacted copy: the copy is written by the redaction step after an officer checked the passages filinq acts on (document-redaction REQ-DRD-002), which takes Hermiq's spans as passages of its own.


#### Scenario: A proposal is generated but never reviewed
@e2e exclude covered in part by tests/Unit/Service/Redaction/AnonymisationAssistTest.php::testFeatureGateAbsentReturnsRulesOnly and testHermiqFailureFallsBackToRulesOnly (a generated proposal comes back with status `pending_review`, and only a recorded review decision, `testApproveRecordsTheReviewedSpans` and `testRejectRecordsNoApprovedSpans`, produces approved spans) (phpunit); no test asserts that no redacted copy is written, because proposeSpans has no writer to call

- **GIVEN** a `pending_review` redaction proposal exists for a document
- **WHEN** no review decision has been recorded
- **THEN** its spans MUST NOT be treated as approved
- **AND** no redacted copy MUST be written for that document as a result of this feature

#### Scenario: A reviewer approves a proposal
@e2e exclude covered by tests/Unit/Service/Redaction/AnonymisationAssistTest.php::testApproveRecordsTheReviewedSpans (phpunit: the proposal is marked approved with its spans, the reviewer and the time; the assist writes no redacted copy)

- **GIVEN** a `pending_review` redaction proposal
- **WHEN** an authorized reviewer calls the review endpoint with `decision: 'approve'`
- **THEN** the system MUST mark the proposal `approved` and record the approved spans, the reviewer and the timestamp
- **AND** no redacted copy MUST be written

#### Scenario: A reviewer rejects a proposal
@e2e exclude covered by tests/Unit/Service/Redaction/AnonymisationAssistTest.php::testRejectRecordsNoApprovedSpans (phpunit)

- **GIVEN** a `pending_review` redaction proposal
- **WHEN** an authorized reviewer calls the review endpoint with `decision: 'reject'`
- **THEN** the system MUST mark the proposal `rejected` with no approved spans

#### Scenario: A decision is attempted on a document with no pending proposal
@e2e exclude covered by tests/Unit/Service/Redaction/AnonymisationAssistTest.php::testReviewProposalThrowsWhenNoPendingProposal and tests/Unit/Service/Redaction/AnonymisationAssistTest.php::testAReviewedProposalIsNotReviewedAgain (phpunit)

- **GIVEN** a document with no `pending_review` redaction proposal (never requested, or already reviewed)
- **WHEN** a review decision is submitted
- **THEN** the system MUST reject the request and MUST NOT change the document's assessment

### Requirement: Every redaction-proposal call is audited
The system MUST record one audit entry (via the existing `AiService` audit
sink) for every `proposeSpans()` call, regardless of outcome, without
recording the raw document text verbatim.

#### Scenario: A redaction proposal is requested
@e2e exclude covered by tests/Unit/Service/Redaction/AnonymisationAssistTest.php::testEveryProposalCallRecordsAuditEntry (phpunit)
- **GIVEN** any valid `proposeSpans()` call (success, rules-only, or
  fail-closed fallback)
- **WHEN** it completes
- **THEN** the system MUST have recorded exactly one `type: 'anonymisation'`
  audit entry via `AiService::recordAssistantAuditEntry()`
- **AND** the entry's `prompt` field MUST NOT contain the submitted document
  text verbatim

### Requirement: Redaction-proposal endpoints reuse the existing case-mutation authorization
The system MUST gate both the proposal and review endpoints behind the SAME
per-case mutation authorization check every other WOO assessment-mutating
endpoint uses.

#### Scenario: A non-admin, non-group user requests a redaction proposal
@e2e exclude covered by tests/Unit/Controller/AssessedCaseControllerTest.php::testProposeRedactionEnforcesCaseMutationAuthorization (phpunit)
- **GIVEN** a user who is not an admin and not a member of
  `procest-gebruikers`
- **WHEN** they call the redaction-proposal endpoint for a case
- **THEN** the system MUST reject the request with a forbidden error and
  MUST NOT call the underlying assist service

### Requirement: Redaction assistance requires an existing document assessment
The system MUST reject a redaction-proposal request for a document that has
not yet received a disclosure-classification assessment.

#### Scenario: A proposal is requested before the document is assessed
@e2e exclude covered by tests/Unit/Service/Redaction/AnonymisationAssistTest.php::testUnassessedDocumentIsRejected (phpunit)
- **GIVEN** a document with no wooAssessment record for the given case
- **WHEN** a redaction proposal is requested
- **THEN** the system MUST reject the request and MUST NOT create a
  redaction proposal

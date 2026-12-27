---
status: done
status-note: Synced 2026-11-28 from the archived change a-verdict-marks-its-document-in-scope, and 2026-12-03 from the archived change woo-review-triage (REQ-WRT-001 to 005, REQ-WRS-001 to 003); code merged on development and run live.
---
# document-review Specification

## Purpose
Document review is a generic capability of dossiq core: any case type switches it on with `documentReview.enabled`, and a document of such a case counts as outstanding until it is marked and assessed. No class, schema or route of this capability is named after a procedure.

## Requirements

### Requirement: A verdict on an unmarked document marks it in scope (REQ-WRT-006)

When a verdict on a document is saved and that document's relevance is `unmarked`, its `documentReview` SHALL be set to `in-scope` with `relevanceSource` `reviewer`, `markedBy` the person who gave the verdict and `markedAt` the moment of saving. A document already marked `in-scope` or `out-of-scope` SHALL keep its marking. A verdict that is refused SHALL mark nothing.

#### Scenario: Assessing the only document opens the next step
@e2e exclude covered by tests/Unit/Review/DocumentAssessmentsTest.php::testAVerdictMarksAnUnmarkedDocumentInScope (phpunit)

- **GIVEN** a case with document review enabled and two unmarked documents without a verdict
- **WHEN** a handler saves the verdict `openbaar` on the first
- **THEN** the first document is marked `in-scope` by that handler
- **AND** the outstanding list holds only the second document

#### Scenario: An out-of-scope document stays out of scope
@e2e exclude covered by tests/Unit/Review/DocumentAssessmentsTest.php::testAVerdictKeepsAnOutOfScopeMarking (phpunit)

- **GIVEN** a document a reviewer marked `out-of-scope`
- **WHEN** a verdict is saved on it
- **THEN** its relevance is still `out-of-scope`, marked by that reviewer

### Requirement: Relevance is marked apart from the verdict, and reported (REQ-WRT-001)

Each document on a case whose case type enables document review SHALL have one `documentReview`
with `case`, `documentRef`, `relevance` (`unmarked`, `in-scope`, `out-of-scope`), `relevanceSource`
(`reviewer` or `rule`), `rule` (when a rule decided), `markedBy`, `markedAt`, `batch`, `depth`,
`pageCount`, `pagesRequired` and `pagesSeen`. Only `in-scope` documents SHALL need a verdict. The
outstanding list of the case SHALL hold in-scope documents without a verdict and unmarked documents,
and SHALL NOT hold out-of-scope ones. GET `/api/cases/{id}/review/summary` SHALL report
`{unmarked, inScope, outOfScope}` beside the verdict counts. POST
`/api/cases/{id}/review/documents/{documentRef}/relevance` with `{relevance}` marks one document,
behind the case mutation guard.

#### Scenario: Out of scope needs no verdict, and both counts are reported
@e2e exclude covered in part by tests/Unit/Review/ReviewSummaryTest.php::testCountsKnownVerdictsOnTheCasesDocumentsOnly and tests/Unit/Review/DocumentRelevanceTest.php::testOutstandingCountsReviewsTheCallerCannotRead (phpunit): the summary counts the verdicts of the case's own documents, and the outstanding count covers reviews the caller cannot read. Not asserted: the scenario's own ten-document example
- **GIVEN** a case with document review enabled and 10 documents: 6 marked in scope, 3 out of scope, 1 unmarked, and 4 in-scope ones with a verdict
- **WHEN** the case summary is read
- **THEN** it SHALL report `inScope` 6, `outOfScope` 3, `unmarked` 1 and verdicts for 4
- **AND** the outstanding list SHALL hold the 2 in-scope documents without a verdict and the unmarked one

### Requirement: Rules mark documents without opening them, visibly (REQ-WRT-002)

A case SHALL hold `triageRule` objects with `name`, `conditions` (all of: `custodian`,
`sourceSystem`, `mimeType`, `dateFrom`, `dateTo`, `senderDomain`, `textContains`,
`textNotContains`), `effect` (`in-scope` or `out-of-scope`), `order` and `active`. POST
`/api/cases/{id}/review/triage/apply` SHALL evaluate the active rules in order on every `unmarked`
document, mark the first match with its effect, set `relevanceSource` `rule` and `rule`, and answer
the count per rule. A rule SHALL NOT change a document a reviewer marked. A reviewer MAY change a
rule's marking; the review SHALL then hold `relevanceSource` `reviewer` and `overturnedRule`. The case
page SHALL list the rules with their conditions and the number of documents each decided. The
conditions `custodian` and `sourceSystem` read the document's provenance on the case
(`document-provenance`, REQ-DPV-001); `senderDomain` and the mail date read `provenance.mail`
(REQ-WRR-003); `mimeType` and the creation date read the document record; the text conditions read
the text OpenRegister already extracted. A document that lacks the fact a condition reads SHALL NOT
match that condition, and a condition on a field outside this list SHALL be refused when the rule is
saved, not silently ignored. Creating a rule SHALL reconcile the case's reviewer access in the same
request (`case-reviewer-access`, REQ-CRA-002).

#### Scenario: A rule sets aside newsletters
@e2e exclude covered in part by tests/Unit/Review/RuleMarkingsTest.php::testARuleMarksAReviewWithItsEffectAndName and ::testEachRuleIsListedWithWhatItDecidedAndWhatWasOverturned (phpunit): a rule marks a review with its effect and its name. Not asserted: the sender-domain match over five mails or that none was opened
- **GIVEN** a rule "Nieuwsbrieven" with `senderDomain` "nieuwsbrief.example.nl" and effect `out-of-scope`, and 5 unmarked mails from that domain
- **WHEN** the handler applies the rules
- **THEN** the 5 mails SHALL be `out-of-scope` with `rule` naming "Nieuwsbrieven", and none was opened

#### Scenario: A reviewer overturns a rule
@e2e exclude covered in part by tests/Unit/Review/RuleMarkingsTest.php::testEachRuleIsListedWithWhatItDecidedAndWhatWasOverturned (phpunit): a rule is listed with what it decided and what a reviewer overturned. Not asserted: that applying the rules again leaves the overturned mail in scope
- **GIVEN** a mail marked out of scope by "Nieuwsbrieven"
- **WHEN** a reviewer marks it in scope
- **THEN** it SHALL be `in-scope` with `relevanceSource` `reviewer` and `overturnedRule` "Nieuwsbrieven"
- **AND** applying the rules again SHALL leave it in scope

#### Scenario: A rule takes a custodian from the provenance
@e2e exclude covered by tests/Unit/Review/TriageRulesTest.php::testARuleTakesACustodianFromTheProvenanceAndNeedsTheText (phpunit)
- **GIVEN** a rule "Mail van de projectleider" with `custodian` "A. de Wit" and `textContains` "fietspad", effect `in-scope`
- **AND** two unmarked documents whose provenance names custodian "A. de Wit", one whose extracted text mentions the fietspad and one without extracted text
- **WHEN** the handler applies the rules
- **THEN** only the first SHALL be `in-scope` with `rule` "Mail van de projectleider"

### Requirement: Batches are assigned to named reviewers before any verdict (REQ-WRT-003)

POST `/api/cases/{id}/review/batches` SHALL create a `reviewBatch` with `name`, `documents` (a list,
or a filter), and `assignee` (a Nextcloud user). The filter takes `rule` from the review and
`custodian`, `sourceSystem` and `source` from the document's provenance on the case (REQ-DPV-002);
every field of the filter SHALL hold, and a field outside these SHALL be refused with
`review-batch-filter-unknown`. It SHALL write the batch on each listed review, SHALL create a dossiq
task on the case assigned to that reviewer, naming the batch, and SHALL then reconcile the case's
reviewer access in the same request (REQ-CRA-002), a recall sample batch included. A document SHALL be in at most one open batch; a
recall sample batch (REQ-WRS-002) does not count. The batch, its assignee and its progress (with a
verdict, of total) SHALL be visible on the case before any verdict is made, through GET
`/api/cases/{id}/review/batches`. A reviewer the register does not admit (REQ-CRA-009) SHALL be
refused with `review-batch-assignee-no-access` (422) before anything is written: no batch, no task,
and for a recall sample no sample.

#### Scenario: A reviewer outside the staff group is refused
@e2e exclude covered by tests/Unit/Review/ReviewBatchesTest.php::testAReviewerOutsideTheStaffGroupIsRefused (phpunit)
- **GIVEN** a Nextcloud user who is no administrator and no member of `dossiq-medewerkers`
- **WHEN** the handler creates a batch for them
- **THEN** the create SHALL be refused with `review-batch-assignee-no-access`, and no batch and no task SHALL exist

#### Scenario: Two batches for two reviewers
@e2e exclude covered in part by tests/Unit/Review/ReviewBatchesTest.php::testEachBatchGetsATaskForItsReviewer and ::testTheBatchesListShowsProgress (phpunit): each batch gets a task for its own reviewer and the list shows each batch's progress. Not asserted: the 25 and 15 document example
- **GIVEN** 40 in-scope documents
- **WHEN** the handler creates batch "Mail 2025" with 25 documents for reviewer A and batch "Notities" with 15 for reviewer B
- **THEN** A and B SHALL each have a task naming their batch, and the case SHALL show both batches at 0 of 25 and 0 of 15

#### Scenario: A document cannot be in two open batches
@e2e exclude covered by tests/Unit/Review/ReviewBatchesTest.php::testADocumentCannotBeInTwoOpenBatches and ::testAClosedBatchReleasesItsDocuments (phpunit)
- **GIVEN** a document in batch "Mail 2025"
- **WHEN** the handler adds it to another batch
- **THEN** the add SHALL be refused, naming the batch it is in

#### Scenario: A batch by custodian
@e2e exclude covered by tests/Unit/Review/ReviewBatchesTest.php::testABatchByCustodianTakesThatCustodiansDocuments (phpunit)
- **GIVEN** three collected documents, two whose provenance names custodian "A. de Wit" and one "B. Smit"
- **WHEN** the handler creates a batch with filter `custodian` "A. de Wit" for reviewer A
- **THEN** the batch SHALL hold the two documents of A. de Wit and record the filter
- **AND** the case's reviewer access SHALL be reconciled before the answer

### Requirement: Review depth is set per document type on the case type, and recorded (REQ-WRT-004)

The case type's `documentReview.reviewDepth` SHALL map a document type (the informatieobjecttype,
or a mime class when there is none) to `{mode: 'every-page'|'sample', sampleSize}`, with
`every-page` as the default for any type it does not name. When a batch is created, each review
SHALL get `depth` (the mode and size that applied) and `pagesRequired`: every page for
`every-page`, or the sampled page numbers, drawn once with a recorded seed, for `sample`. Because
the depth is case-type configuration, it is versioned and copied with the case type.

#### Scenario: Sampling large spreadsheet exports
@e2e exclude covered in part by tests/Unit/Review/ReviewDepthTest.php::testASampleDrawsItsSizeWithARecordedSeed, ::testTheSameSeedDrawsTheSamePages and ::testShortAndUnknownDocuments (phpunit) and tests/Unit/Review/ReviewBatchesTest.php::testTheBatchRecordsTheDepthPerReview: a sample draws its size with a recorded seed, and a short or unknown document takes every page. Not asserted: the 200-page export and 3-page letter of the scenario
- **GIVEN** a case type whose review depth is `sample` with size 5 for type "export", and a 200-page export in a new batch
- **WHEN** the batch is created
- **THEN** that review SHALL record depth `sample` 5 and five `pagesRequired` with the seed
- **AND** a 3-page letter in the same batch SHALL record `every-page` and pages 1 to 3

### Requirement: Nothing is decided or published before the required pages are seen (REQ-WRT-005)

The review viewer SHALL report the pages a reviewer displayed to POST
`/api/cases/{id}/review/documents/{documentRef}/pages-seen` with `{pages: [...], pageCount}`, which
SHALL add them to `pagesSeen` with the reviewer and time, behind the case read guard (seeing is
reading). Each page SHALL be reported once per viewing. A verdict on an in-scope document SHALL be
refused, through the case type's bulk route and through a direct OpenRegister write, while any of
its `pagesRequired` is not in `pagesSeen`. Every closing step of the case type SHALL refuse with 409
while any in-scope document has unseen required pages, naming the documents and pages.

#### Scenario: A verdict set without opening is refused
@e2e exclude covered in part by tests/Unit/Review/PagesSeenTest.php::testAVerdictIsRefusedNamingTheUnseenPages (phpunit): a verdict on a document with unseen required pages is refused naming them ("Open these pages before giving a verdict: 7."). Not asserted: that the refusal reaches a direct OpenRegister write
- **GIVEN** an in-scope 3-page document with no pages seen
- **WHEN** a handler writes its verdict through the OpenRegister API
- **THEN** the write SHALL be refused, naming the unseen pages 1 to 3

#### Scenario: The closing step waits for the last page
@e2e exclude covered by tests/Unit/Review/PagesSeenTest.php::testTheDecisionWaitsForTheLastPage and ::testTheDecisionWaitsForPagesOnReviewsTheCallerCannotRead (phpunit): the closing step is refused with 409 and the rule `review-pages-unseen` until the last page is seen
- **GIVEN** every in-scope document with a verdict, but page 7 of one document unseen
- **WHEN** the handler runs a closing step
- **THEN** it SHALL answer 409 naming that document and page 7

#### Scenario: The viewer reports each displayed page once
@e2e exclude covered by tests/vitest/pagedDocumentViewer.spec.js::testEachDisplayedPageIsReportedOnce (vitest) and tests/Unit/Review/PagesSeenTest.php::testRecordingAppendsOncePerReviewerAndPage (phpunit)
- **GIVEN** a reviewer who opens a 3-page document in the review viewer and pages through it twice
- **WHEN** the pages are displayed
- **THEN** the viewer SHALL report pages 1, 2 and 3 once each, with the page count

### Requirement: A stopping rule is declared before review and then fixed (REQ-WRS-001)

A case SHALL hold at most one `stoppingRule` with `targetRecall` (between 0.5 and 0.99),
`confidence` (0.90, 0.95 or 0.99), `declaredBy` and `declaredAt`, declared through POST
`/api/cases/{id}/review/stopping-rule` behind the case mutation guard. It SHALL be declarable only
while no `documentReview` of the case has `relevance` other than `unmarked`. Once any document is
marked, the route and every direct update or delete of the rule SHALL be refused with the sentence
that a stopping rule is declared before review. A case without a declared rule SHALL show that no
stopping rule was declared, and SHALL never record one as met.

#### Scenario: Declared in advance
@e2e exclude covered by tests/Unit/Review/StoppingRulesTest.php::testARuleIsDeclaredBeforeReview (phpunit)
- **GIVEN** a case with no document marked yet
- **WHEN** the handler declares target recall 0.80 at confidence 0.95
- **THEN** the rule SHALL be stored with the handler and the time

#### Scenario: Not changeable once review started
@e2e exclude covered by tests/Unit/Review/StoppingRulesTest.php::testARuleCannotChangeOnceReviewStarted and tests/Unit/Listener/StoppingRuleGuardTest.php::testARuleCannotChangeOnceReviewStarted (phpunit)
- **GIVEN** a declared rule and one document marked in scope
- **WHEN** the handler tries to lower the target to 0.70
- **THEN** the change SHALL be refused and the rule SHALL stay 0.80

### Requirement: The recall is estimated from an elusion sample, with its uncertainty (REQ-WRS-002)

POST `/api/cases/{id}/review/recall/samples` with `{size, assignee}` SHALL draw a simple random
sample of that size from the case's null set (documents `out-of-scope` or `unmarked`) with a stored
seed, SHALL store it as a `recallSample` with `seed`, `drawnAt`, `nullSetSize` (N), `found` at the
time of drawing, and the sampled documents, and SHALL create a sample batch for review. POST
`/api/cases/{id}/review/recall/samples/{sampleId}/judgements` with `{documentRef, inScope}` SHALL
judge one sampled document in or out of scope in the sample, without changing its marking in the
review. When every sampled document is judged, dossiq SHALL compute and store `k`, `elusionRate`,
`elusionUpper` (the one-sided Clopper-Pearson bound at the rule's confidence, or 0.95 without a
rule), `recallEstimate` and `recallLowerBound` as the method in the `woo-review-recall-and-stopping`
proposal defines them, rounded to four decimals. GET `/api/cases/{id}/review/recall` SHALL answer
the rule and every sample, each estimate with n, k, N, found, the confidence and the date. A sample
with judgements outstanding SHALL show its progress and no estimate.

#### Scenario: Few relevant documents in the null set
@e2e exclude covered by tests/Unit/Review/RecallEstimatorTest.php::testTheFixtureWithTwoInScope and tests/Unit/Review/RecallSamplesTest.php::testTheLastJudgementEstimatesAtTheRulesConfidence (phpunit): found 400, null set 1600, sample 200 with 2 in scope gives 0.9615 and a lower bound of 0.8892, and the last judgement stores them
- **GIVEN** found 400 and a null set of 1600, and a sample of 200 with 2 judged in scope
- **WHEN** the last sampled document is judged
- **THEN** `recallEstimate` SHALL be 0.9615 and `recallLowerBound` at 0.95 SHALL be 0.8892

#### Scenario: More relevant documents in the null set
@e2e exclude covered in part by tests/Unit/Review/RecallEstimatorTest.php::testTheFixtureWithTenInScope (phpunit): the same counts with 10 in scope give 0.8333 and a lower bound of 0.75. Not tested: that the last judgement of such a sample stores them, which the 2-in-scope scenario's test does
- **GIVEN** the same counts and 10 judged in scope
- **WHEN** the estimate is computed
- **THEN** `recallEstimate` SHALL be 0.8333 and `recallLowerBound` SHALL be 0.7500

#### Scenario: No estimate before the sample is judged
@e2e exclude covered by tests/Unit/Review/RecallSamplesTest.php::testNoEstimateUntilEveryDocumentIsJudged (phpunit)
- **GIVEN** a sample of 200 with 150 judged
- **WHEN** the case is read
- **THEN** it SHALL show the sample as in progress, 150 of 200, and no estimate

### Requirement: Meeting the stopping rule is recorded (REQ-WRS-003)

When an estimate's `recallLowerBound` at the declared confidence is at least `targetRecall`, dossiq
SHALL write one entry with action `dossiq.review.stopping-rule-met` on OpenRegister's audit trail of
the case, with the rule, the sample, the estimate, the lower bound and the time, SHALL stamp the
sample's `stoppingRuleMetAt`, and SHALL add an internal timeline entry of kind `stopregel-gehaald`
saying the stopping rule was met with those numbers. An estimate below the target SHALL record
nothing and the case SHALL show the gap. A rule SHALL be recorded as met at most once per sample.

#### Scenario: Met
@e2e exclude covered by tests/Unit/Review/StoppingRuleMetTest.php::testMeetingTheRuleIsRecorded (phpunit): a lower bound of 0.8892 against 0.80 writes the audit entry with the rule, the sample and the bound, and the internal timeline entry
- **GIVEN** a rule of 0.80 at 0.95 and the first scenario's sample
- **WHEN** the estimate is computed
- **THEN** a `dossiq.review.stopping-rule-met` entry SHALL exist with lower bound 0.8892 and target 0.80, and the timeline SHALL say the stopping rule was met

#### Scenario: Not met
@e2e exclude covered by tests/Unit/Review/StoppingRuleMetTest.php::testBelowTheTargetOrWithoutARuleNothingIsRecorded (phpunit): a lower bound of 0.75 against 0.80 records nothing, and neither does a case without a rule
- **GIVEN** the same rule and the second scenario's sample
- **WHEN** the estimate is computed
- **THEN** no `dossiq.review.stopping-rule-met` entry SHALL exist and the case SHALL show 0.7500 against 0.80

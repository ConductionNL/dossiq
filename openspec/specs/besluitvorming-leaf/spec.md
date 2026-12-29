# besluitvorming-leaf Specification

## Purpose

dossiq shows decidesk's Besluitvorming on the case page instead of building a
second one. The surface arrives as an OpenRegister integration leaf. The
standalone Besluitvorming navigation and its agenda and meeting pages are retired:
decidiq owns them (`decision-making-surface`).

## Requirements

### Requirement: REQ-BVL-001 — The case-detail page MUST surface decidesk's Besluitvorming as an OR integration leaf

The dossiq `CaseDetail` page MUST surface decidesk's decision-making via the shared OpenRegister integration registry leaf `decidesk-decisions` as a sidebar tab labelled "Besluitvorming". dossiq MUST resolve the registered provider's tab component from `window.OCA.OpenRegister.integrations` at render time and forward the case's `{ register, schema, objectId }` context. dossiq MUST NOT re-implement the decision list, create, or open-in-decidesk behaviour — it only references the registry id (ADR-019 / ADR-022).

#### Scenario: Besluitvorming tab appears on the case detail

- GIVEN the decidesk app is enabled and its decisions leaf is registered on the OR integration registry
- WHEN the user opens a dossiq case detail page
- THEN a "Besluitvorming" tab is shown in the case sidebar tab strip

#### Scenario: The leaf reads decisions linked to the case

- GIVEN the "Besluitvorming" tab is open on a case detail
- WHEN the leaf loads
- THEN it lists the decidesk proposals/advice/decisions whose `subjectId` matches the case uuid (read path), using the `{ register, schema, objectId }` context forwarded by dossiq

#### Scenario: Graceful fallback when decidesk's leaf is absent

- GIVEN the decidesk decisions leaf is NOT registered on the OR integration registry
- WHEN the user opens the "Besluitvorming" tab on a case detail
- THEN a quiet "Besluitvorming unavailable" notice is shown instead of a broken tab

### Requirement: REQ-BVL-002 — The standalone Besluitvorming nav and its agenda pages MUST be retired

The `Voorstellen`, `Advies` (`Advice`) and `Agenda` (`BesluitvormingAgenda`) top-level navigation entries and the `BesluitvormingGroup` group MUST NOT appear in the dossiq left navigation. The agenda compiler (`/besluitvorming/agenda`) and the meeting detail (`/besluitvorming/vergaderingen/:id`) are not routed: decidiq owns agenda-building and meetings and surfaces them on the case through the `decidesk-decisions` leaf (`decision-making-surface`, "Procest hosts no decision-making pages"). The `voorstel` / `adviceRequestRecord` schemas and their data MUST remain intact; an advice request keeps its detail page (`/advice/:id`), which links and notifications open.

This replaces the earlier wording ("while its pages stay routable"), which D1 of the archived `page-topology-cleanup` change superseded when it deleted the agenda routes.

#### Scenario: Besluitvorming nav entries are gone
@e2e exclude covered by tests/Unit/Architecture/RetiredNavEntriesStayGoneTest.php::testTheBesluitvormingEntriesAreGone (phpunit)

- GIVEN the user opens the dossiq app
- WHEN the sidebar navigation renders
- THEN no "Voorstellen", "Advies", "Agenda" or "Besluitvorming" group entries appear in the navigation

#### Scenario: The retired agenda pages are not routed

- GIVEN the Besluitvorming nav has been retired
- WHEN the user navigates directly to `/besluitvorming/agenda` or `/besluitvorming/vergaderingen/:id`
- THEN no agenda compiler or meeting view renders and the router falls through to the app root

#### Scenario: An advice request still opens by deep link
@e2e exclude covered by tests/Unit/Architecture/RetiredNavEntriesStayGoneTest.php::testTheAdviceDeepLinkStillOpensTheAdviceRequestDetail (phpunit)

- GIVEN an `adviceRequestRecord` record exists
- WHEN the user opens `/advice/{id}`
- THEN the advice request detail page renders

### Requirement: REQ-BVL-003 — The voorstel → decidesk migration MUST reuse the existing delegation repair step

The migration of dossiq `voorstel` records into decidesk's decision model MUST be performed by the existing `dossiq-delegate-remaining-decisions-to-decidesk` mechanism (`AdviceDelegationService::raiseVoorstelBesluit` invoked from `LinkInFlightRemainingDecisionsRepair`), which raises a decidesk Decision with `subjectId = voorstel.uuid`, `externalReference = case`, `subjectLabel = onderwerp`, and records the `decisionRef` back on the voorstel. This change MUST NOT introduce a second migration mechanism, MUST NOT drop data (terminal/already-linked records are kept), and MUST be idempotent.

#### Scenario: Migration delegates to the existing repair step
@e2e exclude covered by tests/Unit/Repair/LinkInFlightRemainingDecisionsLinkingTest.php::testEachOpenRecordRaisesItsDecisionAndStoresTheReference (phpunit)

- GIVEN dossiq `objectionDecision`, `adviceRequestRecord` and `consultation` records exist that are not yet linked to a decidesk Decision and are not in a terminal status
- WHEN `LinkInFlightRemainingDecisionsRepair` runs (on `occ upgrade`)
- THEN each is linked forward to a decidesk Decision through its delegation service (`raiseBezwaarDecision` or `raiseAdviceDecision`) and its `decisionRef` is persisted, without dropping any field of the stored record

#### Scenario: Migration warns and skips when the decidesk write path is unavailable
@e2e exclude covered by tests/Unit/Repair/LinkInFlightRemainingDecisionsLinkingTest.php::testAnUnavailableLeafCountsAsAnErrorAndMovesOn (phpunit)

- GIVEN the decidesk decision write path is unavailable (e.g. the `decisionType: format: uuid` 422 caveat)
- WHEN the repair step attempts to link a record
- THEN it warns and skips that record rather than failing the migration, leaving the record intact for a later re-run

### Requirement: REQ-BVL-004 A document on a case carries decidiq's approval chain

dossiq SHALL surface decidiq's `decidiq-approval-chain` render-surface leaf on
the document record a file row resolves to, forwarding that record's
`{ register, schema, objectId }` as the integration context. The wrapper SHALL
resolve the leaf from `window.OCA.OpenRegister.integrations` at render time
and SHALL support both render modes the registry carries, the component mode
and the mount mode, the same way the decisions leaf is consumed today.

dossiq SHALL NOT re-implement the route, the steps, the actions or the
reasons. Holding a route, approving and rejecting SHALL run through decidiq's
own service, and dossiq SHALL read.

When decidiq is not installed, or its leaf is absent from the registry, the
surface SHALL render a notice saying so and SHALL NOT render an empty
timeline. An empty timeline reads as "nobody has approved anything", which is
a claim about the document that nobody made.

**Feature tier**: MVP

#### Scenario: A reviewer works the route from the case

- **GIVEN** a case whose concept letter is held in a route of three reviewers, and the signed-in user is the current actor
- **WHEN** the user opens that document from the Files tab
- **THEN** the approval chain SHALL show the current step, its due date, and approve and reject
- **AND** approving SHALL advance the route to the next actor

#### Scenario: Somebody who is not the current actor sees the timeline only
@e2e tests/e2e/approval-chain-on-the-document.spec.ts

- **GIVEN** a document in a route whose current step belongs to somebody else
- **WHEN** a colleague opens it
- **THEN** the timeline SHALL show every action taken so far with its reason
- **AND** no approve or reject action SHALL be offered

#### Scenario: decidiq is not installed
@e2e tests/e2e/approval-chain-on-the-document.spec.ts

- **GIVEN** an instance running dossiq without decidiq
- **WHEN** a handler opens a document
- **THEN** the surface SHALL say the approval chain is unavailable
- **AND** the rest of the document properties SHALL render normally

### Requirement: REQ-BVL-005 The case list of files says what is waiting on somebody

The Files tab of a case SHALL show, per document that is in a route, that it
is in one and which step it is on. A handler SHALL NOT have to open each
document to find out which of them is waiting on them.

The marker SHALL be a read of decidiq's route state and SHALL NOT be a stored
copy on the document. A copy would be written once and would then disagree
with the route the first time somebody approves from decidiq's own page.

**Feature tier**: MVP

#### Scenario: A document in a route is marked in the list
@e2e tests/e2e/approval-chain-on-the-document.spec.ts

- **GIVEN** a case with four documents, one of them held in a route at step two of three
- **WHEN** the handler opens the Files tab
- **THEN** that row SHALL show it is in an approval chain at step two of three
- **AND** the other three rows SHALL show no marker

### Requirement: REQ-BVL-006 The route is the ground for making a document definitief, never the act

A document whose approval route completed approved SHALL offer the final
transition, and the offer SHALL name the route as its ground. dossiq SHALL NOT
make that transition on its own.

A document with an open route SHALL NOT be moved to final. The refusal SHALL
name the route and the step it is on.

The status is `final`, and this is not a translation note. `definitief` is
what a ZGW reader calls it; `InformatieobjectStatusLifecycle::VALID_STATUSES`
stores `draft`, `final` and `archived`, so a guard written against the Dutch
spelling would never fire because no document's status is ever `definitief`.

A document with NO route SHALL be unaffected, and so SHALL an instance without
decidiq. Most documents have never been near an approval route, and refusing
them would break the forward-only lifecycle for everybody to serve a feature
almost nobody uses. "No route", "no decidiq" and "a route that cleared" all
permit the transition, and only the third is an approval: they SHALL remain
distinguishable, because the Files-tab marker is the difference between a
document nobody reviewed and one three people agreed to.

Making a document `definitief` locks it and stamps `lockedOn`. The person who
has to defend the lock is the handler on the case, not the last approver in a
widget, so the act stays theirs.

**Feature tier**: MVP

#### Scenario: An approved route offers the lock
@e2e tests/e2e/approval-chain-on-the-document.spec.ts

- **GIVEN** a concept document whose three-step route completed approved
- **WHEN** the handler opens it
- **THEN** the final transition SHALL be offered, naming the route
- **AND** the document SHALL still be `draft` until the handler makes the transition

#### Scenario: An open route refuses the lock
@e2e tests/e2e/approval-chain-on-the-document.spec.ts

- **GIVEN** a concept document in a route at step one of three
- **WHEN** somebody tries to make it final
- **THEN** the transition SHALL be refused
- **AND** the refusal SHALL name the route and the step it is waiting on

### Requirement: A case is gated by the approval outcome decidiq walks (REQ-DEC-01)

A case type SHALL declare which acts require a walked approval before they
may be performed. While an approval is outstanding, those acts SHALL be
refused with a 4xx carrying `{message, error}` naming the approval, and the
case SHALL show what it is waiting for and on whom. dossiq SHALL read the
outcome from decidiq and SHALL NOT compute an approval outcome of its own.
Each gate SHALL name the decidiq governance body whose domain decides the
approval, and dossiq SHALL send that body with the request; a gate that
names none SHALL be refused when asked for, with the missing body named
(decision 30 Nov 2026).

#### Scenario: the case waits for the signatures
@e2e exclude covered by tests/Unit/Lifecycle/ApprovalGuardTest.php::testAnOpenApprovalRefusesTheActAndNamesIt (phpunit)
@e2e tests/e2e/decision-outcomes-on-the-case.spec.ts

- **GIVEN** a case type requiring an approval before the besluit is sent
- **WHEN** a handler sends the besluit with the approval outstanding
- **THEN** it SHALL be refused
- **AND** the refusal SHALL name the approval

#### Scenario: the case says who it is waiting for
@e2e exclude covered by tests/Unit/Lifecycle/ApprovalGuardTest.php::testTheCaseNamesWhoItIsWaitingOn (phpunit)
@e2e tests/e2e/decision-outcomes-on-the-case.spec.ts

- **GIVEN** an outstanding approval with two named approvers
- **WHEN** a handler opens the case
- **THEN** it SHALL name both and what is waiting on them

#### Scenario: an approved case proceeds
@e2e exclude covered by tests/Unit/Lifecycle/ApprovalGuardTest.php::testAnApprovedDecisionLetsTheActThrough (phpunit)
@e2e tests/e2e/decision-outcomes-on-the-case.spec.ts

- **GIVEN** an approval decidiq reports as granted
- **WHEN** a handler sends the besluit
- **THEN** it SHALL be sent

#### Scenario: a gate that names no governance body is refused
@e2e exclude covered by tests/Unit/Service/ApprovalRequestTest.php::testAGateWithoutAGovernanceBodyIsRefusedNamingIt (phpunit)
@e2e tests/e2e/decision-outcomes-on-the-case.spec.ts

- **GIVEN** a case type whose approval gate names no governance body
- **WHEN** a handler asks for the approval
- **THEN** it SHALL be refused with a 422
- **AND** the refusal SHALL name the missing governance body

#### Scenario: a gate that names a governance body decidiq does not hold is refused
@e2e exclude covered by tests/Unit/Service/ApprovalRequestTest.php::testAGovernanceBodyDecidiqDoesNotHoldIsRefusedNamingIt (phpunit)

- **GIVEN** a case type whose approval gate names a governance body id decidiq answers it does not hold
- **WHEN** a handler asks for the approval
- **THEN** it SHALL be refused with a 422 (`approval-governance-body-unknown`), not the 503 of an unreachable decidiq
- **AND** the refusal SHALL name that governance body
- **AND** no decision SHALL be raised and nothing SHALL be linked to the case
- **AND** when decidiq is absent or its read fails, the ask SHALL go ahead as before (an outage is not a "no")

#### Scenario: an unreadable outcome blocks rather than passes
@e2e exclude covered by tests/Unit/Lifecycle/ApprovalGuardTest.php::testAnUnreadableOutcomeBlocksRatherThanPasses (phpunit)

- **GIVEN** a case whose approval outcome dossiq cannot read
- **WHEN** a handler performs the gated act
- **THEN** it SHALL be refused
- **AND** the refusal SHALL say the approval service is unavailable

### Requirement: An inadmissible verdict ends the case at intake (REQ-DEC-02)

A case type SHALL be able to declare that intake ends with an admissibility
judgement. An inadmissible verdict SHALL close the case through the
ordinary close act, with a result of niet-ontvankelijk, recording who
judged it and when, and SHALL tell the applicant through the case type's
declared moments. An admissible verdict SHALL move the case on.

#### Scenario: an inadmissible aanvraag does not sit in intake
@e2e exclude covered by tests/Unit/Service/AdmissibilityJudgementTest.php::testAnInadmissibleVerdictClosesTheCaseWithThatResult and ::testTheJudgeIsRecordedOnTheCase (phpunit)
@e2e tests/e2e/decision-outcomes-on-the-case.spec.ts

- **GIVEN** a case type declaring an admissibility judgement at intake
- **WHEN** an intake worker judges a case inadmissible
- **THEN** the case SHALL close with that result
- **AND** the judge SHALL be recorded

#### Scenario: the applicant is told
@e2e exclude covered by tests/Unit/Service/AdmissibilityJudgementTest.php::testTheApplicantIsToldThroughTheDeclaredMoment (phpunit)
@e2e tests/e2e/decision-outcomes-on-the-case.spec.ts

- **GIVEN** a case closed as inadmissible
- **WHEN** the close completes
- **THEN** the applicant SHALL be told through the declared moment

#### Scenario: the close inherits the retention rule
@e2e exclude covered by tests/Unit/Service/CaseEndingActsTest.php::testACaseClosedAsInadmissibleTakesItsRetentionFromThatResultType (phpunit)

- **GIVEN** a case closed as inadmissible
- **WHEN** its retention is read
- **THEN** it SHALL come from that result type

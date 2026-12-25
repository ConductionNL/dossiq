---
status: done
---

## Purpose

Records advisory reports from the bezwaarschriftencommissie (objection advisory committee, AWB art. 7:13) on bezwaar cases, and tracks committee composition to safeguard independence and surface conflicts of interest.


## Requirements

### Requirement: Advisory Committee Report Schema

The system SHALL support recording advisory reports from the bezwaarschriftencommissie (objection advisory committee) as OpenRegister objects. Under AWB art. 7:13, many municipalities use an independent advisory committee to advise on bezwaar cases.

**Feature tier**: V1
**Schema.org mapping**: `schema:Report` with `schema:about` referencing the bezwaar case

| Property | Type | Required | Description |
|----------|------|----------|-------------|
| `case` | reference (UUID) | Yes | The bezwaar case this report belongs to |
| `hearingSession` | reference (UUID) | No | The hearing session this report is based on |
| `committeeChair` | reference (UUID to role) | Yes | Voorzitter who signed the report |
| `committeeMembers` | array of references | No | Committee members involved |
| `adviceDate` | date | Yes | Date the advice was issued |
| `adviceType` | enum | Yes | gegrond, ongegrond, deels_gegrond, niet_ontvankelijk |
| `summary` | string (text) | Yes | Summary of the committee's advice |
| `grounds` | string (text) | Yes | Legal reasoning and grounds for the advice |
| `recommendation` | string (text) | Yes | Recommended action for the bestuursorgaan |
| `deviationFromPrimaryDecision` | boolean | Yes | Whether the committee advises differently from the original decision |
| `reportDocument` | reference (UUID) | No | Full advisory report document |

#### Scenario: Create advisory committee report

- **WHEN** the bezwaarschriftencommissie has completed its review of bezwaar BZ-2026-0042
- **THEN** the commissie secretaris SHALL create an advisory report with `adviceType` and `recommendation`
- **AND** the case status SHALL transition to "Advies uitgebracht"
- **AND** the report SHALL reference the hearing session if one was held

#### Scenario: Advisory report recommends overturning original decision

- **WHEN** the committee issues advice with `adviceType: gegrond` and `deviationFromPrimaryDecision: true`
- **THEN** the system SHALL flag the case as requiring attention from the decision maker
- **AND** a notification SHALL be sent to the user with the "Beslisser" role on the case

#### Scenario: Advisory report with partial upholding

- **WHEN** the committee issues advice with `adviceType: deels_gegrond`
- **THEN** the `recommendation` field SHALL specify which grounds are upheld and which are rejected
- **AND** the `grounds` field SHALL contain the legal reasoning for each determination

### Requirement: Committee Composition Tracking

The system SHALL track which committee members participated in each bezwaar case to ensure independence and prevent conflicts of interest.

**Feature tier**: V1

#### Scenario: Committee member was involved in original decision

- **WHEN** a user with role "Lid commissie" on the bezwaar case is also the "Primair beslisser" on the contested original case
- **THEN** the system SHALL display a warning: "Commissielid was betrokken bij het primaire besluit"
- **AND** the warning SHALL be visible to the voorzitter commissie
- **AND** the system SHALL NOT block the assignment (it is an advisory warning, not an enforcement)

#### Scenario: Minimum committee composition

- **WHEN** an advisory report is being created
- **THEN** the system SHALL require at least a `committeeChair` to be assigned
- **AND** the system SHALL display a recommendation to have at least 3 committee members (voorzitter + 2 leden) per municipal best practice

### Requirement: a panel whose independence cannot be verified does not start deliberating

When the advice request moves from `assigned` to `in-deliberation`, the independence check MUST be able to run. When it cannot, the transition MUST be refused. That covers a store read that fails while the check resolves the contested primair besluit, and an objection or decision schema that is not configured. The refusal MUST name no conflicting member. Its reason MUST be "Onafhankelijkheid van het panel kon niet worden vastgesteld (Awb Art. 7:13 lid 3)". An `independence-check-unverifiable` entry MUST be written to the request's trail before the refusal, and the refusal MUST stand whether or not that entry is written.

#### Scenario: the store fails while the check reads the contested decision
@e2e exclude covered by tests/Unit/Service/Objection/PanelIndependenceCheckerGoldenTest.php::testAStoreReadThatThrowsRefusesThePanel ('decision lookup throws' gives the unverifiable verdict with this reason) and tests/Unit/Listener/DeliberationStartGuardTest.php::testAnUnverifiablePanelDoesNotStartDeliberating (that verdict refuses the move, keeps `assigned`, trail entry without a member) (phpunit)
- GIVEN an advice request in `assigned` with panel `["a.bakker", "p.janssen"]`
- AND reading the contested primair besluit fails
- WHEN the bezwaar handler moves the request to `in-deliberation`
- THEN the transition is refused with reason "Onafhankelijkheid van het panel kon niet worden vastgesteld (Awb Art. 7:13 lid 3)"
- AND the request stays in `assigned`
- AND the request's trail holds an `independence-check-unverifiable` entry with no conflicting member

#### Scenario: the decision schema is not configured
@e2e exclude covered by tests/Unit/Service/Objection/PanelIndependenceCheckerGoldenTest.php::testMissingSchemasRefuseThePanel (an empty `decision_schema` gives the unverifiable verdict) and tests/Unit/Listener/DeliberationStartGuardTest.php::testAnUnverifiablePanelDoesNotStartDeliberating (that verdict refuses the move and keeps `assigned`) (phpunit)
- GIVEN no `decision_schema` is configured
- WHEN the bezwaar handler moves an advice request with a panel to `in-deliberation`
- THEN the transition is refused the same way
- AND the request stays in `assigned`

### Requirement: the panel check and the advice transition fail closed on every path

The panel check MUST answer unverifiable, never independent, when no object store is available. The advice transition MUST mark its save under the stored advice request's own id, read after the request is loaded, so the guard recognises the transition whatever id form the caller used.

#### Scenario: no object store
@e2e exclude covered by tests/Unit/Service/Objection/PanelIndependenceCheckerGoldenTest.php::testNoObjectStoreRefusesThePanel (phpunit)
- **GIVEN** no object store is available
- **WHEN** the panel check runs for a panel
- **THEN** the verdict is unverifiable, with no conflicting member

#### Scenario: the committee issues the advice through another id form
@e2e exclude a PHP service call (transitionAdviceStatus() addressed by slug instead of UUID) with no screen of its own; the advice request page always posts the UUID
- **GIVEN** an advice request in `in-deliberation` that the store also finds by its slug
- **WHEN** `transitionAdviceStatus()` is called with the slug and moves it to `advice-issued`
- **THEN** the guard lets the save through
- **AND** the request is stored in `advice-issued`

### Requirement: every single-object save that starts deliberation runs the panel check

The panel check of REQ-BAC-2 MUST run on every single-object save that moves an advice request into `in-deliberation`, not only on `transitionAdviceStatus()`. That includes a lifecycle action on the advice request page and a direct OpenRegister API write. It also includes a single-object create of an advice request whose status is `in-deliberation`. The check MUST also run again when a save keeps the status at `in-deliberation` but changes the panel or the objection. The objection is `bezwaar`, or the legacy `objectionProceeding` when `bezwaar` is empty, so the objection backfill does not count as a change. The check MUST read the panel and the objection from the request as it will be saved. A request without an objection MUST count as unverifiable, never as independent. So MUST a request whose contested decision cannot be established: no objection record for the case, an objection without a `contestedDecision`, a `contestedDecision` that does not resolve, or a contested decision that has no recorded author. Every non-empty value of the decision's `decidedBy`, `@self.owner`, `createdBy` and `steller` is a recorded author. A panel member who is any recorded author MUST make the panel not independent. Authors and panel members MUST be compared with surrounding whitespace removed, Unicode spaces such as the non-breaking space included. A panel entry that is not a UID, such as a list or an object, MUST make the panel refused rather than be skipped. An empty or blank value, such as the owner an import without a session user leaves, is not an author, and a blank panel member is not a member. A panel with no member left after that MUST be refused as having no panel. Saves that fire no `ObjectUpdatingEvent` or `ObjectCreatingEvent` (bulk save, import, flow writes) are outside this requirement. The check MUST run before OpenRegister saves the write. A refused check MUST stop the write. An updated request MUST keep its old values, and a created request MUST NOT be saved. The refusal MUST reach the caller as the write's error. The trail entry of the refusal MUST be written before the write is stopped, exactly as `transitionAdviceStatus()` writes it. On a refused create no record exists to carry it, so the full entry MUST go to the error log. A check that fails with an unexpected error MUST stop the write too. A save that leaves the status, the panel and the objection of a request in deliberation as they were MUST NOT run the check, and neither may a move anywhere else than `in-deliberation`. A create in any other status MUST NOT run the check.

#### Scenario: a lifecycle action starts deliberation with a conflicted panel
@e2e exclude covered by tests/Unit/Listener/DeliberationStartGuardTest.php::testAConflictedPanelDoesNotStartDeliberating (phpunit)
- **GIVEN** an advice request in `assigned` with panel `["a.bakker", "p.janssen"]`
- **AND** `p.janssen` decided the contested primair besluit
- **WHEN** a handler moves the request to `in-deliberation` with the page's lifecycle action
- **THEN** OpenRegister refuses the write with reason "Lid was betrokken bij het bestreden besluit (Awb Art. 7:13 lid 3)"
- **AND** the request stays in `assigned`
- **AND** the request's trail holds an `independence-check-failed` entry naming `p.janssen`

#### Scenario: an API write starts deliberation when independence cannot be verified
@e2e exclude an HTTP contract (OpenRegister API write of status in-deliberation refused when independence is unverifiable) with no screen of its own
- **GIVEN** an advice request in `assigned` with a panel
- **AND** the contested primair besluit cannot be read
- **WHEN** a client writes `status: in-deliberation` on the request through the OpenRegister API
- **THEN** OpenRegister refuses the write
- **AND** the request stays in `assigned`
- **AND** the request's trail holds an `independence-check-unverifiable` entry with no conflicting member

#### Scenario: an independent panel starts deliberating
@e2e exclude covered by tests/Unit/Service/Objection/AdvisoryCommitteeDeliberationStartTest.php::testAnIndependentPanelPasses (phpunit)
- **GIVEN** an advice request in `assigned` with a panel that took no part in the contested decision
- **WHEN** a handler moves the request to `in-deliberation`
- **THEN** the write is saved

#### Scenario: a request without a panel does not start deliberating
@e2e exclude covered by tests/Unit/Listener/DeliberationStartGuardTest.php::testARequestWithoutAPanelDoesNotStartDeliberating (phpunit)
- **GIVEN** an advice request in `assigned` without a panel
- **WHEN** a handler moves the request to `in-deliberation`
- **THEN** OpenRegister refuses the write with "Panel must be set before deliberation can start"

#### Scenario: the check fails with an unexpected error
@e2e exclude covered by tests/Unit/Listener/DeliberationStartGuardTest.php::testACheckThatFailsRefusesTheWrite (phpunit)
- **GIVEN** an advice request in `assigned` with a panel
- **AND** the panel check throws an unexpected error
- **WHEN** a handler moves the request to `in-deliberation`
- **THEN** OpenRegister refuses the write
- **AND** the request stays in `assigned`

#### Scenario: other writes are not checked
@e2e exclude covered by tests/Unit/Listener/DeliberationStartGuardTest.php::testOnlyAMoveIntoDeliberationIsChecked and ::testTheBackfillAndOtherEditsDuringDeliberationAreNotChecked (phpunit)
- **GIVEN** an advice request already in `in-deliberation`
- **WHEN** a handler edits its advice text
- **THEN** the panel check does not run and the write is saved

#### Scenario: a client creates an advice request in deliberation with a conflicted panel
@e2e exclude an HTTP contract (OpenRegister API create of an advice request in in-deliberation with a conflicted panel refused and logged) with no screen of its own
- **GIVEN** a contested primair besluit decided by `p.janssen`
- **WHEN** a client creates an advice request with `status: in-deliberation` and panel `["a.bakker", "p.janssen"]` through the OpenRegister API
- **THEN** OpenRegister refuses the create with the conflict reason
- **AND** no advice request is saved
- **AND** the `independence-check-failed` entry naming `p.janssen` is logged in full

#### Scenario: a client creates an advice request in deliberation when independence cannot be verified
@e2e exclude covered by tests/Unit/Listener/DeliberationStartGuardTest.php::testCreatingIntoDeliberationWithAnUnverifiablePanelIsRefused (phpunit)
- **GIVEN** a contested primair besluit that cannot be read
- **WHEN** a client creates an advice request with `status: in-deliberation` and a panel
- **THEN** OpenRegister refuses the create
- **AND** no advice request is saved
- **AND** the `independence-check-unverifiable` entry is logged in full

#### Scenario: a create in deliberation without an objection is refused
@e2e exclude covered by tests/Unit/Listener/DeliberationStartGuardTest.php::testCreatingIntoDeliberationWithoutAnObjectionIsRefused (phpunit)
- **WHEN** a client creates an advice request with `status: in-deliberation`, a panel and an empty `bezwaar`
- **THEN** OpenRegister refuses the create as unverifiable
- **AND** no advice request is saved

#### Scenario: a contested decision without a recorded author is unverifiable
@e2e exclude covered by tests/Unit/Service/Objection/PanelIndependenceCheckerGoldenTest.php::testADecisionWithoutAnAuthorRefusesThePanel (phpunit)
- **GIVEN** a contested primair besluit with no `decidedBy`, owner, `createdBy` or `steller`
- **WHEN** the panel check runs for an advice request on it
- **THEN** the verdict is unverifiable, with no conflicting member
- **AND** a blank panel member is not matched against the missing author

#### Scenario: every recorded author of the contested decision is a conflict
@e2e exclude covered by tests/Unit/Service/Objection/PanelIndependenceCheckerGoldenTest.php::testEveryRecordedAuthorIsAConflict (phpunit)
- **GIVEN** a contested primair besluit whose `decidedBy` is `e.visser` and whose owner is `p.janssen`
- **WHEN** the panel check runs for a panel with `p.janssen`
- **THEN** the verdict names `p.janssen` as the conflicting member
- **AND** the same holds when `p.janssen` is the decision's `createdBy` or `steller`
- **WHEN** the panel check runs for a panel with none of the decision's authors
- **THEN** the panel is independent

#### Scenario: an empty owner is not an author
@e2e exclude covered by tests/Unit/Service/Objection/PanelIndependenceCheckerGoldenTest.php::testEveryRecordedAuthorIsAConflict (phpunit)
- **GIVEN** a contested primair besluit whose `decidedBy` is `e.visser` and whose owner is empty
- **WHEN** the panel check runs for a panel with a blank member
- **THEN** the blank member is not matched and the panel is independent

#### Scenario: authors and members are compared trimmed
@e2e exclude covered by tests/Unit/Service/Objection/PanelIndependenceCheckerGoldenTest.php::testAuthorsAndMembersAreComparedTrimmed (phpunit)
- **GIVEN** a contested primair besluit whose `decidedBy` is `"p.janssen "`
- **WHEN** the panel check runs for a panel with `p.janssen`
- **THEN** the verdict names `p.janssen` as the conflicting member
- **WHEN** the decision's only author is `" "` or a non-breaking space
- **THEN** the verdict is unverifiable, also when the panel holds a `" "` member
- **WHEN** the author or the panel member is padded with a non-breaking space
- **THEN** they still match

#### Scenario: a panel of blank members is no panel
@e2e exclude covered by tests/Unit/Listener/DeliberationStartGuardTest.php::testABlankOnlyPanelDoesNotStartDeliberating (phpunit)
- **WHEN** a client creates an advice request with `status: in-deliberation` and panel `[" "]`
- **THEN** OpenRegister refuses the create with "Panel must be set before deliberation can start"
- **AND** no advice request is saved

#### Scenario: a case without an objection record is unverifiable
@e2e exclude covered by tests/Unit/Service/Objection/PanelIndependenceCheckerGoldenTest.php::testAnUnestablishedContestedDecisionRefusesThePanel (phpunit)
- **GIVEN** an advice request whose objection's case has no objection record
- **WHEN** the panel check runs
- **THEN** the verdict is unverifiable, with no conflicting member

#### Scenario: an objection without a contested decision is unverifiable
@e2e exclude covered by tests/Unit/Service/Objection/PanelIndependenceCheckerGoldenTest.php::testAnUnestablishedContestedDecisionRefusesThePanel (phpunit)
- **GIVEN** an objection record without a `contestedDecision`
- **WHEN** the panel check runs for an advice request on it
- **THEN** the verdict is unverifiable, with no conflicting member

#### Scenario: a contested decision that does not resolve is unverifiable
@e2e exclude covered by tests/Unit/Service/Objection/PanelIndependenceCheckerGoldenTest.php::testAnUnestablishedContestedDecisionRefusesThePanel (phpunit)
- **GIVEN** an objection whose `contestedDecision` names no stored decision
- **WHEN** the panel check runs for an advice request on it
- **THEN** the verdict is unverifiable, with no conflicting member

#### Scenario: a create in deliberation without a panel, or with a failing check, is refused
@e2e exclude an HTTP contract (OpenRegister API create of an advice request in in-deliberation with no panel, or with a throwing panel check) a browser cannot provoke
- **WHEN** a client creates an advice request with `status: in-deliberation` and no panel
- **THEN** OpenRegister refuses the create with "Panel must be set before deliberation can start"
- **WHEN** the panel check throws an unexpected error on such a create
- **THEN** OpenRegister refuses the create
- **AND** no advice request is saved

#### Scenario: a create in another status is not checked
@e2e exclude covered by tests/Unit/Listener/DeliberationStartGuardTest.php::testCreatingInAnotherStatusOrWithAnIndependentPanelIsSaved (phpunit)
- **GIVEN** a panel member who decided the contested primair besluit
- **WHEN** a client creates an advice request in `assigned` with that member on the panel
- **THEN** the panel check does not run and the request is saved

#### Scenario: a panel change during deliberation runs the check again
@e2e exclude covered by tests/Unit/Listener/DeliberationStartGuardTest.php::testAPanelChangeDuringDeliberationRunsTheCheckAgain (phpunit)
- **GIVEN** an advice request in `in-deliberation` with an independent panel
- **WHEN** a client replaces the panel with one that holds the author of the contested decision
- **THEN** OpenRegister refuses the write with the conflict reason
- **AND** the request keeps its old panel

#### Scenario: an objection change during deliberation runs the check again
@e2e exclude covered by tests/Unit/Listener/DeliberationStartGuardTest.php::testAnObjectionChangeDuringDeliberationRunsTheCheckAgain (phpunit)
- **GIVEN** an advice request in `in-deliberation`
- **WHEN** a client points `bezwaar` at another objection, or empties it
- **THEN** the panel check runs on the new objection
- **AND** a refusal, or a check that fails, stops the write

#### Scenario: other edits during deliberation are not checked
@e2e exclude covered by tests/Unit/Listener/DeliberationStartGuardTest.php::testTheBackfillAndOtherEditsDuringDeliberationAreNotChecked (phpunit)
- **GIVEN** an advice request in `in-deliberation`
- **WHEN** a handler edits its advice text, or the objection backfill copies `objectionProceeding` into `bezwaar`
- **THEN** the panel check does not run and the write is saved

### Requirement: only the advice transition writes an advice request into advice-issued or inadmissible

A save that moves an advice request into `advice-issued` or `inadmissible` MUST come from `AdvisoryCommitteeService::transitionAdviceStatus()`. Any other such save MUST be refused before OpenRegister saves it, with error code `deliberation-outcome-refused`. That covers a raw API write, and a bulk save, import or flow write once those fire the save events. The transition MUST mark its own save with an in-process marker: a depth counter per advice request on a shared service instance, never a value from the request. A save of another advice request during the transition MUST NOT count as marked. A save that keeps a request in `advice-issued` or `inadmissible` is not a move into it, and this requirement MUST NOT refuse it.

#### Scenario: a raw write issues the advice
@e2e exclude an HTTP contract (OpenRegister API write of status advice-issued refused with deliberation-outcome-refused) with no screen of its own
- **GIVEN** an advice request in `in-deliberation`
- **WHEN** a client writes `status: advice-issued` on it through the OpenRegister API
- **THEN** OpenRegister refuses the write with error code `deliberation-outcome-refused`
- **AND** the request stays in `in-deliberation`

#### Scenario: a raw write declares the request inadmissible
@e2e exclude an HTTP contract (OpenRegister API write of status inadmissible refused outside transitionAdviceStatus()) with no screen of its own
- **GIVEN** an advice request in `in-deliberation`
- **WHEN** a client writes `status: inadmissible` on it through the OpenRegister API
- **THEN** OpenRegister refuses the write
- **AND** the request stays in `in-deliberation`

#### Scenario: the committee issues its advice
@e2e exclude covered by tests/Unit/Controller/BezwaarAdviceRequestControllerTest.php::testACommitteeMemberIssuesTheAdvice (phpunit)
- **GIVEN** an advice request in `in-deliberation` with the required advice fields
- **WHEN** `transitionAdviceStatus()` moves it to `advice-issued`
- **THEN** the write is saved

#### Scenario: an edit after the advice
@e2e exclude covered by tests/Unit/Listener/DeliberationStartGuardTest.php::testAnEditAfterTheAdviceIsSaved (phpunit)
- **GIVEN** an advice request in `advice-issued`
- **WHEN** a client edits its advice text without changing the status
- **THEN** the write is saved

### Requirement: the committee moves an advice request through its own endpoint

`POST /api/bezwaar/advice-requests/{id}/transition` with body `{"status": "<target>"}` and any advice fields MUST run `transitionAdviceStatus()` and answer the updated advice request as OpenRegister serialises an object, `@self` included. Only a member of the `bezwaarcommissie` group or an administrator MAY call it. The case's handlers MUST NOT, because Awb art. 7:13 keeps the advisory committee independent of the officials who handled the case. An unauthenticated call MUST get 401, and a refused caller 403 before anything is read or written. A target the lifecycle does not allow, or missing advice fields, MUST get 400 with the reason. A request that does not exist MUST get 404.

#### Scenario: the committee issues the advice through the endpoint
@e2e exclude covered by tests/Unit/Controller/BezwaarAdviceRequestControllerTest.php::testACommitteeMemberIssuesTheAdvice (phpunit)
- **GIVEN** an advice request in `in-deliberation` and a member of `bezwaarcommissie`
- **WHEN** the member posts `{"status": "advice-issued", "conclusion": "gegrond", "recommendation": "herroepen"}`
- **THEN** the response is 200 with the updated advice request, `@self` included

#### Scenario: a case handler cannot issue the advice
@e2e exclude covered by tests/Unit/Controller/BezwaarAdviceRequestControllerTest.php::testACaseHandlerOutsideTheCommitteeIsRefused (phpunit)
- **GIVEN** a handler of the bezwaar case who is not in `bezwaarcommissie`
- **WHEN** the handler posts a transition
- **THEN** the response is 403 and the advice request is unchanged

#### Scenario: a forbidden move through the endpoint
@e2e exclude covered by tests/Unit/Controller/BezwaarAdviceRequestControllerTest.php::testRefusalsCarryTheirReason (phpunit)
- **GIVEN** an advice request in `assigned`
- **WHEN** a committee member posts `{"status": "advice-issued"}`
- **THEN** the response is 400 with the reason

### Requirement: an advice request reaches advice-issued or inadmissible only from in-deliberation

A single-object save MUST NOT move an advice request into `advice-issued` or `inadmissible` from any status other than `in-deliberation`. A create MUST NOT start an advice request in either status. Such a write MUST be refused before OpenRegister saves it, with error code `deliberation-skip-refused`, and the request MUST keep its old status. A save that keeps a request in `advice-issued` or `inadmissible`, or moves it between those two, is not a skip and MUST NOT be refused by this requirement. The move from `in-deliberation` through `transitionAdviceStatus()` MUST keep working. Saves that fire no `ObjectUpdatingEvent` or `ObjectCreatingEvent` are outside this requirement.

#### Scenario: a raw write skips deliberation
@e2e exclude an HTTP contract (OpenRegister API write of status advice-issued from assigned refused with deliberation-skip-refused) with no screen of its own
- **GIVEN** an advice request in `assigned`
- **WHEN** a client writes `status: advice-issued` on it through the OpenRegister API
- **THEN** OpenRegister refuses the write with "Advice can only be issued after deliberation"
- **AND** the request stays in `assigned`

#### Scenario: a create skips deliberation
@e2e exclude covered by tests/Unit/Listener/DeliberationStartGuardTest.php::testACreateThatSkipsDeliberationIsRefused (phpunit)
- **WHEN** a client creates an advice request with `status: advice-issued` or `status: inadmissible`
- **THEN** OpenRegister refuses the create
- **AND** no advice request is saved

#### Scenario: the committee issues its advice after deliberation
@e2e exclude covered by tests/Unit/Controller/BezwaarAdviceRequestControllerTest.php::testACommitteeMemberIssuesTheAdvice (phpunit)
- **GIVEN** an advice request in `in-deliberation` with the required advice fields
- **WHEN** `transitionAdviceStatus()` moves it to `advice-issued`
- **THEN** the write is saved

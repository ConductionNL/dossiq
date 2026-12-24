---
status: done
status-note: Synced 2026-12-10 from the archived change mandate-matrix-asks-decidiq (dossiq#8879, #9337).
---
# mandate-matrix Specification

## Purpose
Every mandate question dossiq asks (may this person perform this act for this amount, which authorities a person holds, who may perform an act the requester may not, and the record of a use) is answered by decidiq's delegatie- en mandaatregister when decidiq is installed, and by dossiq's own mandate matrix as the fallback when it is not. Both paths fail closed.

## Requirements
### Requirement: Every mandate question is asked of decidiq

dossiq MUST answer every mandate question (may this person perform this act for this amount, which authorities does a person hold, who may perform an act the requester may not, and the record of a use) by asking decidiq's delegatie- en mandaatregister in-process when decidiq is installed. Decidiq stays optional (Ruben, 10 Dec 2026): when it is not installed, dossiq MUST answer the check, the held authorities and the holders from its own mandate matrix, projected exactly as the copy to decidiq projects it, so a mandate narrowed by case type, case-type group or confidentiality grants nothing. When decidiq is installed but cannot be read, or the local matrix cannot be read, the question MUST be refused (fail closed).

#### Scenario: The guard asks decidiq and records the use
@e2e exclude covered by tests/Unit/Service/Mandate/DecidiqMandatesTest.php::testTheCheckIsAskedInEuroAndOnlyTrueAuthorises and tests/Unit/Service/Mandate/DecidiqMandatesTest.php::testAUseIsRecordedThroughDecidiq (phpunit)

- GIVEN a case type whose transition requires the act of its `mandaatCategorie`, and a person decidiq authorises for that act
- WHEN the person makes the transition
- THEN the transition proceeds and decidiq's use log holds one use naming the person, the act, the case and the delegation

#### Scenario: A refused act goes to someone who may

- GIVEN a person decidiq refuses for an act on a case
- WHEN they escalate
- THEN an OpenRegister user task opens on the case whose candidates are the accounts and groups decidiq names as holders of that act for that amount

#### Scenario: No decidiq, the local matrix answers
@e2e exclude covered by tests/Unit/Service/Mandate/LocalMandatesTest.php::testAnActUnderTheCeilingIsAuthorised, tests/Unit/Service/Mandate/LocalMandatesTest.php::testOverTheCeilingAndAnUnheldActRefuse and tests/Unit/Service/Mandate/LocalMandatesTest.php::testTheGuardFallsBackWithoutDecidiq (phpunit)

- GIVEN decidiq is not installed, and dossiq's matrix gives a person's role a mandate for an act up to 1,000 euro through a role assignment whose window is open today
- WHEN the person makes a transition that requires that act for 900 euro
- THEN the transition proceeds; for 1,001 euro it is refused as above the ceiling

#### Scenario: No decidiq and no readable matrix, no mandate
@e2e exclude covered by tests/Unit/Service/Mandate/LocalMandatesTest.php::testAnUnreadableMatrixAnswersNull and tests/Unit/Service/Mandate/LocalMandatesTest.php::testTheGuardFallsBackWithoutDecidiq (phpunit)

- GIVEN decidiq is not installed and the local matrix cannot be read
- WHEN any mandate question is asked
- THEN it is refused

#### Scenario: A beschikking is approved under the act its case type declares
@e2e exclude covered by tests/Unit/Service/DecisionDocument/MandaatVerifierTest.php::testTheActIsTheOneDeclaredForTheKindOfDecision and tests/Unit/Service/Mandate/DecidiqDecisionAuthorityTest.php::testAnAuthorisedActorPassesWithTheLevyInCentsAndNamesTheAllocation and tests/Unit/Service/DecisionDocument/DecisionDocumentStepsTest.php::testTheCoresGrantIsWrittenBackWithTheStoredStatus (phpunit)

- GIVEN a case type whose `decisionActs` names `vergunning-toekennen` for a toekenning, and an approver decidiq authorises for that act up to the beschikking's levy
- WHEN the approver approves the beschikking
- THEN it moves to approved under mandate, and its `mandateGranted` names decidiq's allocation and the act

#### Scenario: A kind of decision without a declared act is not approved under mandate
@e2e exclude covered by tests/Unit/Service/DecisionDocument/MandaatVerifierTest.php::testAnUndeclaredActRefuses (phpunit)

- GIVEN a case type whose `decisionActs` names no act for a rejection
- WHEN an approver approves a rejection beschikking on one of its cases
- THEN the approval is refused without asking decidiq, because a fleet-wide verb is never an organisation-wide mandate

### Requirement: An escalated decision is decided on its user task

An escalated decision SHALL be approved or rejected on the `mandate-decision` user task `CaseMandates::escalate()` opened, and on no other store. Approval SHALL re-ask decidiq whether the approver holds the act and SHALL record the use; rejection SHALL record the reason and no use.

#### Scenario: A holder approves and the use is recorded
@e2e exclude covered by tests/Unit/Service/Mandate/MandateDecisionsTest.php::testApprovalByAHolderCompletesTheTask and tests/Unit/Listener/MandateDecisionUseListenerTest.php::testAnApprovedMandateDecisionRecordsTheUse (phpunit)

- GIVEN an open `mandate-decision` task for act M.3.1.3 on a case
- WHEN a user decidiq names as a holder of M.3.1.3 approves it via `POST /api/mandate/escalations/{taskId}/approve`
- THEN the task is completed with outcome `approved`
- AND the use is recorded in decidiq, attributed to the approver

#### Scenario: An approver without the mandate changes nothing
@e2e exclude covered by tests/Unit/Service/Mandate/MandateDecisionsTest.php::testAnApproverWithoutTheMandateChangesNothing (phpunit)

- GIVEN an open `mandate-decision` task for act M.3.1.3
- WHEN a user who does not hold M.3.1.3 approves it
- THEN the request is refused with 403 and the task stays open
- AND no use is recorded

#### Scenario: A rejection keeps the reason and records no use
@e2e exclude covered by tests/Unit/Service/Mandate/MandateDecisionsTest.php::testRejectionCompletesWithTheReasonAndRecordsNoUse (phpunit)

- GIVEN an open `mandate-decision` task
- WHEN the holder rejects it with a reason
- THEN the task is completed with outcome `rejected` and the reason as its comment
- AND no use is recorded

### Requirement: An escalated decision follows the mandate holders

When a role assignment (`medewerkerRolToewijzing`) is created or changed, dossiq SHALL queue a refresh that re-asks decidiq `holdersOf` for the act of every open, unclaimed `mandate-decision` user task and offers the task to those holders when they differ from its current candidates. A claimed task SHALL stay with its claimer; a task decidiq cannot answer for SHALL keep its pool; an engine that cannot list open tasks by kind SHALL change nothing. The refresh runs as the background service account, outside the write that changed the assignment.

#### Scenario: The holder changes and the open decision follows
@e2e exclude covered by tests/Unit/Service/Mandate/MandateDecisionPoolsTest.php::testAnOpenDecisionIsOfferedToTodaysHolders and tests/Unit/Listener/RoleHandoverListenerTest.php (phpunit)

- GIVEN an open `mandate-decision` task for act M.3.1.3 offered to Jan
- AND decidiq now names Karin as the holder of M.3.1.3
- WHEN a role assignment is changed
- THEN the task is offered to Karin
- AND an open decision already offered to Karin is not offered again

#### Scenario: A claimed decision stays with its claimer
@e2e exclude covered by tests/Unit/Service/Mandate/MandateDecisionPoolsTest.php::testAClaimedDecisionStaysWithItsClaimer (phpunit)

- GIVEN an open `mandate-decision` task Jan has claimed
- WHEN a role assignment is changed
- THEN the task stays with Jan and decidiq is not asked

#### Scenario: Not knowing the holders keeps the pool
@e2e exclude covered by tests/Unit/Service/Mandate/MandateDecisionPoolsTest.php::testNotKnowingTheHoldersKeepsThePool (phpunit)

- GIVEN an open `mandate-decision` task offered to Jan
- WHEN decidiq cannot answer `holdersOf`
- THEN the task keeps Jan as its candidate

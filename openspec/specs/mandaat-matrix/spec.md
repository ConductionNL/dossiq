---
status: done
status-note: Reverse-synced 2026-06-13 from an archived fully-implemented change; capability code confirmed present on development.
---
# mandaat-matrix Specification

## Purpose
Provides a mandate matrix that decides, in real time, whether a user is authorized to take a given case decision, resolving their current role, evaluating the applicable mandate's conditions (including spending plafonds, waarnemer substitution, subdelegation rules, and conflict of interest) via an ABAC policy engine. Insufficient authority is blocked and escalated to the next-higher mandaathouder for approval or rejection, every authorized decision is captured in an immutable write-once MandaatGebruik audit log against the effective-dated mandate version, and the capability includes decidesk import of mandate besluiten, an admin panel, and a user-facing bevoegdheden view.

## Requirements

### Requirement: Mandate-Matrix Schemas Are Registered

The system SHALL register six OpenRegister schemas — `MandateringsBesluit`, `Mandaat`,
`OrganisatieRol`, `MedewerkerRolToewijzing`, `MandaatGebruik`, and `MandaatEscalatie` — through
the dossiq register on app install or upgrade, including the relations between them.

#### Scenario: All six schemas exist after install
@e2e exclude covered by tests/Unit/Settings/MandaatMatrixSchemasDeclaredTest.php::testTheSixMandateSchemasAreDeclared and testTheReferencesBetweenTheSchemasAreDeclared (phpunit)

- GIVEN a fresh dossiq install with OpenRegister available
- WHEN the schema-registration repair step runs
- THEN each of the six schemas SHALL be retrievable from the dossiq register with a schema UUID
- AND the `mandate` schema SHALL declare a `mandateDecision` reference to `mandateDecision` (shipped slugs: `mandateDecision`, `mandate`, `organisatieRol`, `medewerkerRolToewijzing`, `mandateUsage`, `mandateEscalation`)
- AND the `mandate` schema SHALL declare a `mandateeRole` reference to `organisatieRol`
- AND the `medewerkerRolToewijzing` schema SHALL declare a `roleId` reference to `organisatieRol`

#### Scenario: MandaatGebruik is declared immutable
@e2e exclude covered by tests/Unit/Settings/MandaatMatrixSchemasDeclaredTest.php::testTheUsageLogDeclaresItsSnapshotFields (phpunit)

- GIVEN the `MandaatGebruik` schema is registered
- WHEN its schema definition is inspected
- THEN it SHALL declare the audit-snapshot fields `roleOnMomentFromDecision` and
  `usedTerms` as objects
- AND its description SHALL say it is an immutable audit log (shipped: stated in the schema
  description; the write-once enforcement is the service's, not a schema flag)

### Requirement: Reference Seed Data Is Created Idempotently

The system SHALL seed reference data — 7 OrganisatieRol records, 5 MedewerkerRolToewijzing
records (including one waarnemer), 2 MandateringsBesluit records, and 4 Mandaat records — through
an idempotent repair step that creates no duplicates on re-run.

#### Scenario: Seed data materialises with correct references

- GIVEN the mandate-matrix schemas are registered
- WHEN the seed repair step runs for the first time
- THEN 7 OrganisatieRol records SHALL exist (incl. Vergunningverlener, Senior Vergunningverlener,
  Hoofd Vergunningverlening, Handhaver)
- AND 5 MedewerkerRolToewijzing records SHALL exist, one with `toewijzingType` = "waarnemer"
- AND 2 MandateringsBesluit records SHALL exist (CR 2026-001 vastgesteld, CR 2025-099 vervallen)
- AND 4 Mandaat records SHALL exist, each with `besluitId` and `gemandateerdeRol` resolving to an
  existing MandateringsBesluit and OrganisatieRol respectively

#### Scenario: Re-running the seed step creates no duplicates

- GIVEN the seed repair step has already run once
- WHEN it runs a second time
- THEN the record counts SHALL remain unchanged (7 / 5 / 2 / 4)
- AND no duplicate OrganisatieRol, Mandaat, MedewerkerRolToewijzing, or MandateringsBesluit record
  SHALL be created

### Requirement: Real-Time Authorization Verdict

The `MandaatCheckService` SHALL provide `isAuthorized(userId, decisionType, caseId)` returning a
verdict `{authorized, mandaatId?, reden?}`, resolving the user's current role and evaluating the
applicable mandate's conditions.

#### Scenario: Authorized when role holds mandate and conditions pass
@e2e exclude covered by tests/Unit/Service/MandaatCheckServiceTest.php::testAuthorizedWhenRoleHoldsAndUnderPlafond (phpunit)

- GIVEN a zaak of zaaktype "Omgevingsvergunning" with bouwsom €75.000
- AND a user with role "Senior Vergunningverlener" which holds mandate M.3.1.2 (plafond €100.000)
- WHEN `isAuthorized(user, "vergunning_verlenen", zaakId)` is called
- THEN the service SHALL resolve the user's role as of today
- AND SHALL find that the role holds M.3.1.2
- AND SHALL evaluate bouwsom €75.000 ≤ plafond €100.000 as passing
- AND SHALL return `{authorized: true, mandaatId: <M.3.1.2 uuid>, reden: null}`

#### Scenario: Denied when role does not hold the mandate
@e2e exclude covered by tests/Unit/Service/MandaatCheckServiceTest.php::testNotAuthorizedWhenRoleDoesNotHold (phpunit)

- GIVEN a user with role "Medewerker Vergunningen" which does NOT hold mandate M.3.1.2
- WHEN `isAuthorized(user, "vergunning_verlenen", zaakId)` is called for a decision requiring M.3.1.2
- THEN the service SHALL return `{authorized: false, mandaatId: null, reden: "niet_bevoegd"}`

#### Scenario: Denied when plafond is exceeded
@e2e exclude covered by tests/Unit/Service/MandaatCheckServiceTest.php::testPlafondOverschreden (phpunit)

- GIVEN a user with role "Vergunningverlener" holding M.3.1.1 (plafond €50.000)
- AND a zaak with bouwsom €250.000
- WHEN `isAuthorized(user, "vergunning_verlenen", zaakId)` is called
- THEN the service SHALL return `{authorized: false, reden: "plafond_overschreden"}`

### Requirement: Waarnemer Role Resolution

The `MandaatCheckService` SHALL resolve waarnemer (substitute) assignments active on the decision
date, granting the substitute the authority of the role they are covering when subdelegation rules
permit.

#### Scenario: Waarnemer authorized during active coverage period
@e2e exclude covered by tests/Unit/Service/MandaatMatrixScenariosTest.php::testAWaarnemerIsAuthorizedOnlyInsideTheCoveragePeriod (phpunit)

- GIVEN a MedewerkerRolToewijzing where Hoofd Stadsbeheer is waarnemer for role "Hoofd VTH" from
  2026-06-15 to 2026-06-30
- WHEN on 2026-06-22 Hoofd Stadsbeheer attempts a decision requiring a mandate held by "Hoofd VTH"
- THEN the service SHALL resolve the active waarnemer assignment
- AND SHALL return `{authorized: true}` with a role snapshot flagged `toewijzingType: "waarnemer"`

### Requirement: Subdelegatie Enforcement

The `MandaatCheckService` SHALL deny authority obtained via waarnemer when the mandate forbids
subdelegation.

#### Scenario: Subdelegation blocked
@e2e exclude covered by tests/Unit/Service/MandaatCheckServiceTest.php::testAWaarnemerCannotSubdelegateAMandateThatForbidsIt (phpunit)

- GIVEN mandate M.4.2.1 with `subdelegatieToegestaan: false` held by role "Wethouder RO"
- AND Beleidsmedewerker RO is a waarnemer for Wethouder RO, valid today
- WHEN Beleidsmedewerker RO attempts a decision requiring M.4.2.1
- THEN the service SHALL return `{authorized: false, reason: "subdelegatie_non_permitted"}` (shipped: the key is `reason` and the code is `MandaatCheckService::REDEN_SUBDELEGATIE_NIET_TOEGESTAAN`)

### Requirement: ABAC Policy Engine Delegation

The `AbacPolicyService` SHALL wrap the OpenRegister policy engine, accepting a fact set and
returning `{allowed, violations[]}`, and `MandaatCheckService` SHALL use it for condition
evaluation.

#### Scenario: Conditions evaluated by the policy engine

- GIVEN a mandate with `voorwaarden` containing `plafond_bedrag` and `subdelegatie_toegestaan`
- WHEN `MandaatCheckService` evaluates conditions for a case
- THEN it SHALL call `AbacPolicyService.evaluatePolicy(policyName, factSet)` with the fact set
  `{userId, rolId, mandaatId, caseType, caseProperties, decisionType}`
- AND SHALL interpret a non-empty `violations[]` as a failed condition with the corresponding `reden`

### Requirement: Escalation Creation and Path Resolution

The `MandaatEscalatieService` SHALL create a `MandaatEscalatie` record routed to the next-higher
mandaathouder when authority is insufficient, and SHALL notify that recipient.

#### Scenario: Plafond overschrijding escalates to the next-higher mandaathouder
@e2e exclude covered in part by tests/Unit/Service/MandaatEscalatieServiceTest.php::testResolveEscalatiePathFindsNextHigherHolder and ::testTheEscalationPathAndItsDeadEnds (phpunit): the escalation path resolves to the holder of the next-higher mandate, and a decision type with no holder gives an empty path and a logged warning; createEscalatie no longer exists (CaseMandates::escalate writes the record), so the record fields and the notification are not tested here

- GIVEN a zaak with bouwsom €250.000 and a user holding M.3.1.1 (plafond €50.000)
- WHEN `createEscalatie(zaakId, "vergunning_verlenen", userId, "plafond_overschreden")` is called
- THEN the service SHALL resolve M.3.1.3 (plafond €500.000) held by "Hoofd Vergunningverlening" as the path
- AND SHALL create a MandaatEscalatie with `status: "open"`,
  `escalatieReden: "plafond_overschreden"`, `escalatiePadEindigtBij` = the current Hoofd VV holder
- AND SHALL send a notification to that recipient

#### Scenario: Escalation routed when role does not hold the mandate
@e2e exclude covered in part by tests/Unit/Service/MandaatEscalatieServiceTest.php::testResolveEscalatiePathFindsNextHigherHolder (phpunit): the path for a non-competent request resolves to the holder one level higher; the escalation record itself is written by CaseMandates::escalate and is not tested here

- GIVEN a user whose role does not hold the required mandate
- WHEN an escalation is created with reden "niet_bevoegd"
- THEN a MandaatEscalatie SHALL be created routed to the role holder one level higher in the hierarchy

### Requirement: Escalation Approval and Rejection

> **Superseded (2026-12-24)** by mandate-matrix `An escalated decision is decided on its user task`. Escalations are OpenRegister `mandate-decision` user tasks; the approve and reject routes act on that task. The scenarios below describe the retired `mandateEscalation` store and stay only until that store is removed.

The `EscalatieApprovalService` SHALL allow the resolved mandaathouder to approve (executing the
decision and logging usage) or reject (cancelling) an open escalation, recording the outcome.

#### Scenario: Approval executes the decision and logs usage
@e2e exclude covered in part by tests/Unit/Service/Mandate/MandateDecisionsTest.php::testApprovalByAHolderCompletesTheTask and ::testAnApproverWithoutTheMandateChangesNothing and tests/Unit/Listener/MandateDecisionUseListenerTest.php::testAnApprovedMandateDecisionRecordsTheUse (phpunit): the approver's mandate is checked again before anything happens, a holder's approval completes the escalated decision task as approved, and the completed approval records the use attributed to the approver. Spec drift: nothing notifies the original initiator
- GIVEN an open escalation routed to Hoofd VV for a €250.000 vergunning
- WHEN the mandaathouder calls approve via `POST /api/mandate/escalatie/{id}/approve`
- THEN the service SHALL re-check that the approver holds the mandate
- AND SHALL execute the underlying decision
- AND SHALL set the escalation status to "goedgekeurd"
- AND SHALL create a MandaatGebruik log entry attributed to the mandaathouder
- AND SHALL notify the original initiator

#### Scenario: Rejection cancels without executing
@e2e exclude covered by tests/Unit/Service/MandaatEscalatieServiceTest.php::testRejectEscalatieRecordsReason and tests/Unit/Settings/MandateEscalationNoticesDeclaredTest.php::testTheEscalationNoticesAreDeclared (phpunit)

- GIVEN an open escalation
- WHEN the mandaathouder calls reject via `POST /api/mandate/escalatie/{id}/reject` with a reason
- THEN the escalation status SHALL become "afgewezen" with the reason stored in `toelichting`
- AND the decision SHALL NOT be executed and the case SHALL remain in its prior status
- AND the initiator SHALL be notified with the rejection reason

#### Scenario: Approval endpoint rejects an unauthorized approver
@e2e exclude covered by tests/Unit/Service/Mandate/MandateDecisionsTest.php::testAnApproverWithoutTheMandateChangesNothing (phpunit)

- GIVEN an open escalation routed to a specific mandaathouder
- WHEN a different authenticated user who does not hold the required mandate calls approve
- THEN the request SHALL be rejected and the decision SHALL NOT be executed

### Requirement: Escalation Rerouting on Personnel Change

> **Superseded (2026-12-24)** by mandate-matrix: a `mandate-decision` task's candidates are decidiq's holders of the act. Refreshing them on a role handover is open (archive/2026-12-24-mandate-decision-on-user-task, task 5).

The `MandaatEscalatieService` SHALL reroute open escalaties to the new role holder when a person
is replaced in a role.

#### Scenario: Open escalaties reroute to the new role holder
@e2e exclude covered in part by tests/Unit/Service/MandaatEscalatieServiceTest.php::testAutoRerouteOnPersonnelChange and ::testRerouteForRoleHandsTheOpenEscalationsToTheCurrentHolder (phpunit): open escalations move to the new holder, decided ones and ones under another role stay put, and a second run moves nothing; the notifications to Frank and Carol are not sent by the code, so that line is spec drift

- GIVEN open escalaties with `escalatiePadEindigtBij` = "carol.dewit" in role "Hoofd VV"
- WHEN Carol's assignment ends and "frank.kerkhof" is assigned to "Hoofd VV"
- THEN `autoRerouteOnPersonnelChange` SHALL update those escalaties to `escalatiePadEindigtBij` = "frank.kerkhof"
- AND SHALL notify both Frank (now responsible) and Carol (no longer responsible)

#### Scenario: An assignment moves to another role
@e2e exclude covered by tests/Unit/Listener/RoleHandoverListenerTest.php::testAMovedOrDeletedAssignmentQueuesTheRoleItLeft (phpunit)

- GIVEN carol's assignment to `rol-manager` with an open escalation under one of that role's mandates, and frank holding `rol-manager` today
- WHEN carol's assignment is changed to `rol-hoofd-vv`
- THEN the handover of `rol-manager` SHALL be queued as well as that of `rol-hoofd-vv`, so the escalation goes to frank as it would if carol's assignment had ended

#### Scenario: An assignment is deleted
@e2e exclude covered by tests/Unit/Listener/RoleHandoverListenerTest.php::testAMovedOrDeletedAssignmentQueuesTheRoleItLeft and tests/Unit/AppInfo/NarrowedSubscriptionRegistrarTest.php::testEachListenerSubscribesNarrowedToItsSchemas (phpunit)

- GIVEN the same escalation
- WHEN carol's assignment is deleted
- THEN the handover of `rol-manager` SHALL be queued, so the escalation goes to frank

#### Scenario: An assignment's end date passes
@e2e exclude covered by tests/Unit/Service/Mandate/EndedRoleAssignmentsTest.php::testOnlyAssignmentsEndingThatDayNameTheirRole and tests/Unit/BackgroundJob/EndedRoleAssignmentJobTest.php::testEachRoleThatEndedYesterdayIsHandedOver (phpunit)

- GIVEN carol's assignment with `validUntil` yesterday and no change to it since
- WHEN the daily sweep runs
- THEN the handover of `rol-manager` SHALL be queued, so the escalation goes to frank

#### Scenario: A skipped night is caught up
@e2e exclude covered by tests/Unit/Service/Mandate/EndedRoleAssignmentsTest.php::testARangeOfDaysPicksEveryRoleThatEndedInIt and tests/Unit/BackgroundJob/EndedRoleAssignmentJobTest.php::testASkippedNightIsCaughtUpFromTheLastSweptDay (phpunit)

The sweep SHALL keep the last day it covered and SHALL cover every day after it up to yesterday, so a night the background jobs did not run is not lost. On its first run it covers yesterday only, and a single sweep covers at most 31 days.

- GIVEN carol's assignment to `rol-manager` ended two days ago, an open escalation under that role, frank holding `rol-manager` today, and the sweep last ran three days ago
- WHEN the sweep runs
- THEN the handover of `rol-manager` SHALL be queued, so the escalation goes to frank

#### Scenario: A day is swept once
@e2e exclude covered by tests/Unit/Service/Mandate/EndedRoleAssignmentsTest.php::testADayAlreadySweptIsNotPickedAgain and tests/Unit/BackgroundJob/EndedRoleAssignmentJobTest.php::testADaySweptYesterdayIsSweptOnce (phpunit)

- GIVEN the sweep ran yesterday and handed over the roles that ended the day before
- WHEN it runs today
- THEN it SHALL queue only the roles whose assignment ended yesterday

### Requirement: Decidesk Mandate Import

The `DecideskImportService` SHALL fetch a besluit and its attached mandate table from decidesk,
parse the table, and create concept `MandateringsBesluit` + `Mandaat` records.

#### Scenario: Import creates concept records from the besluit table
@e2e exclude covered by tests/Unit/Service/MandaatMatrixScenariosTest.php::testAnImportCreatesConceptRecordsThatReferenceTheBesluit (phpunit)

- GIVEN a collegebesluit "Algemene mandaatregeling gemeente 2026" in decidesk with an Excel mandate table
- WHEN a juridisch medewerker calls `POST /api/mandate/import` with `{decidesk_uuid}`
- THEN the service SHALL retrieve the besluit metadata and attachment from decidesk
- AND SHALL parse the table rows into mandate fields (mandaatNummer, omschrijving, rolNaam, plafond, …)
- AND SHALL create one MandateringsBesluit with `status: "concept"`
- AND SHALL create one Mandaat with `status: "concept"` per table row, each referencing the besluit

### Requirement: Role Validation and Diff View

The import SHALL validate that every referenced role exists and SHALL present a NEW/CHANGED/
REMOVED/UNCHANGED diff against the prior mandateringsbesluit.

#### Scenario: Missing role aborts with an error
@e2e exclude covered by tests/Unit/Service/MandaatImportServiceTest.php::testImportFailsOnUnknownRole (phpunit)

- GIVEN an import where a row references role "Wethouder RO" not present in OrganisatieRol
- WHEN the import is parsed
- THEN the service SHALL report an error "Role 'Wethouder RO' not found in registry"

#### Scenario: Diff classifies rows against the prior version
@e2e exclude covered by tests/Unit/Service/MandaatImportServiceTest.php::testTheWholeDiffAndTheApprovalOfAReimport (phpunit)

- GIVEN a prior mandateringsbesluit exists
- WHEN a new import is parsed
- THEN the result SHALL classify each mandaatNummer as NEW, CHANGED, REMOVED, or UNCHANGED
- AND the import preview SHALL include `newCount`, `changedCount`, and `removedCount`

### Requirement: Import Approval Finalisation

On approval the import SHALL activate the new besluit and supersede the prior one.

#### Scenario: Approval activates the new besluit and vervalt the prior
@e2e exclude covered in part by tests/Unit/Service/MandaatMatrixScenariosTest.php::testApprovingAnImportActivatesTheNewBesluitAndLapsesThePriorOne and tests/Unit/Service/MandateApprovalScenarioTest.php::testApprovalAdoptsTheNewDecisionWithEveryMandateAndLapsesThePrior (phpunit): the new decision becomes determined, every one of its mandates becomes active, the prior decision with the same number lapses with an expiry date, and a decision under another number is left alone. Spec drift: the code names the states determined and lapsed, and sets the prior decision's expiry to the moment of approval (which is the new decision's in-force date only when it declares none of its own), not the day before the new decision takes effect

- GIVEN a concept MandateringsBesluit with concept Mandaat records and a prior active besluit
- WHEN the user calls `POST /api/mandate/import/{importId}/approve`
- THEN the new MandateringsBesluit status SHALL become "vastgesteld" and its Mandaat records "active"
- AND the prior MandateringsBesluit status SHALL become "vervallen" with `vervalDatum` set to the
  day before the new inwerkingtreding

### Requirement: Authorization Guard on Case Decisions

The system SHALL invoke `MandaatCheckService.isAuthorized()` before any case decision that has a
mandate requirement executes, blocking and escalating on denial and proceeding on success.

#### Scenario: Authorized decision proceeds and is logged
@e2e exclude covered in part by tests/Unit/Service/MandaatCheckServiceTest.php::testAuthorizedWhenRoleHoldsAndUnderPlafond and tests/Unit/Service/MandaatGebruikServiceTest.php::testLogMandaatGebruikSavesTheRow (phpunit): a role that holds the mandate under its ceiling is authorized, and a use is saved as a row. Spec drift: no CaseDecisionActionListener exists at HEAD, so nothing calls `isAuthorized()` before a decision and nothing logs the use after it

- GIVEN a case decision "Vergunning verlenen" requiring a mandate, attempted by a user who holds it
- WHEN the decision action is triggered
- THEN the `CaseDecisionActionListener` SHALL call `isAuthorized()` and receive `{authorized: true}`
- AND the decision SHALL proceed
- AND a MandaatGebruik log entry SHALL be created after the decision completes

#### Scenario: Unauthorized decision is blocked and escalated
@e2e exclude covered in part by tests/Unit/Service/MandaatCheckServiceTest.php::testNotAuthorizedWhenRoleDoesNotHold and ::testPlafondOverschreden (phpunit): a mandate the role does not hold, or a ceiling exceeded, gives an unauthorized verdict; no CaseDecisionActionListener exists at HEAD, so the blocking of the decision and the dispatch of the escalation are spec drift

- GIVEN a case decision requiring a mandate the user does not hold
- WHEN the decision action is triggered
- THEN the listener SHALL receive `{authorized: false}`
- AND the decision SHALL NOT execute
- AND an escalation SHALL be dispatched and an error returned to the UI offering escalation

#### Scenario: Decisions without a mandate requirement are unaffected
@e2e exclude spec drift, no test can hold: no CaseDecisionActionListener exists at HEAD, so there is no listener that lets a decision without a mandate requirement through. The spec needs a decision: build the listener, or drop the scenario

- GIVEN a case decision that has no mandate requirement
- WHEN the decision action is triggered
- THEN the listener SHALL allow it to proceed without an authorization check or MandaatGebruik log

### Requirement: Immutable MandaatGebruik Audit Log

The `MandaatGebruikService` SHALL create a write-once MandaatGebruik record per authorized
decision, snapshotting role, mandate, and conditions, and SHALL reject mutation attempts.

#### Scenario: Snapshot captured atomically on authorized decision
@e2e exclude covered in part by tests/Unit/Service/MandaatGebruikServiceTest.php::testLogMandaatGebruikSavesTheRow (phpunit): the saved row carries `caseId`, `decisionId`, `mandateId`, `userId`, `moment`, the role snapshot, the terms used and `mandateVersionId`. Spec drift: `mandateVersionId` is set to the mandate id (there is no version id), no lock is set on the record, and nothing ties the write to the decision's own transaction

- GIVEN an authorized decision by Alice (role "Senior Vergunningverlener") using mandate M.3.1.2
- WHEN the MandaatGebruik entry is created
- THEN it SHALL record `caseId`, `decisionId`, `mandateId`, `userId`, `moment`,
  `roleOnMomentFromDecision` (role snapshot), `usedTerms` (conditions applied) and
  `mandateVersionId`
- AND the record SHALL be locked

#### Scenario: Update attempt is rejected
@e2e exclude spec drift, no test can hold: `MandaatGebruikService` has no update or delete and sets no lock, and no register fragment of this app declares the `mandaat-gebruik` schema as locked or answers 403, so an update through OpenRegister's API is not refused by anything in this repository. The spec needs a decision: declare the schema write-once, or drop the scenario

- GIVEN an existing MandaatGebruik record
- WHEN any client attempts to update or delete it via the API
- THEN the system SHALL respond 403 Forbidden and the record SHALL remain unchanged

#### Scenario: Audit trail queryable per zaak
@e2e exclude covered by tests/Unit/Service/MandaatMatrixScenariosTest.php::testTheAuditTrailOfAZaakKeepsItsSnapshots (phpunit)

- GIVEN a zaak with multiple logged decisions
- WHEN `getDecisionAuditTrail(zaakId)` is called
- THEN it SHALL return all MandaatGebruik entries for that zaak with their snapshots intact

### Requirement: Effective-Dated Mandate Resolution

The `MandaatQueryService` SHALL resolve the mandate version effective on a given decision date, and
authorization SHALL use that version.

#### Scenario: Authorization uses the version effective on the decision date
@e2e exclude spec drift, no test can hold: there is no `MandaatQueryService` or `getMandaatAsOf` at HEAD, and `MandaatCheckService` does not resolve a mandate version by date, so the plafond check cannot use the version in force on 2026-06-25. The spec needs a decision: build the as-of lookup, or drop the scenario

- GIVEN mandate M.3.1.1 v1 (plafond €50.000, effective through 2026-06-30) and v2 (plafond
  €100.000, effective from 2026-07-01)
- WHEN on 2026-06-25 a user attempts a decision with bouwsom €75.000
- THEN `getMandaatAsOf("M.3.1.1", 2026-06-25)` SHALL return v1
- AND the plafond check SHALL use €50.000, yielding `plafond_overschreden`
- AND the system SHALL offer to schedule the decision for 2026-07-01 or later to use v2

#### Scenario: Audit snapshot is not re-evaluated against later versions
@e2e exclude covered in part by tests/Unit/Service/MandaatMatrixScenariosTest.php::testTheAuditTrailOfAZaakKeepsItsSnapshots (phpunit): the trail of a zaak returns the stored rows as they were saved, with their snapshots, and evaluates nothing. Not tested: a later version being activated, which does not exist at HEAD (see the scenario above)

- GIVEN a decision made 2026-03-15 using v1
- WHEN an auditor reviews the zaak on 2026-07-01 after v2 activated
- THEN the audit trail SHALL show v1 (plafond €50.000) as used
- AND the system SHALL NOT re-evaluate the decision against v2

### Requirement: Conflict of Interest Detection

The `ConflictOfInterestService` SHALL detect when a decision-maker is related to the applicant and
SHALL block such decisions. It SHALL read the decision-maker's partner, parents and children from
the population register through integriq, reached by class name at runtime, and SHALL hold no
registry client of its own. The answer of the check SHALL say what the relation step did:

- When the read answers and names the applicant, the check SHALL return a conflict whose reason is
  the relation (`partner`, `parent` or `child`).
- When the read answers and does not name the applicant, the check SHALL return no conflict with
  `relationCheck: checked`.
- When the read is not there to be asked (integriq is not installed, integriq has no relation read,
  or integriq's BRP source does not allow relation fields), the check SHALL return no conflict with
  `relationCheck: not-available` and the reason. It SHALL NOT return an answer that reads like a
  relation step that ran.
- When the read is allowed and gives no answer, the check SHALL return a conflict with the reason
  `relatie_onbepaald`.

`isAuthorized()` SHALL carry `relationCheck` and its reason on every verdict it gives after the
check. No burgerservicenummer SHALL be logged, and numbers SHALL be compared as hashes.

#### Scenario: Automatic BRP conflict blocks the decision
@e2e exclude covered in part by tests/Unit/Service/ConflictOfInterestServiceTest.php::testARelationToTheApplicantIsAConflict and tests/Unit/Service/MandaatCheckServiceTest.php::testTheWholeVerdictAllowedAndRefused (phpunit): a relation to the applicant makes checkConflict return conflict true with the relation as reason, and isAuthorized then refuses with belangenconflict and that reason. The escalation to a different role holder is not built: MandaatCheckService refuses and triggers nothing.

- GIVEN a zaak whose applicant BSN is related (e.g. spouse) to the deciding user
- AND integriq's BRP source allows relation fields
- WHEN the user attempts a decision on this zaak
- THEN `checkConflict(userId, zaakId)` SHALL return `{conflict: true}` with the relation as reason
- AND `isAuthorized()` SHALL return `{authorized: false, reden: "belangenconflict"}`
- AND an escalation to a different role holder SHALL be triggered

#### Scenario: Without integriq the relation step says so
@e2e exclude covered by tests/Unit/Service/ConflictOfInterestServiceTest.php::testARelationStepThatCannotRunSaysNotAvailable and tests/Unit/Service/MandaatCheckServiceTest.php::testARelationStepThatCouldNotRunTravelsWithTheVerdict (phpunit)

- GIVEN an instance without integriq, or with a BRP source that does not allow relation fields
- WHEN the user attempts a decision on a zaak with a natural-person applicant
- THEN `checkConflict()` SHALL return `{conflict: false, relationCheck: "not-available"}` with the reason
- AND `isAuthorized()` SHALL carry `relationCheck: "not-available"` on its verdict
- AND no request SHALL be made to the population register

#### Scenario: A registry that does not answer blocks
@e2e exclude covered by tests/Unit/Service/ConflictOfInterestServiceTest.php::testARelationReadThatGetsNoAnswerBlocks and ::testARelationReadThatThrowsBlocks (phpunit)

- GIVEN integriq's BRP source allows relation fields
- AND the registry refuses, fails or answers without the person
- WHEN the user attempts a decision on this zaak
- THEN `checkConflict()` SHALL return `{conflict: true, reason: "relatie_onbepaald"}`

#### Scenario: Manual conflict registration blocks the decision

- GIVEN a user with no automatic conflict who registers one with a reason
- WHEN they submit "Register interest conflict"
- THEN the case SHALL record the conflict flag and reason
- AND the user SHALL be prevented from executing the decision
- AND an escalation to an alternative mandaathouder SHALL be triggered

### Requirement: Mandate Matrix Admin Panel

The system SHALL provide an admin settings page with tabs for Besluiten, Rollen, Toewijzingen, and
Import, allowing admins to view and edit mandaten per mandateringsbesluit.

#### Scenario: Admin edits a mandate

- GIVEN an admin opens Settings > Mandate Matrix > Besluiten
- WHEN they select an active mandateringsbesluit and click Edit on a Mandaat
- THEN the MandaatEditor SHALL show fields mandaatNummer, omschrijving, bevoegdheidType,
  wettelijkeGrondslag, a voorwaarden editor (plafond_bedrag, subdelegatie_toegestaan), validity
  date pickers, and a role selector
- AND saving SHALL persist the change via the backend mandate endpoint

### Requirement: OrganisatieRol and Toewijzing Management

The admin panel SHALL allow managing the role hierarchy and person-to-role assignments, including
waarnemer assignments, with referential-integrity guards.

#### Scenario: Role deletion blocked when referenced
@e2e exclude covered by tests/Unit/Service/Mandaat/MandaatRegistryServiceTest.php::testRefusesARoleReferencedByAMandaat, ::testRefusesARoleWithAnOpenEndedAssignment, ::testAFutureEndDateStillBlocksDeletion and ::testReportsBothBlockerKinds (phpunit)

- GIVEN an OrganisatieRol referenced by a Mandaat or an active MedewerkerRolToewijzing
- WHEN an admin attempts to delete it
- THEN the system SHALL block the deletion with an error

#### Scenario: Waarnemer assignment created

- GIVEN the Toewijzingen tab is open
- WHEN an admin adds an assignment selecting a person, role, start date, and type "waarnemer"
- THEN a MedewerkerRolToewijzing SHALL be created with `toewijzingType: "waarnemer"`
- AND the assignment SHALL be visually distinguished from primair assignments in the table

#### Scenario: Ending an assignment

- GIVEN an active MedewerkerRolToewijzing
- WHEN the admin clicks "End assignment" and confirms a date
- THEN `toewijzingTotEnMet` SHALL be set to that date

#### Scenario: A role's permissions come from OpenRegister's catalogue

- GIVEN OpenRegister publishes its permission catalogue at `GET /apps/openregister/api/permissions`
- WHEN an admin creates or edits a role
- THEN the role editor SHALL offer the catalogue's verbs as a multi-select, each labelled with its verb and the app that owns it
- AND the role SHALL be saved with the picked verbs in `permissions`
- AND the editor SHALL say when the deny is staged (`denyEnforcement: staging`), so a rule is not shown as refusing anyone yet
- AND when the catalogue cannot be read the editor SHALL say so and keep the role's stored verbs unchanged, never offering an invented vocabulary

### Requirement: User-Facing Bevoegdheden View

The case detail page SHALL provide a bevoegdheden view showing the mandate matrix for the case's
zaaktype filtered by the user's current role(s).

#### Scenario: Bevoegdheden matrix filtered by role

- GIVEN a zaakbehandelaar with role "Vergunningverlener" opens a zaak of type "Omgevingsvergunning"
- WHEN they open the bevoegdheden panel
- THEN the panel SHALL show only the mandaten their role(s) hold for this zaaktype, with columns
  Mandaat, Omschrijving, Plafond, Subdelegatie, current validity, and validity period
- AND a "What can I do?" filter SHALL show only decision types the user can unilaterally execute

### Requirement: Mandate Detail and Role Holders

The bevoegdheden view SHALL expand a mandate row to show its detail, current role holders, any
waarnemer relationship, and the mandateringsbesluit source.

#### Scenario: Row detail shows role holders and source

- GIVEN the bevoegdheden view is open
- WHEN the user clicks a mandate row
- THEN the panel SHALL expand to show the mandate description, wettelijke grondslag link, current
  role holders (people in the role today), and the MandateringsBesluit source reference
- AND if the user is acting as a waarnemer, the panel SHALL note they are substituting for the
  primary role holder

### Requirement: Authorization and Escalation Test Coverage

The system SHALL include unit and integration tests covering the authorization verdict and the
escalation workflow.

#### Scenario: Unit tests cover the verdict matrix

- GIVEN the MandaatCheckService test suite
- WHEN it runs
- THEN it SHALL assert authorized, niet_bevoegd, plafond_overschreden,
  subdelegatie_niet_toegestaan, waarnemer, and temporal-version paths, and SHALL pass

#### Scenario: Integration tests cover the escalation workflow

- GIVEN the escalation workflow integration test
- WHEN it runs
- THEN it SHALL assert escalation creation on plafond overshoot, approval executing the decision
  with MandaatGebruik logged, rejection leaving the case unchanged, and personnel-change rerouting,
  and SHALL pass

#### Scenario: Authorization guard verified on case decisions

- GIVEN the case-decision authorization integration test
- WHEN it runs
- THEN it SHALL assert that an authorized user's decision succeeds and is logged, an unauthorized
  user's decision is blocked with an escalation, and a waarnemer is authorized with a waarnemer
  flag, and SHALL pass

### Requirement: Spec Traceability and Admin Documentation

Every new public service method SHALL carry an `@spec` tag, and admin documentation SHALL describe
the mandate-matrix operations.

#### Scenario: @spec tags present on new services

- GIVEN the new mandate-matrix service classes
- WHEN they are inspected
- THEN each SHALL have a file-level `@spec` docblock and each public method SHALL link to the
  relevant requirement via an `@spec` tag

#### Scenario: Admin guide documents import and role management

- GIVEN the admin documentation
- WHEN it is reviewed
- THEN it SHALL describe the decidesk import workflow, role-hierarchy setup, waarnemer assignment,
  and troubleshooting for missing roles and validation errors

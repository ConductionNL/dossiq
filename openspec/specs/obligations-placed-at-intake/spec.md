---
status: done
status-note: Synced 2026-12-03 from the archived change obligations-placed-at-intake; checked live with portaliq cosign-waits-on-the-case (Task 5).
---
# obligations-placed-at-intake Specification

## Purpose

A form can ask the case it opens to wait on somebody outside the organisation, such as a second person who signs. The case carries what it waits on in `intakeObligations`; dossiq places an obligation for each entry, lets the named person settle it from the portal, and applies the kind's rule when they refuse or the due date passes.

## Requirements

### Requirement: A case opened with intake obligations waits on them

When a case is received (created, or sent from draft) with entries in `intakeObligations` whose state is `awaiting`, dossiq SHALL place one obligation per entry on the case, with the entry's kind, the person's name, the due date and source `intake:<case>:<kind>`. The obligation SHALL block what the case type declares for that kind, and the closing statuses when the case type does not declare the kind. A second receipt of the same case MUST NOT place a second obligation. When the case is created where dossiq cannot write (a resident's submit from the portal runs in OpenRegister's anonymous app scope), the placing SHALL be queued and run off the request, with no user, so a case of the portal's organisation is read and written; the daily lapse job SHALL run the same way.

#### Scenario: A request that needs a second signer
@e2e exclude covered by tests/Unit/Service/Obligations/IntakeObligationsTest.php::testAReceivedCaseWaitsOnWhatTheFormAskedFor (phpunit)
- **GIVEN** a case type whose obligation kind `cosign` is titled "the second signature"
- **WHEN** the portal opens a case with an `intakeObligations` entry of kind `cosign` for Henk de Vries, due 22 October 2026
- **THEN** the case carries an open obligation "the second signature" for Henk de Vries, due 22 October 2026, and the case cannot be closed while it is open

#### Scenario: The same case received twice
@e2e exclude covered by tests/Unit/Service/Obligations/IntakeObligationsTest.php::testAnObligationIsPlacedOnce and tests/Unit/Listener/Registrar/IntakeObligationListenerRegistrarTest.php::testBothIntakeMomentsReachTheListener (phpunit)
- **WHEN** the created event and the activation of the same case both arrive
- **THEN** the case carries one obligation for the entry

### Requirement: The holder settles an intake obligation from the portal

`POST /api/portal/obligations/settle` SHALL accept a request carrying portaliq's signed `X-Portal-Subject` assertion and `case`, `kind` and `answer`. Answer `sign` SHALL meet the obligation and record the assertion's subject and level of assurance on it; the case's entry SHALL read `signed`. A request without a valid assertion MUST be refused with 401. Each entry SHALL carry either the pseudonymous portal subject of the person the form named (`holderSubject`) or, when the form named that person by e-mail, a `claimDigest`: the lower-case hex sha256 of the one-time code the portal mailed them, upper-cased with everything but A-Z and 0-9 removed. Only the `holderSubject` MAY settle a bound entry, with or without a code. An entry without a `holderSubject` MAY be settled by the request whose `code` matches its `claimDigest`: that settlement SHALL record the assertion's subject as the entry's `holderSubject` and remove the digest, so afterwards only that subject may answer. Any other subject, a wrong or missing code, and an entry with neither MUST be refused with 403. The case's own portal subject MUST NOT settle it, even with the right code (403), and an entry that is no longer awaiting MUST NOT be answered again (409).

`POST /api/portal/obligations/open` SHALL take the same assertion and `case`, `kind` and `code`, apply the same refusals in the same order, write nothing, and answer the entry's title, holder name and due date with the case's reference, title, description and received date, so the portal can show the holder what they sign.

#### Scenario: Henk signs
@e2e exclude covered by tests/Unit/Service/Obligations/IntakeObligationsTest.php::testTheHolderSigns (phpunit)
- **WHEN** Henk signs in on the portal and signs Sanne's request
- **THEN** the obligation is met with Henk's portal subject and level of assurance, and the case's entry reads `signed`

#### Scenario: Sanne tries to sign her own request
@e2e exclude covered by tests/Unit/Service/Obligations/IntakeObligationsTest.php::testTheApplicantCannotSignForThemselves (phpunit)
- **WHEN** the assertion's subject is the case's portal subject
- **THEN** dossiq answers 403 and nothing changes

#### Scenario: Henk was named by e-mail
@e2e exclude covered by tests/Unit/Service/Obligations/IntakeObligationsTest.php::testTheMailedCodeBindsTheSignerAndSigns (phpunit)
- **GIVEN** the entry has no holder subject and the digest of the code mailed to Henk
- **WHEN** Henk signs in on the portal and signs with that code
- **THEN** the obligation is met, the entry reads `signed` with Henk's portal subject as its holder, and the digest is gone

#### Scenario: A wrong code
@e2e exclude covered by tests/Unit/Service/Obligations/IntakeObligationsTest.php::testAClaimNeedsTheRightCodeAndAnotherPerson (phpunit)
- **WHEN** a signed-in portal subject signs an entry without a holder subject with a code that does not match its digest
- **THEN** dossiq answers 403 and nothing changes

#### Scenario: Somebody else who knows the case id
@e2e exclude covered by tests/Unit/Service/Obligations/IntakeObligationsTest.php::testOnlyTheEntrysHolderMaySettleIt (phpunit)
- **WHEN** a signed-in portal subject that is not the entry's holder subject signs or refuses
- **THEN** dossiq answers 403 and nothing changes

### Requirement: A refused or lapsed intake obligation follows its kind's rule

A case type's obligation kind SHALL declare `whenUnmet`: `stay` (the default) keeps the obligation open and blocking, `withdraw` withdraws it with the reason, releasing the case. Answer `refuse` SHALL apply that rule and mark the entry `refused`. A daily job SHALL mark each awaiting entry whose due date has passed `expired` and apply the same rule.

#### Scenario: Nobody signs in time
@e2e exclude covered by tests/Unit/Service/Obligations/IntakeObligationsTest.php::testAPassedDueDateLapses (phpunit), which marks the entry expired and leaves the obligation open under `stay`
- **GIVEN** the kind declares `whenUnmet: stay`
- **WHEN** the daily job runs on 23 October 2026 and the entry was due 22 October 2026
- **THEN** the entry reads `expired` and the obligation stays open, so a handler decides what the case does next

#### Scenario: The second signer refuses
@e2e exclude covered by tests/Unit/Service/Obligations/IntakeObligationsTest.php::testARefusalFollowsTheKindsRule (phpunit), which marks the entry refused and withdraws the obligation under `withdraw`
- **GIVEN** the kind declares `whenUnmet: withdraw`
- **WHEN** Henk chooses to refuse
- **THEN** the entry reads `refused` and the obligation is withdrawn with the reason

# case-management Delta: cases-are-archival-no-delete

**Status**: draft

## ADDED Requirements

### Requirement: No case delete succeeds, and a refusal says why (REQ-CM-35)

No user-driven delete of a `case` SHALL succeed (REQ-CM-90): the `case`
schema declares `x-openregister-archival`, so OpenRegister's object API SHALL
refuse every such delete with **403** `SCHEMA_ARCHIVAL_IMMUTABLE`, held or
not, and the case SHALL be unchanged. On the path that still removes a case
(the archival destruction list), a delete SHALL be refused while any of these
hold: an open statutory term (`deadlineInstance` in `lopend`, `verlengd` or
`paused`), a case naming it as `parentCase`, an active legal hold, or a closed
case still inside its retention period; that refusal SHALL name every rule
that holds in one message.

#### Scenario: An open term blocks the delete
@e2e tests/e2e/case-delete-guard.spec.ts

- **GIVEN** an open case with a running beslistermijn
- **WHEN** you delete the case through the object API
- **THEN** the delete SHALL be refused with status 403
- **AND** the case SHALL still be there

#### Scenario: Two rules are named together
@e2e exclude covered by CaseDeleteGuardListenerTest over the store stub; no user door reaches the listener since the case schema is archival

- **GIVEN** a case with a sub-case and a running term
- **WHEN** the delete event fires
- **THEN** the event SHALL be stopped
- **AND** the message SHALL name both the sub-case and the term

#### Scenario: A free case is not deleted either
@e2e tests/e2e/case-delete-guard.spec.ts

- **GIVEN** a closed case past its retention with no sub-cases and no hold
- **WHEN** you delete it through the object API
- **THEN** the delete SHALL be refused with status 403
- **AND** the case SHALL still be there; it leaves only through a destruction list

### Requirement: A case is never deleted; it is withdrawn or closed (REQ-CM-90)

A case SHALL NOT be deleted by any role. `POST /api/case/{caseId}/delete`
SHALL answer **403** with the code `cases_are_archival` and SHALL NOT ask
OpenRegister to delete, soft-delete or move the case. A case SHALL end through
the lifecycle's ending acts, withdraw (`abort`) or close (`finish`), and SHALL
leave the register only through an archival destruction list once its
retention has run out. The case pages SHALL offer withdraw and close and SHALL
NOT offer a delete.

#### Scenario: A handler tries to delete a case
@e2e tests/e2e/case-delete-guard.spec.ts

- **GIVEN** a handler who may change the case
- **WHEN** they send a delete for the case
- **THEN** the answer SHALL be 403 with code `cases_are_archival`
- **AND** the case SHALL be unchanged

#### Scenario: An administrator tries to delete a case

- **GIVEN** an administrator
- **WHEN** they send a delete for any case
- **THEN** the answer SHALL be 403 with code `cases_are_archival`

#### Scenario: A case started by mistake is withdrawn

- **GIVEN** an open case the requester no longer wants
- **WHEN** the handler opens the case's lifecycle menu
- **THEN** the menu SHALL offer to withdraw and to close the case
- **AND** SHALL NOT offer to delete it

#### Scenario: There is no deleted cases page

- **GIVEN** the app's manifest and menu layouts
- **WHEN** they are read
- **THEN** no page SHALL read `/api/cases/deleted` and no menu entry SHALL lead to one

## MODIFIED Requirements

### Requirement: Restoring and destroying are separate, recorded acts (REQ-CRW-02)

A case soft-deleted before cases became archival MAY still be restored by
API, and restoring SHALL record who restored it and when. Destroying such a
case SHALL be a second act, SHALL record who decided, SHALL be permitted only
to the role the case type declares, and SHALL also destroy the process data
behind the case. No new case enters this state.

#### Scenario: a case is got back

- **GIVEN** a case soft-deleted before cases became archival
- **WHEN** a handler restores it through the API
- **THEN** the case SHALL be live again
- **AND** the restore SHALL record who and when

#### Scenario: only the declared role destroys

- **GIVEN** a case type declaring a destroying role
- **WHEN** a handler without that role tries to destroy a soft-deleted case
- **THEN** the act SHALL be refused

#### Scenario: nothing survives a destruction

- **GIVEN** a destroyed case
- **WHEN** its task history and notes are searched for
- **THEN** none SHALL remain

## REMOVED Requirements

### Requirement: A held case cannot be deleted, and you are told why (REQ-CM-35)

**Reason**: no user-driven delete of a case succeeds any more (REQ-CM-90), so its scenario "A free case is deleted" no longer holds. The requirement returns under ADDED as "No case delete succeeds, and a refusal says why (REQ-CM-35)", same id, with the refusal rules of the destruction-list path.

**Migration**: none for callers; a case delete answers 403 `SCHEMA_ARCHIVAL_IMMUTABLE`.

### Requirement: A deleted case is recoverable for a stated period (REQ-CRW-01)

**Reason**: cases are archival and are never deleted (Ruben, 17 November
2026), so there is no recycle state for a case to enter and no window to
keep over it.

**Migration**: end the case with withdraw (`abort`) or close (`finish`).
A case leaves the register only through an archival destruction list.

### Requirement: The deleted lens MUST list every deleted case the caller may see

**Reason**: superseded with `deleted-cases-read-the-case-table`; the Deleted
cases page is removed.

**Migration**: none; no new case can be deleted.

# federated-case-collaboration Specification

## Purpose
Extend dossiq's existing in-instance case sharing/transfer (`CaseSharingService::createPartnerShare`, `CaseTransferService`) to work across Nextcloud instances over OpenRegister's OCM federation leaf, closing the "Planned" cross-organization sharing, activity feed and handoff-workflow items in `docs/Features/case-sharing-collaboration.md`. Dossiq owns case-domain semantics (what crosses the boundary, authority, custody); OpenRegister's `FederationShareService`/`FederatedShareMapper`/`OpenRegisterCloudFederationProvider` own OCM transport, token minting, and revocation-status storage.

## Requirements

### Requirement: Federated Case Share Is A Redacted Snapshot, Never The Live Case

Dossiq SHALL create a federated case share by building a purpose-made `caseFederatedShare` object containing only fields from a hard-coded allow-list and document references actually attached to the case, and SHALL share that object — never the live case object — through OpenRegister's `FederationShareService::createOutgoingShare()` with `permissions: 'read'`. A field or document not explicitly selected, or a field outside the allow-list, SHALL NOT cross the boundary. Requesting a disallowed field SHALL fail the whole request with an explicit error, not silently drop the field.

#### Scenario: Creating a federated share includes only allow-listed fields
@e2e exclude covered by tests/Unit/Service/CaseSharingServiceFederationTest.php::testCreateFederatedShareIncludesOnlyAllowListedFields (phpunit)

- **GIVEN** a case with fields `title`, `description`, `status`, and a sensitive internal field `internalRiskScore`
- **WHEN** a handler creates a federated share selecting `title` and `status`
- **THEN** the persisted `caseFederatedShare.fieldSnapshot` SHALL contain exactly `title` and `status`
- **AND** `internalRiskScore` SHALL NOT appear anywhere in the snapshot or the OR-federation-served response

#### Scenario: Requesting a disallowed field fails loudly
@e2e exclude covered by tests/Unit/Service/CaseSharingServiceFederationTest.php::testCreateFederatedShareRejectsDisallowedField (phpunit)

- **GIVEN** a case and a handler with access to it
- **WHEN** the handler requests a federated share including a field not on `FEDERATION_ALLOWED_FIELDS`
- **THEN** the request SHALL fail with an explicit error
- **AND** no `caseFederatedShare` object or OR `FederatedShare` SHALL be created

#### Scenario: The relations mirror is never exposed on a federated payload
@e2e exclude covered by tests/Unit/Service/CaseSharingServiceFederationTest.php::testSelfAndRelationsCanNeverCrossTheBoundary (phpunit)

- **GIVEN** a case whose OR object carries `@self.relations`
- **WHEN** a federated share is created, even if `@self` or `relations` is included in the requested field list
- **THEN** the resulting snapshot SHALL NOT contain an `@self` or `relations` key


---

### Requirement: Only The Case Snapshot And The Transfer Record Are Federatable, And A Share Names Its Payload

The `caseFederatedShare` schema SHALL declare `configuration.federatable: true`, and so SHALL the `caseTransfer`
schema, whose record a cross-instance transfer points its read-write, object-scoped share at (see the transfer
requirement below). No other dossiq schema SHALL declare it, so OpenRegister refuses a federated share of the live case
or any other record. A federated case share
SHALL name what crosses as `["data"]`: the snapshot's fields and document references, never its files or timeline.
Dossiq SHALL register no cloud federation provider of its own.

#### Scenario: a case summary is shared
@e2e exclude covered by tests/Unit/Service/Sharing/FederatedCaseShareServiceTest.php::testCreateRecordsMintsAndActivates and tests/Unit/Settings/CaseShareFederatableDeclarationTest.php::testOnlyTheSnapshotIsFederatable (phpunit)
- **GIVEN** a handler shares a case summary with `bob@partner.example`
- **WHEN** dossiq asks OpenRegister for the outgoing share
- **THEN** the share points at the `caseFederatedShare` snapshot with `permissions: read` and `crosses: ["data"]`, and
  OpenRegister accepts it because the schema declares itself federatable

#### Scenario: the live case cannot be federated
@e2e exclude covered by tests/Unit/Settings/CaseShareFederatableDeclarationTest.php::testOnlyTheSnapshotIsFederatable (phpunit)

- **GIVEN** a share request for an object of the `case` schema
- **WHEN** OpenRegister checks it
- **THEN** it is refused, because `case` does not declare `federatable`

#### Scenario: a transfer to another instance mints its share
@e2e exclude covered by tests/Unit/Service/CaseTransferServiceFederationTest.php::testInitiateFederatedTransferMintsReadWriteTransferScopedShare (phpunit)

- **GIVEN** a handler initiates a transfer with a `remoteCloudId`
- **WHEN** dossiq asks OpenRegister for the transfer-scoped share
- **THEN** OpenRegister accepts it because `caseTransfer` declares itself federatable, and the share points at the
  transfer record only

### Requirement: Federated Share Revocation Is Immediate And Single-Sourced

Dossiq SHALL revoke a federated case share by setting the underlying OpenRegister `FederatedShare.status` to `revoked` via `FederationShareService::setStatus()`. Every downstream check (OR's own federation-object read endpoint, dossiq's transfer-token resolution, dossiq's remote-activity token resolution) SHALL consult that same status column, so revocation takes effect immediately across all surfaces without a separate dossiq-side flag to keep in sync.

#### Scenario: A revoked federated share can no longer authenticate any remote action

- **GIVEN** an accepted federated case share with an active OR `FederatedShare`
- **WHEN** the owning org revokes the share
- **THEN** the OR `FederatedShare.status` SHALL become `revoked`
- **AND** a subsequent remote request bearing that share's token SHALL be rejected by dossiq's own token-resolution checks

@e2e exclude Revocation-status propagation is a same-process check (one DB row read by two code paths), verified by PHPUnit; no distinct browser UI surface beyond the existing "Revoke" action already covered by the wired sharing tab.

#### Scenario: A share whose case cannot be resolved is acted on by nobody
@e2e exclude covered by tests/Unit/Controller/CaseFederationShareGateGoldenTest.php::testAShareWithoutAResolvableCaseIsNotFound (phpunit)

- **GIVEN** a federated share id that is unknown, cannot be read, or names no case
- **WHEN** a signed-in user revokes it, posts activity on it or lists its activity
- **THEN** dossiq SHALL answer 404 `Federated share not found` and reach no service
- **AND** a share whose case resolves SHALL still pass only for a user who may reach that case (403 otherwise)


---

### Requirement: Federated Sharing Fails Closed When The OR Federation Leaf Is Unavailable

Unlike `canUserAccessCase()` (which fails open when OpenRegister is unavailable, since there is nothing to protect on a same-instance-only setup), every federated-sharing, federated-activity and federated-transfer method SHALL fail closed — return an explicit error and perform no write — when OpenRegister or its federation classes (`FederationShareService`, `FederatedShareMapper`) are unavailable.

#### Scenario: Federated share creation refuses to proceed without the OR federation leaf
@e2e exclude covered by tests/Unit/Service/Sharing/FederatedCaseShareServiceTest.php::testCreateRefusesBeforeReading (phpunit)

- **GIVEN** OpenRegister is not installed, or an older OpenRegister without the federation classes is installed
- **WHEN** a handler attempts to create a federated case share
- **THEN** the call SHALL return an error
- **AND** no `caseFederatedShare` object SHALL be persisted


---

### Requirement: Shared Activity Stream Is Async, Append-Only, Scoped To One Federated Share

Dossiq SHALL provide a collaboration activity stream (`caseFederatedActivity`) scoped to exactly one federated case share, postable by the owning org (local session, authorized via case access) and by the remote org (authenticated via the federated share's scoped bearer token). Entries SHALL be append-only — an actor SHALL NOT be able to edit or delete another actor's entry. Real-time co-editing SHALL NOT be implemented or implied by this stream; it is documented as async collaboration.

#### Scenario: A local handler posts an activity entry
@e2e exclude covered by tests/Unit/Service/CaseCollaborationServiceTest.php::testLocalHandlerPostsAnActivityEntry (phpunit)

- **GIVEN** an active federated case share
- **WHEN** the owning-org handler (who has case access) posts an activity message
- **THEN** an entry with `actorType: 'local'` SHALL be appended to the share's activity stream

#### Scenario: A remote org posts an activity entry via its scoped token
@e2e exclude covered by tests/Unit/Service/CaseCollaborationServiceTest.php::testRemoteOrgPostsAnActivityEntryViaItsScopedToken (phpunit)

- **GIVEN** an active federated case share with a valid, non-revoked bearer token
- **WHEN** a request bearing that token posts an activity message
- **THEN** an entry with `actorType: 'remote'` and the token's `sharedWith` cloud id SHALL be appended

#### Scenario: A revoked or mismatched token cannot post activity
@e2e exclude covered by tests/Unit/Service/CaseCollaborationServiceTest.php::testRevokedRemoteTokenCannotPostActivity (phpunit)

- **GIVEN** a federated case share that has been revoked, or a token minted for a different share
- **WHEN** a request bearing that token attempts to post an activity entry
- **THEN** the request SHALL be rejected
- **AND** no entry SHALL be appended


---

### Requirement: Case Transfer Extends Across Federation With Idempotent Accept/Reject And A Custody Audit Trail

`CaseTransferService::initiateTransfer` SHALL accept an optional `remoteCloudId`. When set, the service SHALL mint a transfer-scoped OR federated share (`permissions: read-write`, pointed at the transfer object only) used exclusively to authenticate the remote accept/reject call, and SHALL be idempotent per `(caseId, targetOrganization, remoteCloudId)` — a duplicate initiate SHALL return the existing pending/accepted transfer rather than creating a second one. `acceptTransfer`/`rejectTransfer` SHALL append a `custodyAuditTrail` entry on every transition, SHALL be idempotent on a repeated call matching the already-reached status, and SHALL refuse (with an explicit error) any call that would resolve an ambiguous state (e.g. accepting an already-rejected transfer).

#### Scenario: Initiating the same federated transfer twice is idempotent
@e2e exclude covered by tests/Unit/Service/CaseTransferServiceFederationTest.php::testInitiatingTheSameFederatedTransferTwiceIsIdempotent (phpunit)

- **GIVEN** a case, a target organization, and a remote cloud id
- **WHEN** `initiateTransfer` is called twice with the same case/target/remoteCloudId
- **THEN** the second call SHALL return the existing transfer
- **AND** no second `caseTransfer` object SHALL be created

#### Scenario: A remote org accepts a transfer addressed to it via its scoped token
@e2e exclude covered by tests/Unit/Service/CaseTransferServiceFederationTest.php::testRemoteAcceptsTransferViaValidScopedToken (phpunit)

- **GIVEN** a pending federated transfer with a valid `read-write` transfer-scoped token
- **WHEN** the remote org calls the transfer accept endpoint bearing that token
- **THEN** the transfer status SHALL become `accepted`
- **AND** a `custodyAuditTrail` entry with `actorType: 'remote'` SHALL be appended

#### Scenario: A read-only case-share token cannot accept a transfer
@e2e exclude covered by tests/Unit/Service/CaseTransferServiceFederationTest.php::testReadOnlyCaseShareTokenCannotAcceptATransfer (phpunit)

- **GIVEN** a federated case-summary share token (`permissions: 'read'`)
- **WHEN** that token is used to call the transfer accept endpoint
- **THEN** the request SHALL be rejected
- **AND** the transfer status SHALL remain unchanged

#### Scenario: Accepting an already-rejected transfer is refused loudly
@e2e exclude covered by tests/Unit/Service/CaseTransferServiceFederationTest.php::testAcceptingAnAlreadyRejectedTransferIsRefusedLoudly (phpunit)

- **GIVEN** a transfer whose status is `rejected`
- **WHEN** an accept call is made against it
- **THEN** the call SHALL return an explicit error
- **AND** the transfer status SHALL remain `rejected`

#### Scenario: Repeating an accept call after it already succeeded is a safe no-op
@e2e exclude covered by tests/Unit/Service/CaseTransferServiceFederationTest.php::testRepeatingAnAcceptCallAfterItAlreadySucceededIsASafeNoOp (phpunit)

- **GIVEN** a transfer whose status is already `accepted`
- **WHEN** an accept call is made again with the same remote actor
- **THEN** the call SHALL return the existing transfer data unchanged
- **AND** no duplicate `custodyAuditTrail` entry SHALL be appended

#### Scenario: Local transfer accept/reject requires case access (pre-existing gap fix)
@e2e exclude covered by tests/Unit/Controller/CaseSharingControllerFederationTest.php::testHandleTransferDeniesAUserWithoutCaseAccess and ::testHandleTransferDeniesARejectFromAUserWithoutCaseAccess (phpunit)

- **GIVEN** a pending transfer for a case the caller cannot access
- **WHEN** the caller calls the local (session-authenticated) accept/reject endpoint
- **THEN** the request SHALL be rejected with a 403


---

### Requirement: Every Cross-Org Federation Action Is Audited

Every federated-sharing, federated-activity and federated-transfer action that crosses the org boundary (share create/revoke, activity post from either side, transfer initiate/accept/reject) SHALL emit a structured audit entry via `TenantAuditTrailService`.

#### Scenario: Creating a federated share emits an audit entry
@e2e exclude covered by tests/Unit/Service/CaseSharingServiceFederationTest.php::testCreateFederatedShareEmitsAuditEntry (phpunit)

- **GIVEN** a valid federated-share request
- **WHEN** the share is created
- **THEN** a `TenantAuditTrailService` entry with `action: 'federated_case_share_created'` and the acting user SHALL be emitted


#### Scenario: A federation audit row is anchored on the case and lands
@e2e exclude covered by tests/Unit/Service/TenantAuditTrailServiceTest.php::testAFederationRowAnchorsOnTheCase and ::testACaseAnchoredRowWithoutACaseIsNotClaimed (phpunit)

- **GIVEN** a federation action on a case, whose `tenantId` names the other organisation's cloud id (or nothing, for a local activity post)
- **WHEN** its audit entry is emitted
- **THEN** the durable OpenRegister audit row SHALL be anchored on the case object named in `resource`, not on a tenant object
- **AND** the other organisation's id SHALL stay a field of the row
- **AND** an entry without a case SHALL report `persisted: false` and write no row


---

### Requirement: The Case-Detail Sharing Surface Is Wired, Not Orphaned

The case detail page SHALL offer sharing with another organisation as the dialog "Zaak delen met een andere organisatie", as board DqCaseCollaborate draws it, not as a sidebar tab. The dialog SHALL offer the choice Delen ("U blijft eigenaar; zij werken mee") or Overdragen ("Zij worden eigenaar; u kunt nog meelezen"), the organisation, what they may do, an optional message and "Alleen een deel van de zaakvelden delen", and SHALL be reachable from the real case detail page, not merely present as unreferenced component files. After sharing, the case SHALL show what the other organisation does (opened, document added, handed back).

#### Scenario: The sharing dialog is reachable from a case detail page

- **GIVEN** a user viewing a case's detail page
- **WHEN** they choose to share the case with another organisation
- **THEN** the dialog "Zaak delen met een andere organisatie" SHALL open with Delen and Overdragen
- **AND** no "Sharing" sidebar tab SHALL be present


### Requirement: A transfer hands the case over, and the sender follows its activity (REQ-CRS-42)

Choosing Overdragen SHALL make the other organisation the owner of the case. The sending organisation SHALL keep reading the case and SHALL see each act the receiver records on it.

Rows: `12.28` (dossiq matrix).

#### Scenario: The receiver adds a document
@e2e exclude needs two organisations and an accepted transfer; covered by tests/Unit/Service/Transfer/TransferredCaseFollowTest.php and tests/Unit/Listener/TransferredCaseActListenerTest.php
- **GIVEN** a case transferred to another organisation
- **WHEN** the receiver adds a document
- **THEN** the sender sees "document added" on the case

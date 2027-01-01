---
status: done
status-note: Reverse-synced 2026-06-13 from an archived fully-implemented change; capability code confirmed present on development.
---
# tenant-lifecycle Specification

## Purpose
Suspends, reactivates, and terminates tenants while gating access and synchronising billing with Shillinq. Suspension blocks new cases and pauses billing events while keeping existing cases visible; reactivation restores service and resumes billing; termination finalises billing, revokes API access, and archives tenant data for a retention period before deletion with an immutable deletion-confirmation log entry.
## Requirements
### Requirement: Tenant suspension and reactivation (REQ-008-A)

The system SHALL suspend and reactivate tenants, gating access and pausing billing during suspension and notifying Shillinq.

#### Scenario: Suspension blocks new cases
@e2e exclude The status change itself is OpenRegister's `TenantLifecycleService` now (tenant-organisation-boundary), so its webhook and billing pause are tested there. dossiq's part is covered by tests/Unit/Middleware/MandateValidationMiddlewareTest.php::testASuspendedOrganisationIsRefusedOnADossiqRoute (a suspended organisation gets 403 on a dossiq route) and tests/Unit/Listener/OrganisationStatusChangeListenerTest.php::testSuspendingTakesNoBillingCount (the suspension is written to the tenant trail and takes no billing count) (phpunit)

- **GIVEN** a SaaS provider approves a tenant's suspension request
- **WHEN** `suspend(tenantId, reason)` runs
- **THEN** `Tenant.status` SHALL be "suspended" and case-creation/API requests SHALL return HTTP 403 "Tenant is suspended"
- **AND** existing cases SHALL remain visible and no new billing events SHALL be emitted
- **AND** a Shillinq webhook `{tenant_id, status:"suspended", effective_date}` SHALL be sent

#### Scenario: Reactivation restores service
@e2e exclude The status change is OpenRegister's `TenantLifecycleService`. dossiq's part is covered by tests/Unit/Middleware/MandateValidationMiddlewareTest.php::testTheMandateCheckRunsForOpenRegistersActiveOrganisation (an active organisation is let through to the mandate check again, so case creation works) (phpunit)

- **GIVEN** a suspended tenant is reactivated
- **WHEN** `reactivate(tenantId)` runs
- **THEN** status SHALL be "active", case creation SHALL be restored, billing SHALL resume, and a reactivation webhook SHALL be sent

### Requirement: Tenant termination and data archival (REQ-008-B)

The system SHALL terminate tenants with final billing settlement, access revocation, and retention-bounded data archival.

#### Scenario: Termination settles billing and revokes access
@e2e exclude The status change and the Shillinq webhook are OpenRegister's `TenantLifecycleService`. dossiq's part is covered by tests/Unit/Listener/OrganisationStatusChangeListenerTest.php::testEndingATenantWithUnsettledBillingRecordsTheCount (ending a tenant records its uninvoiced billing events on the tenant trail) and tests/Unit/Middleware/MandateValidationMiddlewareTest.php::testARetainedOrganisationIsRefusedOnADossiqRoute (an ended organisation is refused with 403) (phpunit)

- **GIVEN** a tenant contract ends
- **WHEN** `terminate(tenantId, reason, retentionYears=1)` runs
- **THEN** status SHALL be "terminated", terminatedAt SHALL be set, all pending billing SHALL be finalised with invoiceRef, and a Shillinq termination webhook with the final invoice SHALL be sent
- **AND** all API access SHALL be revoked (JWT validation rejects this tenant; requests return HTTP 403 "This tenant is no longer active.")

#### Scenario: Schema archived then deleted after retention
@e2e exclude spec drift, no test can hold here: nothing in this app archives, exports or deletes a tenant's schemas or writes a deletion-confirmation log entry (no archival job and no retention code for tenants under lib/), and the tenant status change is OpenRegister's `TenantLifecycleService`; the scenario stays with the app that owns the job

- **GIVEN** a terminated tenant
- **WHEN** the archival job runs
- **THEN** basic/standard schemas SHALL be retained offline for the retention period and enterprise schemas exported to cold storage per dataResidency
- **AND** after the retention period the schema SHALL be deleted and an immutable deletion-confirmation log entry SHALL be written


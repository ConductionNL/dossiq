---
status: done
note: Implemented and archived 2026-06-13 (change tenant-zaaksysteem-saas-04). TenantContext + TenantContextMiddleware + TenantIsolationMiddleware shipped and registered. The explicit 404-vs-403 status mapping is deferred ([~]) to downstream tenant-scoped controllers (SaaS chain members 05+); query-level isolation via search_path is in place.
---

# tenant-isolation Specification

## Purpose
Provides request-scoped tenant isolation for the multi-tenant SaaS deployment: a `TenantContext` singleton resolved from the `X-Tenant-Id` header, and middleware that sets the PostgreSQL `search_path` to the tenant's schema so every query is scoped to a single tenant regardless of injected filters.

## Requirements

### Requirement: No dossiq code sets a database search_path (REQ-TIS-001)

dossiq SHALL NOT set or reset a Postgres `search_path`, and SHALL NOT ship
`TenantIsolationMiddleware`, `TenantSchemaProvisioner`, `TenantProvisioningService`,
`TenantSeedService` or `TenantWelcomeMailer`.

#### Scenario: The pipeline is gone
@e2e exclude covered by tests/Unit/Architecture/NoSearchPathTenancyTest.php::testNoCodeLineUnderLibSetsASearchPath (phpunit)
- **GIVEN** the codebase after this change
- **WHEN** every code line under `lib/` is searched, whole-line comments excluded
- **THEN** no line SHALL contain `search_path`
- **AND** `MiddlewareRegistrar` SHALL register no isolation middleware

### Requirement: The hardening checklist attests only controls that run (REQ-TIS-002)

`TenantAuditTrailService::hardeningChecklist()` SHALL cite OpenRegister's organisation row filter
as the tenant isolation control, and SHALL report it `pass` only when a live probe of OpenRegister
says multitenancy is on. When the probe answers false, fails, or OpenRegister is absent, the item
SHALL read `unverified`. No item SHALL cite a schema or a search_path.

#### Scenario: Multitenancy is on
@e2e exclude covered by tests/Unit/Service/TenantAuditTrailServiceTest.php::testTheIsolationItemsCiteTheOpenRegisterRowFilter (phpunit)
- **GIVEN** OpenRegister answers `isMultiTenancyEnabled()` with true
- **WHEN** the checklist is built
- **THEN** `tenant_scoped_queries` SHALL be `pass` and its evidence SHALL name the OpenRegister row filter

#### Scenario: The probe cannot confirm it
@e2e exclude covered by tests/Unit/Service/TenantAuditTrailServiceTest.php::testTheIsolationItemsAreUnverifiedWhenMultitenancyIsOff (phpunit)
- **GIVEN** OpenRegister answers false, or throws, or is not installed
- **WHEN** the checklist is built
- **THEN** `tenant_scoped_queries` and `no_tenant_info_leak` SHALL be `unverified`

### Requirement: Ending a tenancy deletes nothing (REQ-TIS-003)

dossiq SHALL NOT expose a route that deletes a tenant. Ending a tenancy SHALL be a status change.
Operator documentation SHALL NOT name a signal that no code emits.

#### Scenario: No delete route
@e2e exclude covered by tests/Unit/AppInfo/TenantRoutesTest.php::testNoRouteDeletesATenant (phpunit)
- **GIVEN** `appinfo/routes.php` after this change
- **WHEN** the tenant routes are read
- **THEN** none SHALL use the verb `DELETE`

#### Scenario: The runbook names only real signals
@e2e exclude covered by tests/vitest/deploymentRunbookNamesRealSignals.spec.js (a document check, no browser) (vitest)
- **GIVEN** `docs/leverancier-zaakportaal/deployment.md`
- **WHEN** it is searched
- **THEN** it SHALL NOT mention `TENANT_SCHEMA_DELETED` or `archiveAndDelete`

### Requirement: Request-scoped tenant context without a schema (REQ-TIS-004)

The system SHALL maintain a request-scoped tenant context resolved from the session, carrying the
tenant id and slug and no database schema name. Isolation between tenants SHALL be OpenRegister's
organisation row filter, and a lookup of another tenant's resource SHALL answer HTTP 404, not 403,
so tenant existence does not leak.

#### Scenario: The context carries no schema
@e2e exclude covered by tests/Unit/Service/TenantContextTest.php::testTheContextCarriesNoSchema (phpunit)
- **GIVEN** a session whose active tenant resolves
- **WHEN** `TenantContextMiddleware` binds it
- **THEN** `TenantContext` SHALL carry the tenant id and slug
- **AND** no `SET search_path` statement SHALL be issued for the request

#### Scenario: Cross-tenant lookup returns 404
@e2e exclude covered by tests/Unit/Controller/CaseApprovalRouteControllerCoverageTest.php::testShowUnreadableCaseIsNotFound and tests/Unit/Controller/CaseDocumentsDownloadControllerGuardTest.php::testCallerWithoutCaseAccessIsRefusedBeforeAnyDocumentIsRead (phpunit); a case the caller's organisation row filter does not return answers 404 and nothing of it is read. The case page's controllers and the dossier download share that pattern.
@e2e exclude covered by tests/Unit/Controller/CaseApprovalRouteControllerCoverageTest.php::testShowUnreadableCaseIsNotFound (phpunit); a case the caller's organisation row filter does not return answers 404 and the route is never read. The case page's controllers share that pattern; the download-archive controller answers 403 for a refused caller (CaseDocumentsDownloadControllerGuardTest), which is a gap this marker does not cover.
- **GIVEN** a user whose active tenant is A and a case that belongs to tenant B
- **WHEN** the user asks for that case
- **THEN** OpenRegister's row filter SHALL return no row
- **AND** the application SHALL respond HTTP 404, not HTTP 403

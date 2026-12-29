---
status: done
retrofit: true
---

# Multi-Tenancy Specification

## Purpose


Provide per-tenant isolation for dossiq by mapping each tenant 1:1 to an OpenRegister `Organisation` entity (per ADR-022) and delegating lifecycle state-machine to OR's `TenantLifecycleService`. Dossiq exposes a thin domain surface — provisioning, resource-usage aggregation, current-tenant resolution, and the membership and platform-administrator helpers the request checks use — while generic tenant CRUD is rendered by the manifest off the OR object endpoints.

## Requirements

### REQ-001: Tenant REST endpoints (provision / usage / current) with admin guard

The system SHALL expose three JSON endpoints on `TenantController`: `provision(tenantId)` and `usage(tenantId)` requiring platform-admin (NC admin group) — HTTP 403 `{success:false, error:'Admin required'}` otherwise; and `current()` (`@NoAdminRequired`) returning the calling user's tenant or HTTP 401 `{success:false, error:'Not authenticated'}` when anonymous.

#### Scenario: Provision shape
@e2e exclude an HTTP contract ({success, tenant} or 500 {error} from TenantController provision) with no screen of its own; asserted by PHPUnit

- WHEN `provision(tenantId)` succeeds
- THEN the controller SHALL return `{success: true, tenant: <orgJsonSerialize>}`
- AND on service-level error SHALL return HTTP 500 `{success:false, error:<message>}`

#### Scenario: Usage shape
@e2e exclude an HTTP contract ({success, usage} from TenantController usage) with no screen of its own; asserted by PHPUnit

- WHEN `usage(tenantId)` succeeds
- THEN the controller SHALL return `{success: true, usage: <usage payload>}`

#### Scenario: Current with no assigned tenant
@e2e exclude an HTTP contract (200 {tenant: null, message: No tenant assigned} from TenantController current) with no screen of its own; asserted by PHPUnit

- WHEN the authenticated user has no tenant
- THEN `current()` SHALL return `{success: true, tenant: null, message: 'No tenant assigned'}` (HTTP 200)

### REQ-002: User-to-tenant resolution via OR Organisation with NC-group fallback

The system SHALL resolve `getTenantForUser(userId)` by first asking the OR `OrganisationMapper::findByUserId(userId)`, returning the first match's `jsonSerialize()`; when no OR Organisation matches, it SHALL fall back to scanning the user's NC groups for the `tenant_` prefix and looking up the Organisation whose `groups` array contains that group id.

#### Scenario: OR-first resolution
@e2e exclude a server-side resolution rule (getTenantForUser returns the OR Organisation match before any NC-group lookup) with no screen of its own; asserted by PHPUnit

- WHEN OR returns at least one Organisation for the user
- THEN the service SHALL return its `jsonSerialize()` payload (no NC-group lookup)

#### Scenario: NC-group fallback
@e2e exclude a server-side resolution rule (getTenantForUser falls back to the first tenant_ NC group via getTenantByGroupId) with no screen of its own; asserted by PHPUnit

- WHEN OR returns no Organisation
- THEN the service SHALL iterate `IGroupManager::getUserGroups($user)`, pick the first group whose id starts with `tenant_`, and return `getTenantByGroupId(groupId)`

#### Scenario: Linear scan inside getTenantByGroupId
@e2e exclude a PHP query rule (getTenantByGroupId scans up to 500 Organisations for a matching groups entry) with no screen of its own; asserted by PHPUnit

- WHEN `getTenantByGroupId` runs
- THEN it SHALL fetch up to 500 Organisations and return the first whose `groups` array contains the supplied id, or `null` when none match

#### Notes

- The 500-Organisation ceiling is acceptable per the existing inline comment `Linear scan is acceptable here — tenant count is small (≤100s)`. Anything beyond 500 would silently miss — flagged for future tightening.

### REQ-003: Tenant provisioning via OR TenantLifecycleService

The system SHALL provision a tenant by loading the Organisation by UUID, deriving an `adminUid` (the Organisation's owner when that user is an NC admin, else literal `'admin'`), and calling `TenantLifecycleService::provision(org, adminUid)`. The service is expected to perform the `provisioning → active` state transition and emit `OrganisationProvisionedEvent`.

#### Scenario: Service unavailable
@e2e exclude a DI-resolution guard (provisionTenant returns {error} when OR tenant services are unresolvable) with no screen of its own; asserted by PHPUnit

- WHEN OR's `OrganisationMapper` or `TenantLifecycleService` cannot be resolved from the DI container
- THEN `provisionTenant` SHALL return `{error: 'OpenRegister tenant services unavailable'}` without further work

#### Scenario: Provisioning failure
@e2e exclude a fault-injection path (failed lookup, unreadable audit trail, unknown caller, unavailable service) a browser cannot provoke

- WHEN `TenantLifecycleService::provision` throws
- THEN the service SHALL log `'Dossiq: provisionTenant failed via OR'` and return `{error: 'Failed to provision tenant: <message>'}`

#### Scenario: Success
@e2e exclude a PHP service return shape and log line (provisionTenant returns org jsonSerialize via TenantLifecycleService) with no screen of its own; asserted by PHPUnit

- WHEN provisioning succeeds
- THEN the service SHALL log `'Dossiq: Tenant provisioned via OR TenantLifecycleService'` with `tenantId` + new `status` and return `org->jsonSerialize()`

### REQ-004: Tenant resource-usage aggregation from OR Organisation

The system SHALL compute resource usage by reading the Organisation's storage / bandwidth / request quotas and status from OR, plus counting users across every NC group listed in `Organisation.groups`, returning `{users, storageQuota, bandwidthQuota, requestQuota, status}` with quotas coerced to `int` (default `0`) and status coerced to `string` (default `''`).

#### Scenario: OR unavailable
@e2e exclude a DI-resolution guard (getResourceUsage returns {error: OpenRegister is not available} when the mapper is unresolvable) with no screen of its own; asserted by PHPUnit

- WHEN OR cannot resolve the mapper
- THEN `getResourceUsage` SHALL return `{error: 'OpenRegister is not available'}`

#### Scenario: Unknown tenant
@e2e exclude a fault-injection path (failed lookup, unreadable audit trail, unknown caller, unavailable service) a browser cannot provoke

- WHEN `findByUuid` throws
- THEN the service SHALL return `{error: 'Organisation not found'}`

#### Scenario: User count
@e2e exclude a pure computation rule (getResourceUsage sums users over resolvable Organisation.groups) with no screen of its own; asserted by PHPUnit

- WHEN computing `users`
- THEN the service SHALL sum `count($group->getUsers())` for every group id in `Organisation.groups`, skipping group ids the NC group manager can't resolve

### REQ-005: Tenant membership and platform-administrator helpers

The system SHALL provide the helpers the request checks use. `TenantService::isPlatformAdmin(userId)` SHALL answer
`true` exactly when Nextcloud's group manager reports the user as an administrator; `MandateValidationMiddleware`
uses it to let a platform administrator past the mandate check. `TenantAuthenticationService::listTenantsForUser(userId)`
SHALL list the tenants a user belongs to from the `tenantUser` rows, and `isMemberOf(tenantId, userId)` SHALL answer
whether a tenant is among them; `TenantSessionService` uses it to verify a tenant switch. There is no tenant status
helper.

#### Scenario: isPlatformAdmin
@e2e exclude a server-side helper (TenantService::isPlatformAdmin delegating to IGroupManager::isAdmin) with no screen of its own; asserted by PHPUnit in TenantServiceCoverageTest::testPlatformAdminAsksTheGroupManager

- WHEN the group manager reports the user as an administrator
- THEN the helper SHALL return `true`
- AND for any other user it SHALL return `false`

#### Scenario: Membership
@e2e exclude a server-side lookup (listTenantsForUser over tenantUser rows, isMemberOf on its result) with no screen of its own; asserted by PHPUnit in TenantAuthenticationLookupsGoldenTest::testTheMembershipListAndItsQuery and TenantAuthenticationServiceCoverageTest::testEmptyIdsAreNoMember

- WHEN the user's `tenantUser` rows name a tenant
- THEN `listTenantsForUser` SHALL list it once, trimmed, skipping empty references
- AND `isMemberOf` SHALL return `true` for it and `false` for any other tenant
- AND an empty tenant or user id SHALL be no member, without a lookup

#### Scenario: A failed membership lookup fails closed
@e2e exclude a fault-injection path (the tenantUser lookup throws) a browser cannot provoke; asserted by PHPUnit in TenantAuthenticationLookupsGoldenTest::testAFailedMembershipLookupIsThrown

- WHEN the `tenantUser` lookup fails
- THEN the failure SHALL be logged and thrown, never answered as "member of no tenant"

#### Scenario: A membership list is kept for a minute
@e2e exclude a server-side cache (TenantMembershipCache, dropped by TenantMembershipChangedListener) with no screen of its own; asserted by PHPUnit in TenantAuthenticationLookupsGoldenTest::testAMembershipListIsKeptUntilItIsForgotten and TenantMembershipChangedListenerTest

- WHEN a user's membership list was read in the last minute
- THEN the next ask SHALL be answered without a lookup
- AND a change to a `tenantUser` row SHALL drop the kept list at once

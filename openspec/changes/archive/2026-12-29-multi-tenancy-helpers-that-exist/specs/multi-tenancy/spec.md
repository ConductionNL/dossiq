## MODIFIED Requirements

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

# multi-tenancy-helpers-that-exist

## Why

REQ-005 of the multi-tenancy spec describes three tenant helpers on `TenantService`: `isUserInTenant`,
`isPlatformAdmin` and `getTenantStatus`. Since tenancy moved onto OpenRegister's Organisation, `TenantService` keeps
only `isPlatformAdmin`, which `MandateValidationMiddleware` calls. Membership moved to
`TenantAuthenticationService::listTenantsForUser` and `isMemberOf` (read from the `tenantUser` rows, kept a minute in
`TenantMembershipCache`), and that code already cites REQ-005. `getTenantStatus` has no successor and no caller.
The spec still names the removed methods, and the `getTenantStatus`
scenario carries a test exclusion for a method that no longer exists, so the requirement cannot be proven by tests.

Decided in refinement (dossiq#10767): the code is right. The spec follows the code; the two removed helpers are not rebuilt
without a caller.

## What changes

- REQ-005 describes the helpers that exist: `isPlatformAdmin` on `TenantService`, and `listTenantsForUser` and
  `isMemberOf` on `TenantAuthenticationService`, which fail closed and keep a membership list for a minute.
- The `isUserInTenant` and `getTenantStatus` scenarios and the note about their swallowed errors are removed.
- The requirement's heading drops "status"; the `@spec` anchors in `TenantAuthenticationService`,
  `TenantMembershipCache` and `TenantMembershipChangedListener` follow it.
- The purpose paragraph no longer promises membership and status helpers for a `TenantMiddleware` that does not exist.

## Impact

Documentation only. No behaviour, route or stored data changes; in code only `@spec` anchors change. Each scenario
names the unit test that proves it.

# Retire the tenant-auth spec

## Why
`tenant-auth` describes a tenant JWT path: a tenant claim injected into a signed token at login, the token's signature checked before any claim is trusted, and cross-tenant tokens refused and alerted. Ruben retired that path on 2026-10-08 (Q2 in ADR-004). The active tenant is now OpenRegister's active organisation, and `tenant-organisation-boundary` says so: "No token decides or checks the tenant" (REQ-TAO-001), "The active tenant is OpenRegister's active organisation" (REQ-TAO-002), and requests for an organisation that is not active are refused (REQ-TAO-003). The three tenant-auth requirements can no longer name a passing test.

## What changes
- The three requirements of `openspec/specs/tenant-auth/spec.md` are removed, each naming tenant-organisation-boundary as the reason. The capability had nothing else, so its folder (spec and screens) goes, and so does its entry in `openspec/parity/capabilities.json`.
- Nothing that still runs is lost: none of the three requirements describes the membership, role or mandate lookups in `TenantAuthenticationService`. Membership and the active organisation are in tenant-organisation-boundary, and the mandate matrix is in tenant-mandate.
- No `@spec` tag under `lib/`, `src/` or `tests/` pointed at tenant-auth, so no tag moves.

No behaviour changes. Story: ConductionNL/dossiq#10619.

## REMOVED Requirements

### Requirement: JWT tenant claim injection (REQ-006-B)

**Reason**: no token carries or decides the tenant any more (Q2, 2026-10-08). Superseded by tenant-organisation-boundary, "No token decides or checks the tenant" (REQ-TAO-001) and "The active tenant is OpenRegister's active organisation" (REQ-TAO-002).
**Migration**: none; the login issues no tenant-scoped token.

### Requirement: JWT signature validation and tenant extraction (REQ-002-B)

**Reason**: there is no tenant claim to validate or extract. Superseded by tenant-organisation-boundary REQ-TAO-001 and REQ-TAO-002.
**Migration**: none.

### Requirement: Cross-tenant token rejection and alerting (REQ-002-C, REQ-006-C)

**Reason**: a request cannot carry another tenant's token. A request for an organisation that is not active is refused on dossiq's routes, as tenant-organisation-boundary REQ-TAO-003 describes.
**Migration**: none.

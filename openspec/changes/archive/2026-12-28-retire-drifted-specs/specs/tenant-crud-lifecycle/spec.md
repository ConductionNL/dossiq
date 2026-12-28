## REMOVED Requirements

### Requirement: Tenant creation with unique slug (REQ-001-A)

**Reason**: dossiq creates no tenants; the Tenant schema is only the read-only anchor of the tenant audit trail. Superseded by tenant-organisation-boundary, "The local tenant admin store and its surface are gone" (REQ-TOO-004) and "Tenant objects stay as the read-only anchor of the tenant audit trail" (REQ-TOO-002).
**Migration**: none.

### Requirement: Tenant CRUD API (REQ-001-A-API)

**Reason**: dossiq ships no tenant API. Superseded by tenant-organisation-boundary, "dossiq routes no tenant API of its own" (REQ-TAO-005).
**Migration**: organisations are read and changed through OpenRegister's organisation endpoints.

### Requirement: Tenant lifecycle state machine (REQ-001-A-LIFECYCLE)

**Reason**: a tenant's status is the Organisation's, governed by OpenRegister's lifecycle. Superseded by tenant-organisation-boundary REQ-TOO-004.
**Migration**: none.

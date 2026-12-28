## REMOVED Requirements

### Requirement: Schema-per-tenant provisioning (REQ-001-B)

**Reason**: dossiq creates no schema per tenant and has no `TenantProvisioningService`. A tenant is an OpenRegister Organisation, provisioned by OpenRegister's `PUT /api/organisations/{uuid}/activate`, as tenant-organisation-boundary "dossiq routes no tenant API of its own" (REQ-TAO-005), scenario "Provisioning goes through OpenRegister", describes.
**Migration**: none.

### Requirement: Database-per-tenant for enterprise tier (REQ-001-C)

**Reason**: there is no database-per-tenant mode; the Tenant schema has no `isolationMode` or `dataResidency` (see tenant-schemas). Superseded by tenant-organisation-boundary REQ-TAO-005 and "The tenant resolves only as an OpenRegister Organisation" (REQ-TOO-003).
**Migration**: none.

## REMOVED Requirements

### Requirement: One-Time Data Migration MUST Preserve Tenant Records

**Reason**: The migration ran as `occ dossiq:migrate-tenants` and as a repair step on every upgrade for one release (REQ-TOO-001). The repair step reported `unmigrated = 0` on the demo host on 7 Dec 2026, so `TenantMigrationService`, the command and the repair step are removed (task 6.4).

**Migration**: None. Every stored tenant has its Organisation of the same uuid; the tenant objects stay as the read-only audit anchor (REQ-TOO-002).

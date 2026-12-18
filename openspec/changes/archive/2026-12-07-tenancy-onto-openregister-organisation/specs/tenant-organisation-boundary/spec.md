## ADDED Requirements

### Requirement: The tenant migration ran for one release and is gone (REQ-TOO-001)

Decided by Ruben on 2026-10-08 (Q1). The tenant migration ran as a repair step on every upgrade for
one release and reported `unmigrated`, the stored tenants with no Organisation of the same uuid.
Once a person recorded `unmigrated = 0` (7 Dec 2026, the demo host), `TenantMigrationService`,
`occ dossiq:migrate-tenants` and the repair step SHALL be removed. No class under `lib/` SHALL name
`TenantMigrationService`.

#### Scenario: Nothing under lib names the migration
- **GIVEN** development after task 6.4
- **WHEN** the files under `lib/` and `appinfo/info.xml` are read
- **THEN** no file SHALL name `TenantMigrationService`
- **AND** `info.xml` SHALL list neither `MigrateTenantsCommand` nor `MigrateTenantsToOrganisations`

### Requirement: Tenant objects stay as the read-only anchor of the tenant audit trail (REQ-TOO-002)

Decided by Ruben on 2026-10-08 (Q4). dossiq SHALL NOT delete or update a stored tenant object; the
only write on the `tenant` schema SHALL be the creation of an audit anchor (REQ-TOO-006). The schema
SHALL stay declared as the read-only audit anchor. No other property SHALL carry `$ref: tenant`:
`automaticAction.tenantId` and `tenantOnboardingTask.tenantRef` SHALL reference `nc-organisation`.

#### Scenario: The descriptors keep the anchor and nothing else points at it
- **GIVEN** `lib/Settings/dossiq_register.json` and `lib/Settings/dossiq_mock_register.json`
- **WHEN** every property of every schema is read
- **THEN** no property SHALL carry `$ref: tenant`
- **AND** the `tenant` schema SHALL be declared and described as the read-only audit anchor

#### Scenario: A migrated tenant's audit history keeps resolving
- **GIVEN** a migrated tenant whose tenant object is stored and whose Organisation carries the same uuid
- **WHEN** `MandateValidationMiddleware` records a mandate decision for it after the admin store is gone
- **THEN** `TenantAuditTrailService` SHALL write the row against that tenant object and answer `persisted: true`

#### Scenario: Nothing deletes or updates a tenant object
- **GIVEN** the codebase after this change
- **WHEN** `lib/` is searched for a write or delete on the `tenant` schema
- **THEN** the only write found SHALL be the anchor creation in `TenantService::ensureAuditAnchor()`
- **AND** no delete SHALL be found

#### Scenario: A stored action keeps resolving
- **GIVEN** an `automaticAction` whose `tenantId` is the uuid of a migrated tenant
- **WHEN** `AutomaticActionFlowMigrator` reads it
- **THEN** the action SHALL resolve against the Organisation with that uuid

### Requirement: The tenant resolves only as an OpenRegister Organisation (REQ-TOO-003)

`TenantOrganisationResolver::resolve()` SHALL read the tenant from OpenRegister's
`OrganisationMapper` and from nothing else. A tenant id with no Organisation SHALL resolve to no
tenant. It SHALL NOT fall back to the local `tenant` schema.

#### Scenario: No Organisation means no tenant
- **GIVEN** a tenant id with no Organisation in OpenRegister
- **WHEN** `TenantContextMiddleware` resolves it
- **THEN** the resolver SHALL answer `null` and the request context SHALL stay unbound
- **AND** the local tenant store SHALL NOT be asked

### Requirement: The local tenant admin store and its surface are gone (REQ-TOO-004)

dossiq SHALL NOT ship `TenantSaasService`, `TenantSaasController`, the `tenantSaas#*` routes, or the
`Tenants`, `TenantDetail` and `TenantsMenu` manifest entries. A tenant's status SHALL be the
Organisation's, governed by OpenRegister's lifecycle. Onboarding SHALL NOT write a tenant status.

#### Scenario: The store has no caller and no route
- **GIVEN** the codebase after this change
- **WHEN** `lib/` and `appinfo/routes.php` are searched
- **THEN** no class SHALL name `TenantSaasService` and no route SHALL name `tenantSaas`

#### Scenario: Activating onboarding writes no status
- **GIVEN** a tenant whose onboarding steps are all complete
- **WHEN** an admin calls the onboarding `activate` route
- **THEN** the answer SHALL be OK
- **AND** no tenant or Organisation status SHALL be written

### Requirement: ADR-004 names exactly what is left (REQ-TOO-005)

`openspec/architecture/adr-004-tenant-cluster-adr-022-exception.md` SHALL cover
`TenantOrganisationResolver` for rule 4 once its fallback is gone, SHALL record that
tenant objects are kept read-only as the audit anchor, and SHALL name no file that no longer exists.

#### Scenario: The gate output matches the ADR
- **GIVEN** this change merged on `development`
- **WHEN** gate 23 runs with `--base origin/development`
- **THEN** `TenantOrganisationResolver.php` SHALL be printed as suppressed for rule 4 only
- **AND** none of `TenantSaasService.php`, `TenantSaasController.php` and `TenantMigrationService.php` SHALL be listed

### Requirement: Every tenant has one audit anchor (REQ-TOO-006)

Decided by Ruben on 2026-10-08 (Q6). When onboarding is initialised for an OpenRegister
Organisation, dossiq SHALL create, once, a read-only tenant object with the Organisation's uuid,
slug and name, before any onboarding step. `TenantAuditTrailService::emit()` SHALL write a tenant's
entries against that anchor, and SHALL write no row and answer `persisted: false` when none exists.

#### Scenario: A new tenant gets its anchor when onboarding starts
- **GIVEN** an Organisation created in OpenRegister after the migration, with no tenant object
- **WHEN** an admin calls the onboarding `initialise` route for it, twice
- **THEN** exactly one tenant object SHALL exist with that Organisation's uuid, slug and name
- **AND** the onboarding steps SHALL be written after it

#### Scenario: A new tenant's audit entry lands on its anchor
- **GIVEN** that Organisation with its anchor, and a member making a write the mandate matrix checks
- **WHEN** `MandateValidationMiddleware` records the decision
- **THEN** `TenantAuditTrailService` SHALL write the row against the anchor and answer `persisted: true`

#### Scenario: No anchor, no row
- **GIVEN** an Organisation with no tenant object
- **WHEN** a tenant audit entry is emitted for it
- **THEN** no audit row SHALL be written, an error SHALL be logged, and the answer SHALL carry `persisted: false`

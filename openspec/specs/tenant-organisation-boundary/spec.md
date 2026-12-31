# tenant-organisation-boundary Specification

## Purpose
Where dossiq's tenant boundary comes from. A tenant in dossiq is an organisation in OpenRegister: the PHP session's active organisation decides which tenant a request works in, no token decides or checks it, and the mandate check reads that organisation's matrix and status. dossiq keeps no tenant routes, sessions or tokens of its own.

## Requirements

### Requirement: No token decides or checks the tenant (REQ-TAO-001)

Decided by Ruben on 2026-10-08 (Q2). dossiq SHALL NOT ship `TenantJwtService`,
`TenantClaimValidationMiddleware` or `TenantClaimMismatchException`, and the hardening checklist
SHALL NOT cite them. The membership, role and mandate lookups in `TenantAuthenticationService` SHALL
stay until they move to OpenRegister.

#### Scenario: The token path is gone and the secret stays
@e2e exclude covered by tests/Unit/Architecture/NoRetiredTenantStoreTest.php::testNoTokenClassIsNamedAndThePortalSecretStays (phpunit)
- **GIVEN** the codebase after this change
- **WHEN** `lib/` and the registrars are searched
- **THEN** none of the three classes SHALL be named
- **AND** `PortalAssertionVerifier` SHALL still read `jwt_signing_secret`

### Requirement: The active tenant is OpenRegister's active organisation (REQ-TAO-002)

Decided by Ruben on 2026-10-08 (Q3). The tenant a request acts as SHALL be the user's active
organisation as `OrganisationService::getActiveOrganisation()` answers it, and only when the user's
`tenantUser` memberships list it. dossiq SHALL keep no tenant choice of its own in the session and
SHALL route no tenant switch; switching is OpenRegister's `set-active`.

#### Scenario: The mandate check follows the organisation set active in OpenRegister
@e2e exclude covered by tests/Unit/Middleware/MandateValidationMiddlewareTest.php::testTheMandateCheckRunsForOpenRegistersActiveOrganisation (phpunit: a user in organisations A and B with B active has the mandate matrix read for B, never A)
- **GIVEN** a user who belongs to organisations A and B, with a `tenantUser` row in each, and B set active through OpenRegister
- **WHEN** the user makes a dossiq write that the mandate matrix checks
- **THEN** `MandateValidationMiddleware` SHALL check it against B's matrix

#### Scenario: An active organisation without a dossiq membership is no tenant
@e2e exclude covered by tests/Unit/Service/TenantSessionServiceTest.php::testAnActiveOrganisationTheUserHasNoMembershipOfIsNotTheTenant (phpunit)

- **GIVEN** a user whose active organisation in OpenRegister is C, with no `tenantUser` row for C
- **WHEN** dossiq resolves the request's tenant
- **THEN** the request SHALL have no tenant

### Requirement: A request for an organisation that is not active is refused on dossiq's routes (REQ-TAO-003)

For a signed-in user who is not a platform admin, on a controller outside the exempt list, a request
whose bound organisation's status is not `active` SHALL be refused with HTTP 403. A user with no
organisation SHALL be let through, as on a single-tenant install.

#### Scenario: A suspended organisation cannot work in dossiq
@e2e exclude covered by tests/Unit/Middleware/MandateValidationMiddlewareTest.php::testASuspendedOrganisationIsRefusedOnADossiqRoute (phpunit: a member of a suspended organisation is refused with 403 and the status suspended, and the mandate matrix is not read). Not asserted: a real case route call
- **GIVEN** a member of organisation A, and A suspended in OpenRegister
- **WHEN** the member calls a dossiq case route
- **THEN** the answer SHALL be HTTP 403

#### Scenario: A platform admin is not refused
@e2e exclude covered by tests/Unit/Middleware/MandateValidationMiddlewareTest.php::testAPlatformAdminIsNotRefused (phpunit)
- **GIVEN** a platform admin whose active organisation is suspended
- **WHEN** the admin calls the same route
- **THEN** the request SHALL be let through

### Requirement: ADR-004 records Q2 and Q3 (REQ-TAO-004)

`openspec/architecture/adr-004-tenant-cluster-adr-022-exception.md` SHALL cover
`TenantAuthenticationService` for rule 4 with the reason that its lookups stay until they move to
OpenRegister, and SHALL name none of the six classes this change deletes.

#### Scenario: No tenant boundary finding is left
- **GIVEN** this change and `tenant-isolation-names-the-control-that-runs` merged on `development`
- **WHEN** gate 23 runs with `--base origin/development`
- **THEN** it SHALL report no `or-capability:tenant-boundary` finding
- **AND** `TenantAuthenticationService.php` SHALL be printed as suppressed for rule 4 only
- **AND** `TenantController.php` SHALL not be listed

### Requirement: dossiq routes no tenant API of its own (REQ-TAO-005)

Decided by Ruben on 2026-10-08 (Q5). dossiq SHALL NOT ship `TenantController` or any
`/api/tenants` route. The active organisation, the user's organisations, provisioning and usage
SHALL be read and changed through OpenRegister's organisation endpoints: `organisation#getActive`,
`organisation#index`, `organisation#activate`, `organisation#usage` and `organisation#show`. No
file under `src/` SHALL call `/apps/dossiq/api/tenants`.

#### Scenario: The tenant routes are gone
- **GIVEN** `appinfo/routes.php` after this change
- **WHEN** the routes are read
- **THEN** none SHALL name the `tenant` controller

#### Scenario: Provisioning goes through OpenRegister
- **GIVEN** an Organisation in `provisioning` and a platform admin
- **WHEN** the admin calls OpenRegister's `PUT /api/organisations/{uuid}/activate`
- **THEN** the Organisation SHALL be provisioned and become `active`
- **AND** dossiq SHALL take no part in the call

#### Scenario: No frontend calls the old API
@e2e exclude covered by tests/Unit/Architecture/NoRetiredTenantStoreTest.php::testNoFrontendCallsTheOldTenantApi (phpunit)
- **GIVEN** every file under `src/`
- **WHEN** it is searched for `/apps/dossiq/api/tenants`
- **THEN** nothing SHALL be found

### Requirement: The tenant migration ran for one release and is gone (REQ-TOO-001)

Decided by Ruben on 2026-10-08 (Q1). The tenant migration ran as a repair step on every upgrade for
one release and reported `unmigrated`, the stored tenants with no Organisation of the same uuid.
Once a person recorded `unmigrated = 0` (7 Dec 2026, the demo host), `TenantMigrationService`,
`occ dossiq:migrate-tenants` and the repair step SHALL be removed. No class under `lib/` SHALL name
`TenantMigrationService`.

#### Scenario: Nothing under lib names the migration
@e2e exclude covered by tests/Unit/Architecture/NoRetiredTenantStoreTest.php::testNoClassUnderLibNamesTenantMigrationService (phpunit)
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
@e2e exclude covered by tests/Unit/Architecture/NoRetiredTenantStoreTest.php::testTheDescriptorsKeepTheAnchorAndNothingElsePointsAtIt (phpunit)
- **GIVEN** `lib/Settings/dossiq_register.json` and `lib/Settings/dossiq_mock_register.json`
- **WHEN** every property of every schema is read
- **THEN** no property SHALL carry `$ref: tenant`
- **AND** the `tenant` schema SHALL be declared and described as the read-only audit anchor

#### Scenario: A migrated tenant's audit history keeps resolving
@e2e exclude covered by tests/Unit/Middleware/MandateValidationMiddlewareTest.php::testAMandateDecisionForAMigratedTenantStillAnchorsToItsTenantObject (phpunit)
- **GIVEN** a migrated tenant whose tenant object is stored and whose Organisation carries the same uuid
- **WHEN** `MandateValidationMiddleware` records a mandate decision for it after the admin store is gone
- **THEN** `TenantAuditTrailService` SHALL write the row against that tenant object and answer `persisted: true`

#### Scenario: Nothing deletes or updates a tenant object
@e2e exclude covered by tests/Unit/Architecture/NoRetiredTenantStoreTest.php::testOnlyTheAnchorCreationWritesATenantObjectAndNothingDeletesOne (phpunit)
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
@e2e exclude covered by tests/Unit/Service/TenantOrganisationResolverTest.php::testATenantIdWithNoOrganisationResolvesToNothing (phpunit)
- **GIVEN** a tenant id with no Organisation in OpenRegister
- **WHEN** `TenantContextMiddleware` resolves it
- **THEN** the resolver SHALL answer `null` and the request context SHALL stay unbound
- **AND** the local tenant store SHALL NOT be asked

### Requirement: The local tenant admin store and its surface are gone (REQ-TOO-004)

dossiq SHALL NOT ship `TenantSaasService`, `TenantSaasController`, the `tenantSaas#*` routes, or the
`Tenants`, `TenantDetail` and `TenantsMenu` manifest entries. A tenant's status SHALL be the
Organisation's, governed by OpenRegister's lifecycle. Onboarding SHALL NOT write a tenant status.

#### Scenario: The store has no caller and no route
@e2e exclude covered by tests/Unit/Architecture/NoRetiredTenantStoreTest.php::testNoClassUnderLibNamesTenantSaasService + ::testNoRouteNamesTheTenantSaasController (phpunit)
- **GIVEN** the codebase after this change
- **WHEN** `lib/` and `appinfo/routes.php` are searched
- **THEN** no class SHALL name `TenantSaasService` and no route SHALL name `tenantSaas`

#### Scenario: Activating onboarding writes no status
@e2e exclude covered by tests/Unit/Controller/TenantOnboardingControllerTest.php::testActivatingAfterGoLiveAnswersOkWithoutAStatusWrite (phpunit: a tenant whose steps are complete answers OK and nothing is written to the register, the stored status stays onboarding)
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
@e2e exclude covered by tests/Unit/Controller/TenantOnboardingControllerTest.php::testInitialisingOnboardingForANewOrganisationCreatesItsAnchor and tests/Unit/Controller/TenantOnboardingControllerTest.php::testASecondInitialiseCreatesNoSecondAnchor (phpunit: one anchor with the Organisation uuid, slug and name, written before the steps, and a second initialise writes no second anchor and opens no step twice)
- **GIVEN** an Organisation created in OpenRegister after the migration, with no tenant object
- **WHEN** an admin calls the onboarding `initialise` route for it, twice
- **THEN** exactly one tenant object SHALL exist with that Organisation's uuid, slug and name
- **AND** the onboarding steps SHALL be written after it

#### Scenario: A new tenant's audit entry lands on its anchor
@e2e exclude covered by tests/Unit/Middleware/MandateValidationMiddlewareTest.php::testAMandateDecisionForANewTenantAnchorsOnItsOnboardingAnchor (phpunit)
- **GIVEN** that Organisation with its anchor, and a member making a write the mandate matrix checks
- **WHEN** `MandateValidationMiddleware` records the decision
- **THEN** `TenantAuditTrailService` SHALL write the row against the anchor and answer `persisted: true`

#### Scenario: No anchor, no row
@e2e exclude covered by tests/Unit/Service/TenantAuditTrailServiceTest.php::testAnEntryForATenantWithNoAnchorIsNotPersistedAndLogged (phpunit)
- **GIVEN** an Organisation with no tenant object
- **WHEN** a tenant audit entry is emitted for it
- **THEN** no audit row SHALL be written, an error SHALL be logged, and the answer SHALL carry `persisted: false`

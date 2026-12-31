## MODIFIED Requirements

### Requirement: Multi-tenant register schemas (REQ-001-A-SCHEMA)

The system SHALL declare seven OpenRegister schemas — `Tenant`, `TenantConfiguration`, `TenantQuota`, `TenantUser`, `TenantMandate`, `TenantBillingEvent` and `TenantOnboardingTask` — with the documented required properties and enums, registered through the dossiq register template so every consumer reads the same canonical shape.

#### Scenario: Schemas materialise with documented properties
@e2e exclude covered by tests/Unit/Settings/TenantSaasRegisterSchemasTest.php::testSevenTenantSchemasDeclared and tests/Unit/Settings/TenantSaasRegisterSchemasTest.php::testTenantBillingEventIsInsertOnly (phpunit): a register declaration, read from the template file

- **GIVEN** the dossiq register template is imported into OpenRegister
- **WHEN** the seven tenant schemas are materialised
- **THEN** the `Tenant` schema SHALL require `slug` and `displayName`, with a `status` enum of {onboarding, active, suspended, terminated} and a `tier` enum of {basic, standard, enterprise}
- **AND** `TenantBillingEvent` SHALL be modelled as an insert-only schema requiring `tenantRef`, `eventType` and `occurredAt`, with an `eventType` enum including {case_created, case_closed, user_activated, quota_exceeded, case_refund}

#### Scenario: The satellites reference the Organisation
@e2e exclude covered by tests/Unit/Settings/TenantSaasRegisterSchemasTest.php::testTheFiveSatellitesReferenceTheOrganisation (phpunit): a register declaration, read from the template file

- **GIVEN** the schemas are registered
- **WHEN** the relations are inspected
- **THEN** `TenantConfiguration`, `TenantQuota`, `TenantUser`, `TenantMandate` and `TenantBillingEvent` SHALL each keep a property named `tenantRef` that references OpenRegister's `nc-organisation`
- **AND** each `TenantQuota` row SHALL carry a `quotaType` and an `enforcement` enum of {warn, throttle, block}

## REMOVED Requirements

### Requirement: Tenant-scoped OpenRegister query materialisation (REQ-009-SCHEMA)

**Reason**: no query carries a dossiq tenant context any more; the active tenant is OpenRegister's active organisation and OpenRegister scopes the rows. Superseded by tenant-organisation-boundary, "The active tenant is OpenRegister's active organisation" (REQ-TAO-002).
**Migration**: none.

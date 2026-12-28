---
status: done
status-note: Reverse-synced 2026-06-13 from an archived fully-implemented change; capability code confirmed present on development.
---
# tenant-schemas Specification

## Purpose
Declares the seven OpenRegister schemas of dossiq's tenant data — Tenant, TenantConfiguration, TenantQuota, TenantUser, TenantMandate, TenantBillingEvent and TenantOnboardingTask — in the dossiq register template. The five satellites hang off OpenRegister's Organisation; the Tenant schema stays only as the read-only anchor of the tenant audit trail (see tenant-organisation-boundary). The template also seeds tier quota templates and a default onboarding template.
## Requirements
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

### Requirement: Seed tier templates and default-tenant onboarding template (REQ-001-B-SEED)

The system SHALL seed tier quota templates (basic, standard, enterprise) and a default-tenant onboarding template through the register template's objects, so later members can fork working configuration out of the box.

#### Scenario: Seed templates load via repair step
@e2e exclude covered by tests/Unit/Settings/TenantSaasRegisterSchemasTest.php::testTierQuotaTemplatesSeeded and tests/Unit/Settings/TenantSaasRegisterSchemasTest.php::testDefaultOnboardingTemplateSeeded (phpunit): seed objects of the template file

- **GIVEN** the dossiq app is enabled and the register repair step runs
- **WHEN** the seed import completes
- **THEN** each of the tiers basic, standard and enterprise SHALL have four quota templates
- **AND** the default-tenant onboarding template SHALL declare the seven steps {contract, mandate_import, sso_setup, branding, zaaktype_selection, first_user, go_live} in `pending` state

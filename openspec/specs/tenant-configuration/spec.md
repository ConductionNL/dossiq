---
status: done
note: Implemented and archived 2026-06-13 (change tenant-zaaksysteem-saas-08). TenantConfigurationService (branding/locale/feature-flags), logo-upload validation, CSS theming tokens, and custom-CSS XSS sanitisation shipped. Let's Encrypt cert install + subdomain→tenant resolution are deferred ([~]) as infrastructure (reverse-proxy/domain provisioning), not app code.
---

# tenant-configuration Specification

## Purpose
Per-tenant configuration and branding for the multi-tenant SaaS: persists branding/locale/timezone/feature-flags, validates logo uploads (MIME + size), emits NL Design System CSS theming tokens, and sanitises enterprise custom CSS against an XSS-safe property whitelist.
## Requirements
### Requirement: Branding configuration and theming tokens (REQ-004-A)

The system SHALL persist per-tenant branding and serve CSS-variable theming tokens that NL Design System components respect.

#### Scenario: Branding saved and validated

- **GIVEN** a tenant admin uploads a logo (PNG/SVG ≤5MB) and selects primary #0066CC, secondary #FF6600
- **WHEN** saved
- **THEN** the logo SHALL be stored as a Nextcloud file with a tenant-scoped file ID
- **AND** `TenantConfiguration.branding` SHALL be updated with the logo reference and validated hex colors

#### Scenario: Theming tokens injected

- **GIVEN** branding is configured
- **WHEN** the frontend requests `GET /api/tenants/{tenantId}/config/theming-tokens`
- **THEN** the response SHALL be a CSS-variable map including `--tenant-primary`, `--tenant-secondary`, and `--tenant-logo-url`
- **AND** the frontend SHALL inject it into `<head>` so NL Design System components use the tenant colors
- **AND** enterprise custom CSS SHALL be XSS-sanitised via a property whitelist

### Requirement: Locale, timezone, and feature flags (REQ-004-C, REQ-004-D)

The system SHALL store per-tenant locale/timezone/date settings and feature flags taking immediate effect.

#### Scenario: Locale applied

- **GIVEN** a tenant sets locale="nl_NL", timezone="Europe/Amsterdam", dateFormat="DD-MM-YYYY"
- **WHEN** saved and pages render
- **THEN** timestamps SHALL render in Europe/Amsterdam and dates as DD-MM-YYYY

#### Scenario: Feature flag toggles UI immediately
@e2e exclude partly covered by tests/Unit/Service/TenantConfigurationServiceCoverageTest.php::testEnablingAFlagAddsItAndSavesIt (phpunit): the flag is stored in `features`; the beta UI appearing is not rendered by the test

- **GIVEN** a tenant admin enables "workflow_engine_beta"
- **WHEN** the flag is saved
- **THEN** `TenantConfiguration.features` SHALL include it and the beta UI SHALL appear without a cache-invalidation wait

### Requirement: Custom domain provisioning with Let's Encrypt (REQ-004-B)

The system SHALL provision a custom domain with an automated ACME-issued certificate and resolve the subdomain to its tenant.

#### Scenario: Domain provisioned and resolves to tenant

- **GIVEN** a tenant admin enters "groningen.zaaksysteem.nl"
- **WHEN** provisioning is requested
- **THEN** domain ownership SHALL be validated via an ACME DNS challenge and a Let's Encrypt certificate issued and installed
- **AND** subsequent requests to that subdomain SHALL resolve to the tenant's context and branding


### Requirement: General MUST carry the time zone, the date format and the new case page switch

The General tab's Texts and access card SHALL carry Time zone (default Europe/Amsterdam), Date format (DD-MM-YYYY, YYYY-MM-DD or D MMMM YYYY, default DD-MM-YYYY) and, under Beta features, the switch `feature_new_case_page`: "New case page visible to everyone at once, without waiting for the cache". The switch SHALL take effect on the next page load for every user, without a cache-invalidation wait.

#### Scenario: Switching on the new case page
@e2e exclude covered by tests/Unit/Listener/DisplaySettingsInitialStateListenerTest.php::testTheStoredSettingsReachThePage (phpunit): the stored switch is read on every page render and handed to the page as `features.newCasePage`, so no cache sits between the switch and the next page load

- **GIVEN** an administrator switches on the new case page under Beta features
- **WHEN** any user opens a case afterwards
- **THEN** the new case page shows, with no wait for a cache to expire

---
status: done
status-note: Reverse-synced 2026-06-13 from an archived fully-implemented change; capability code confirmed present on development.
---
# tenant-auth Specification

## Purpose
Injects the tenant context into a signed JWT at login, including via eHerkenning SAML, and validates the token signature and tenant claim before any claim is trusted. It rejects forged or cross-tenant tokens with HTTP 401/403, logs the attempts, and alerts the security team after repeated cross-tenant failures, ensuring each request is bound to its own tenant for downstream isolation.
## Requirements
### Requirement: JWT tenant claim injection (REQ-006-B)

The system SHALL inject the tenant context into the JWT at login, including via eHerkenning SAML, and SHALL sign the token with the Dossiq key.

#### Scenario: eHerkenning login issues tenant-scoped JWT
@e2e exclude REQ-006-B is superseded by tenant-organisation-boundary (Ruben, 2026-10-08, Q2): dossiq issues and validates no tenant JWT any more, and the tenant is OpenRegister's active organisation. That the token path is gone is asserted by tests/Unit/Architecture/NoRetiredTenantStoreTest.php::testNoTokenClassIsNamedAndThePortalSecretStays (phpunit)

- **GIVEN** a user logs in via eHerkenning for tenant A with eherkenning_level=3, roles=[Behandelaar]
- **WHEN** `AuthenticationService.createTokenFromSAML()` runs
- **THEN** the issued JWT SHALL include `tenant_id` (tenant A), `tenant_slug`, mapped `roles`, and `eherkenning_level`
- **AND** the JWT SHALL be signed with the Dossiq private key and returned to the browser

### Requirement: JWT signature validation and tenant extraction (REQ-002-B)

The system SHALL validate the JWT signature and extract tenant_id before trusting any claim, rejecting forged tokens.

#### Scenario: Forged JWT rejected
@e2e exclude REQ-002-B is superseded by tenant-organisation-boundary (Ruben, 2026-10-08, Q2): dossiq issues and validates no tenant JWT any more, and the tenant is OpenRegister's active organisation. That no token class or middleware remains to accept a forged token is asserted by tests/Unit/Architecture/NoRetiredTenantStoreTest.php::testNoTokenClassIsNamedAndThePortalSecretStays (phpunit)

- **GIVEN** an attacker presents a JWT claiming `tenant_id="A"` without a valid signature
- **WHEN** `AuthenticateMiddleware` processes the request
- **THEN** the request SHALL be rejected with HTTP 401 Unauthorized
- **AND** the forgery attempt SHALL be logged as a security incident

#### Scenario: Valid token populates tenant context
@e2e exclude REQ-002-B is superseded by tenant-organisation-boundary (Ruben, 2026-10-08, Q2): dossiq issues and validates no tenant JWT any more, and the tenant is OpenRegister's active organisation. The request's tenant comes from that organisation instead, covered by tests/Unit/Service/TenantSessionServiceTest.php::testTheActiveTenantIsOpenRegistersActiveOrganisation (phpunit)

- **GIVEN** a JWT with a valid signature and `tenant_id="A"`
- **WHEN** the middleware processes it
- **THEN** tenant_id="A" SHALL be handed to the request-scoped tenant context for downstream isolation

### Requirement: Cross-tenant token rejection and alerting (REQ-002-C, REQ-006-C)

The system SHALL reject a valid tenant-A token used against tenant B, log the attempt, and alert after repeated failures.

#### Scenario: Cross-tenant token blocked and logged
@e2e exclude REQ-002-C is superseded by tenant-organisation-boundary (Ruben, 2026-10-08, Q2): dossiq issues and validates no tenant JWT any more, and the tenant is OpenRegister's active organisation. A user cannot act for an organisation they are not a member of, covered by tests/Unit/Service/TenantSessionServiceTest.php::testAnActiveOrganisationTheUserHasNoMembershipOfIsNotTheTenant (phpunit). The logging and the alert after five failures have no successor in dossiq.

- **GIVEN** a user holds a valid JWT for tenant A
- **WHEN** they use it against `tenantb.zaaksysteem.nl` resources
- **THEN** `TenantClaimValidationMiddleware` SHALL detect the mismatch and respond HTTP 403 Forbidden
- **AND** the attempt SHALL be logged with IP, timestamp, attempted tenant_id, and user
- **AND** after more than 5 such failures within 1 hour from the same IP, the security team SHALL be alerted


---
status: done
status-note: Reverse-synced 2026-06-13 from an archived fully-implemented change; capability code confirmed present on development.
---
# tenant-onboarding Specification

## Purpose
Initialises a 7-step onboarding checklist for each new tenant and renders a progress dashboard showing per-step status and the next recommended step. It integrates Decidesk for contract e-signature via a signature-verified webhook and validates mandatory prerequisites before activating a tenant, transitioning it from onboarding to active and triggering quota initialisation on go-live.
## Requirements
### Requirement: Onboarding checklist and progress dashboard (REQ-003-A, REQ-003-D)

The system SHALL initialise a 7-step onboarding checklist per new tenant and render a progress dashboard.

#### Scenario: Checklist initialised
@e2e exclude covered in part by tests/Unit/Service/TenantOnboardingServiceTest.php::testStepsConstantDeclaresSevenCanonicalSteps (the checklist declares exactly the seven steps contract, mandate_import, sso_setup, branding, zaaktype_selection, first_user and go_live, in that order) (phpunit); no test creates the checklist and reads every step back as pending, because that needs OpenRegister

- **GIVEN** a new tenant is created with status="onboarding"
- **WHEN** `createOnboarding(tenantId)` runs
- **THEN** a checklist SHALL be created with steps {contract, mandate_import, sso_setup, branding, zaaktype_selection, first_user, go_live}, all "pending"
- **AND** the tenant admin SHALL receive an email with the checklist link

#### Scenario: Progress dashboard reflects status
@e2e exclude covered in part by tests/Unit/Service/Tenant/OnboardingStepGuideTest.php::testTheFirstOpenStepIsNext and ::testNothingIsNextWhenAllIsDone, with tests/Unit/Controller/TenantOnboardingControllerStepsTest.php::testProgressReturnsTheGuidedProgress (phpunit): the seven steps come back in checklist order, a completed step says when it was done, the first open step is marked next with its link and none is next when all are done, and the progress route returns the guided progress; the X/7 figure, the badges and the call-to-action button are drawn by the page and not asserted here

- **GIVEN** a tenant admin opens the onboarding dashboard
- **WHEN** the page renders
- **THEN** it SHALL show X/7 completed with per-step status badges and timestamps for completed steps
- **AND** the next recommended step SHALL be highlighted with a call-to-action

### Requirement: Contract signature via Decidesk (REQ-003-B)

The system SHALL integrate Decidesk for contract e-signature and complete the contract step via a signature-verified webhook.

#### Scenario: Contract signed updates tenant

- **GIVEN** the tenant admin signs the contract in Decidesk
- **WHEN** Decidesk calls `POST /webhooks/decidesk/contract-signed` with a verified signature
- **THEN** `Tenant.contractRef` SHALL be set to the Decidesk contract ID
- **AND** the "contract" onboarding step SHALL be marked completed
- **AND** an unverified webhook payload SHALL be rejected without mutating tenant state

### Requirement: Go-live validation and activation (REQ-003-C)

The system SHALL validate mandatory prerequisites before activating a tenant.

#### Scenario: Go-live blocked on missing prerequisites
@e2e exclude covered by tests/Unit/Service/TenantOnboardingServiceTest.php::testValidateGoLiveNamesWhatIsMissing (phpunit)

- **GIVEN** a tenant lacks a tenant_admin user
- **WHEN** go-live is requested
- **THEN** `validateGoLive` SHALL fail and list the missing prerequisites (≥1 zaaktype, ≥1 mandaat, ≥1 tenant_admin)

#### Scenario: Go-live activates tenant
@e2e exclude covered by tests/Unit/Service/TenantOnboardingServiceTest.php::testActivateEmitsTheFirstBillingLine and ::testActivateWritesNoTenantStatus (phpunit)

- **GIVEN** all prerequisites are met
- **WHEN** the admin confirms go-live
- **THEN** `activate` SHALL answer `activated: true` and emit the first billing line, the `user_activated` event at the tier's monthly price
- **AND** the service SHALL NOT write a tenant status: it holds no tenant store to write one with

#### Scenario: Go-live refused while prerequisites are missing
@e2e exclude covered by tests/Unit/Service/TenantOnboardingServiceTest.php::testActivateRefusesWhenNotReady and ::testRefusedActivateEmitsNoBillingLine (phpunit)

- **GIVEN** a prerequisite is missing
- **WHEN** the admin confirms go-live
- **THEN** `activate` SHALL answer `activated: false` with the list of what is missing, and emit no billing line


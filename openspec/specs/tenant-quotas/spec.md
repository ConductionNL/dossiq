---
status: done
status-note: Reverse-synced 2026-06-13 from an archived fully-implemented change; capability code confirmed present on development.
---
# tenant-quotas Specification

## Purpose
Initialises per-tenant quotas from tier templates and applies tier changes within one minute. It enforces quotas atomically per request with warn, throttle, and block modes, emitting soft-limit warnings at 80% and returning HTTP 429 with a quota-exceeded billing event and upgrade prompt at the limit, and resets monthly usage on a daily background job for quotas whose reset time has passed.

## Requirements

### Requirement: Tier-based quota initialisation (REQ-005-A, REQ-005-E)

The system SHALL initialise per-tenant quotas from tier templates and apply tier changes within one minute.

#### Scenario: Quotas initialised by tier
@e2e exclude covered in part by tests/Unit/Service/TenantQuotaServiceTest.php::testEveryTierCarriesItsLimitsAndEnforcementModes (phpunit): it pins the shipped tier table, which counts storage in megabytes (10240 and 102400) and blocks active users on basic and standard, so the storage_gb and warn wording below is out of date; the rows initialize() writes are driven by tests/Unit/Service/TenantQuotaWritePathsTest.php::testSeedingATierPutsEachLimitInExactlyOnePlace and ::testEveryQuotaTypeStillGetsARowIncludingTheMappedTwo, and the zero usage and the first day of next month for resetAt by ::testASeededQuotaStartsAtZeroAndResetsOnTheFirstOfNextMonth

- **GIVEN** a tenant with tier="basic" is activated
- **WHEN** `TenantQuotaService.initialize(tenantId)` runs
- **THEN** `TenantQuota` rows SHALL be created (cases_per_month=100 block, storage_gb=10 warn, active_users=5 warn, api_calls_per_hour=1000 throttle)
- **AND** for tier="standard" the limits SHALL be 1000/100/50/10000, and for "enterprise" unlimited (NULL)
- **AND** `resetAt` SHALL be the first day of next month

#### Scenario: Tier upgrade takes effect immediately
@e2e exclude covered by tests/Unit/Service/TenantQuotaWritePathsTest.php::testAnUpgradedTierLimitDecidesTheNextCaseAtOnce (phpunit): the new limit is stored and the next decision uses it; the one-minute bound is not driven

- **GIVEN** a tenant on basic (100/month) upgrades to standard (1000/month)
- **WHEN** the upgrade is processed
- **THEN** the cases_per_month limit SHALL become 1000 and enforcement SHALL use it within 1 minute

### Requirement: Real-time quota enforcement (REQ-005-B, REQ-005-C)

The system SHALL enforce quotas atomically per request with warn/throttle/block modes and soft-limit warnings.

#### Scenario: Block at limit
@e2e exclude covered in part by tests/Unit/Service/TenantQuotaServiceTest.php::testDecideBlocksAtLimit (a quota of 100 with 100 used and enforcement `block` decides to block) (phpunit); the 429 body with `quota_type`, `limit` and `current_usage`, and the `quota_exceeded` billing event, are not asserted

- **GIVEN** a tenant has used 100 of 100 cases_per_month (enforcement="block")
- **WHEN** they attempt to create case #101
- **THEN** the request SHALL return HTTP 429 with `{error, quota_type, limit, current_usage}`
- **AND** a `quota_exceeded` billing event SHALL be emitted
- **AND** the tenant admin SHALL receive an upgrade-prompt email

#### Scenario: Soft-limit warning at 80%
@e2e exclude covered by tests/Unit/Listener/QuotaConsumptionListenerTest.php::testCrossingTheSoftLimitNotifiesTheAdministratorsOnce (phpunit)

- **GIVEN** softLimitWarningPercent=80 on a 100-case quota
- **WHEN** the tenant reaches 80 cases
- **THEN** a soft-limit warning email SHALL be sent to the tenant admin

### Requirement: Monthly quota reset (REQ-005-D)

The system SHALL reset monthly quota usage on a daily background job for quotas whose reset time has passed.

#### Scenario: Reset only due quotas
@e2e exclude covered by tests/Unit/Service/TenantQuotaServiceTest.php::testResetIfDueResetsExpiredWindow (phpunit)

- **GIVEN** the daily reset job runs
- **WHEN** it processes monthly-reset quotas
- **THEN** quotas with `resetAt < today` SHALL have `currentUsage` reset to 0 and `resetAt` advanced to next month
- **AND** quotas with a future `resetAt` SHALL be left unchanged

### Requirement: A tenant past its hard quota cannot create more (REQ-TQ-ENF-01)

Creating a case, uploading a document and adding a user SHALL consume the tenant's matching quota. When the write would exceed the hard limit of a quota enforced as `block` or `throttle` it SHALL be refused before the save, through OpenRegister's hook refusal (HTTP 422), naming the quota, the limit and the tier; a quota enforced as `warn` lets the write through. When a write crosses the soft limit the tenant's administrators SHALL be notified once per period.

#### Scenario: The 501st case is refused

- **GIVEN** a tenant whose cases quota is 500 per month, enforced as `block`, with 500 created
- **WHEN** a handler creates another case
- **THEN** the create SHALL be refused naming "500 zaken per maand"
- @e2e tests/e2e/tenant-quota.spec.ts

#### Scenario: Crossing the soft limit notifies once

- **GIVEN** a soft limit of 400 cases
- **WHEN** the 400th and 401st cases are created
- **THEN** the tenant administrators SHALL get one notification
- @e2e exclude covered by tests/Unit/Listener/QuotaConsumptionListenerTest.php::testCrossingTheSoftLimitNotifiesTheAdministratorsOnce (the 400th create notifies the tenant administrator once, the 401st and 402nd add nothing) (phpunit); notification delivery has no screen of its own

### Requirement: The quota card and the refusal read the same limits (REQ-TQ-ENF-02)

The user limit SHALL be OpenRegister's organisation `userQuota` and the storage limit its `storageQuota`, with no second copy on the `tenantQuota` row, so the organisation page's quota card and the refusal name the same number. Storage SHALL be counted in megabytes on the `storage_mb` row, each uploaded document adding its size rounded up to whole megabytes. `cases_per_month` SHALL stay a dossiq monthly quota, shown on its own row of the quota card. Users and storage are standing totals and SHALL NOT be reset by the monthly reset.

#### Scenario: The user limit set on the organisation refuses the next user

@e2e exclude covered in part by tests/Unit/Service/QuotaGateUserLimitTest.php::testTheSixthUserIsRefusedNamingFiveUsers, ::testANewTenantUserConsumesTheActiveUsersQuota and ::testTheFifthUserFitsAndAWarningQuotaNeverRefuses (phpunit): with 5 of 5 users counted and the quota blocking, the gate refuses the next tenant user with "5 users" in its message, and the fifth user still fits; the create route that asks the gate is not run here

- **GIVEN** an organisation whose `userQuota` is 5, with an `active_users` quota enforced as `block` and 5 users counted
- **WHEN** an administrator adds a sixth user to the tenant
- **THEN** the create SHALL be refused naming "5 users", the number the quota card shows

@e2e exclude covered by tests/Unit/Service/QuotaGateUserLimitTest.php::testTheSixthUserIsRefusedNamingFiveUsers (phpunit)

#### Scenario: An upload past the storage limit is refused
@e2e exclude covered by tests/Unit/Service/CaseDocuments/DossierUploadQuotaTest.php::testAnUploadPastTheStorageLimitIsRefusedAndNothingIsStored (phpunit)

- **GIVEN** a tenant whose storage limit is 10 MB, enforced as `block`, with 9 MB counted
- **WHEN** a handler uploads a 2 MB document to a case
- **THEN** the upload SHALL be refused naming "10 MB" and nothing SHALL be stored

#### Scenario: The monthly reset leaves storage and users alone

- **GIVEN** a `storage_mb` row at 900 and a `cases_per_month` row at 40, both past their reset date
- **WHEN** the monthly reset runs
- **THEN** the cases row SHALL read 0 and the storage row SHALL still read 900
- @e2e exclude covered by tests/Unit/Service/TenantQuotaServiceTest.php::testResetIfDueResetsExpiredWindow (a due cases_per_month row reads 0) and tests/Unit/Service/TenantQuotaServiceTest.php::testResetIfDueLeavesStandingTotalsAlone (a due storage_mb or active_users row keeps 900) (phpunit); a background job

#### Scenario: The quota card shows this month's cases on its own row

- **GIVEN** a tenant with 40 cases counted this month against a limit of 100
- **WHEN** an administrator opens the organisation page
- **THEN** the quota card SHALL show a "Cases this month" row reading 40 of 100 beside the organisation's own rows
- @e2e tests/e2e/tenant-quota.spec.ts

### Requirement: An administrator sees and runs a tenant's monthly billing (REQ-TQ-BILL-01)

The tenant detail page SHALL list the tenant's billing events with their amounts, as board DqTenant draws the Facturatie card, and an administrator SHALL be able to invoice last month from the page's More menu. A run hands the invoice to the finance app once per tenant and month; a run with nothing left to invoice says so instead of reporting success.

#### Scenario: Running billing twice makes one invoice

- **GIVEN** the billing summary for tenant "Waterland" for October
- **WHEN** an administrator runs billing twice
- **THEN** one invoice SHALL be handed to the finance app
- @e2e tests/e2e/tenant-quota.spec.ts

#### Scenario: The billing card opens with the month, the year, the expected total and the package

- **GIVEN** tenant "Waterland" with a monthly fee of € 450,00 in September, October and November, and in November one case of € 1,20 and its refund
- **WHEN** an administrator opens the tenant on 3 December
- **THEN** the billing card SHALL open with four figures, as board DqTenant draws them: the latest month with events (€ 450,00, "november: 1 zaak € 1,20 · terugboeking −€ 1,20 · maandbedrag € 450,00"), this year (€ 1.350,00, "september, oktober en november"), the year's expected total (€ 1.800,00: so far plus the average month for every month still to come) and the package standing ("Binnen het pakket", "0 van 5.000 zaken, 1 van 50 gebruikers", from the organisation's own quota and usage)
- **AND** below the events it SHALL list one invoice per invoice the billing run made, newest first ("Factuur oktober 2026, € 450,00")
- @unit tests/Unit/Service/Tenant/TenantBillingOverviewTest.php

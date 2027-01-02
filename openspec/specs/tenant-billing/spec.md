---
status: done
status-note: Reverse-synced 2026-06-13 from an archived fully-implemented change; capability code confirmed present on development.
---
# tenant-billing Specification

## Purpose
Emits immutable billing events across the case lifecycle, including refunds that net prior charges, and hands each tenant-month of pending events to shillinq as an in-process event, recording a refusal on the tenant's audit trail and picking unbilled events up again on the next run. It keeps exports idempotent by only touching events without an invoiceRef and presents a tenant billing dashboard with current-month, year-to-date, forecast, invoice history, and quota status.

## Requirements

### Requirement: Billing event emission on case lifecycle (REQ-007-A)

The system SHALL emit immutable billing events on the case lifecycle.

#### Scenario: Case-created event emitted
@e2e exclude covered by tests/Unit/Listener/CaseCreatedBillingListenerTest.php::testACreatedCaseAddsOneCaseCreatedEvent and testAnObjectThatIsNotACaseAddsNothing (phpunit): a created case adds one case_created event for its tenant, written after the case's own write commits, and a create that fails never reaches the listener; the event's quantity 1, EUR and empty invoiceRef are covered by tests/Unit/Service/TenantBillingServiceStoreTest.php::testACaseCreatedEventIsOneEuroUnitWithNoInvoice

- **GIVEN** a tenant on a pay-per-case model
- **WHEN** a case is created successfully
- **THEN** a `TenantBillingEvent` SHALL be inserted (eventType="case_created", quantity=1, unitPrice, currency=EUR, occurredAt=now, invoiceRef=NULL)

#### Scenario: Refund nets prior charge
@e2e exclude covered in part by tests/Unit/Service/TenantBillingServiceTest.php::testAggregateNetsRefundsAgainstCharges and testAllowedEventTypesIncludesRefund (a `case_refund` event of quantity -1 nets against two `case_created` charges in the month total, and `case_refund` is an allowed event type) (phpunit); the service has no `refund()` method, a refund is an emitted event, so the withdraw or delete path that emits it is not tested here

- **GIVEN** a case is withdrawn/deleted before closure
- **WHEN** `refund()` is called
- **THEN** a billing event SHALL be emitted (eventType="case_refund", quantity=-1) to net against the prior case_created charge

### Requirement: Daily billing export to Shillinq (REQ-007-B)

The system SHALL hand each tenant-month of pending billing events to shillinq by raising
shillinq's `BillablePeriodClosedEvent` in-process (sourceApp `dossiq`, externalReference the
tenant id, period `YYYY-MM`, one priced line per event). Shillinq drafts the invoice for the
customer whose external reference is the tenant id (decision 174). A refusal, an absent shillinq
or an unanswered event SHALL leave the events unbilled and SHALL be recorded on the tenant's
audit trail with its reason.

#### Scenario: Export sets invoiceRef on success

- @e2e exclude covered by tests/Unit/Service/TenantBillingServiceStoreTest.php::testASuccessfulExportStampsTheEventsInTheStore (phpunit)
- @e2e exclude covered by tests/Unit/Service/TenantBillingServiceTest.php::testRunningAMonthTwiceExportsOneInvoice (phpunit)
- **GIVEN** events with invoiceRef=NULL exist for a tenant whose id a shillinq customer carries
- **WHEN** the tenant's month is invoiced
- **THEN** shillinq SHALL answer with the drafted invoice
- **AND** the events for that tenant-month SHALL be updated with the returned invoice id
- **AND** invoicing the same month again SHALL answer with the same invoice (only invoiceRef-NULL rows are touched, no double-invoicing)

@e2e exclude A same-process event between dossiq and shillinq has no browser surface; covered by tests/Unit/Service/ShillinqIntegrationServiceTest.php and shillinq's BillablePeriodInvoiceServiceTest, live pass in dossiq-delivers-nothing phase 5.

#### Scenario: A refusal is recorded and nothing is stamped

- **GIVEN** no shillinq customer carries the tenant id
- **WHEN** the tenant's month is invoiced
- **THEN** no event SHALL be stamped
- **AND** the tenant's audit trail SHALL record `invoice.refused` with shillinq's reason

@e2e exclude A same-process event between dossiq and shillinq has no browser surface; covered by tests/Unit/Service/ShillinqIntegrationServiceTest.php, live pass in dossiq-delivers-nothing phase 5.

#### Scenario: Export retries then defers on failure
@e2e exclude A same-process event between dossiq and shillinq has no browser surface; covered by tests/Unit/Service/ShillinqIntegrationServiceTest.php (testNoListenerAnsweringIsARefusalToo).

- **GIVEN** shillinq is not installed, or no shillinq listener answers
- **WHEN** the tenant's month is invoiced
- **THEN** no event SHALL be stamped and the refusal SHALL be recorded on the tenant's audit trail
- **AND** the next run SHALL pick the same unbilled events up again; there is no in-request retry loop, because an in-process event either answers or does not

@e2e exclude A same-process event between dossiq and shillinq has no browser surface; covered by tests/Unit/Service/ShillinqIntegrationServiceTest.php (testNoListenerAnsweringIsARefusalToo).

### Requirement: Tenant billing dashboard (REQ-007-C)

The system SHALL present a tenant billing dashboard with current-month, YTD, forecast, invoices, and quota status.

#### Scenario: Dashboard renders billing summary

- **GIVEN** a tenant admin opens the billing dashboard
- **WHEN** the page loads
- **THEN** it SHALL display the current-month summary (cases, refunds, total), YTD breakdown, forecasted spend, invoice history with download links, and quota status

### Requirement: The monthly package fee is a billing event

The billing event types SHALL include `subscription_fee`, the monthly fee of a tenant's package, in the service's allowed types and in the `tenantBillingEvent` schema alike.

#### Scenario: Recording the fee
@e2e exclude covered in part by tests/Unit/Service/TenantBillingServiceTest.php::testTheMonthlyPackageFeeIsAnEventType (`subscription_fee` is an allowed event type, and the same list is the enum of the tenant billing event schema) (phpunit); the billing card listing it beside the case charges is not rendered in a test
- **GIVEN** a tenant on the Standaard package
- **WHEN** its monthly fee is recorded as a `subscription_fee` event of € 450
- **THEN** the tenant page's billing card SHALL list it beside the case charges

---
status: done
status-note: Reverse-synced 2026-06-13 from an archived fully-implemented change; capability code confirmed present on development.
---
# bezwaar-rest-api Specification

## Purpose
Handles objections (bezwaar) against a dwangsom decision and exposes the authorization-checked REST API for the termijn, ingebrekestelling, dwangsom, and reporting operations. Filing a bezwaar freezes dwangsom accrual and suspends payment, and resolving it adjusts the amount and resumes payment, notifying the burger at each step. Every endpoint declares an explicit auth posture, enforces per-object/role checks, and validates input with appropriate HTTP error codes.
## Requirements
### Requirement: Bezwaar-handling tegen dwangsom-beschikking (REQ-TERM-010)

The system SHALL freeze dwangsom accrual and payment when a bezwaar is filed (AWB 4:18) and SHALL adjust the amount and resume payment when the bezwaar is resolved.

#### Scenario: Bezwaar registration freezes payment
@e2e exclude covered in part by tests/Unit/Service/Money/AmountObjectionServiceTest.php::testRegisterBezwaarFreezesBerekeningAndHoldsUitbetaling (phpunit): the amount is frozen, the payout goes on hold and the objection-submitted event is recorded; the suspension confirmation to the burger is sent by the notification layer and is not run here

- **GIVEN** a closed `DwangsomBerekening` and a prepared `DwangsomUitbetaling`
- **WHEN** the handler registers a bezwaar against the dwangsom amount
- **THEN** the `DwangsomBerekening` SHALL remain `gestopt-wegens-beschikking` (frozen)
- **AND** `DwangsomUitbetaling.status` SHALL change to `on-hold-bezwaar` and payment SHALL be suspended
- **AND** a `bezwaar-ingediend` event SHALL be recorded and the burger SHALL receive a suspension confirmation

#### Scenario: Bezwaar resolution adjusts the amount and resumes payment
@e2e exclude covered in part by tests/Unit/Service/Money/AmountObjectionServiceTest.php::testResolveBezwaarAdjustsAmountAndResumes (phpunit): the revised amount lands on the calculation and the payout, which returns to voorbereid; the new payment signal and the burger's notice are sent by other layers and are not run here

- **GIVEN** a bezwaar is upheld with a revised dwangsom-bedrag
- **WHEN** the handler registers the beslissing-op-bezwaar with the new amount
- **THEN** `DwangsomBerekening.definitievBedrag` and `DwangsomUitbetaling.bedrag` SHALL be updated to the new amount
- **AND** `DwangsomUitbetaling.status` SHALL change back to `voorbereid` and a new payment signal SHALL be emitted
- **AND** the burger SHALL be notified of the revised amount

### Requirement: Termijn and dwangsom REST API (REQ-TERM-API-001)

The system SHALL expose authorization-checked REST endpoints for termijn, ingebrekestelling, dwangsom, and reporting operations, registered via `appinfo/routes.php`.

#### Scenario: Endpoints declare auth and validate input
@e2e exclude covered in part by tests/Unit/Controller/AccruingAmountControllerVerbsTest.php::testWithoutASessionTheVerbsAreForbidden (403), ::testReconsiderWithoutANewAmountIsABadRequest (400), ::testSettleOfAnUnknownCalculationIsNotFound (404) and ::testAStepTheStateRefusesIsAConflict (409), and tests/Unit/Controller/AccrualNoticeControllerShowTest.php::testAnEmptyRequestBodyIsIncomplete (phpunit). Not asserted: a 401 answer, the declared Nextcloud auth attribute on every endpoint, the accountant-only rule for reports, and the ingebrekestelling and reporting controllers.

- **GIVEN** the termijn/ingebrekestelling/dwangsom/reporting controllers
- **WHEN** an endpoint is invoked
- **THEN** the endpoint SHALL declare an explicit Nextcloud auth posture and perform a per-object/role authorization check (admin for config, handler for case ops, accountant for reports)
- **AND** input SHALL be validated and errors returned with appropriate HTTP status (400/401/403/404/409)

#### Scenario: Unauthorized case access is rejected
@e2e exclude covered by tests/Unit/Controller/AccruingAmountControllerAuthzTest.php::testUnrelatedCallerIsRefusedAndTheServicesAreNeverReached (phpunit)

- **GIVEN** a handler without access to a given case
- **WHEN** they call a case-scoped dwangsom or termijn endpoint for that case
- **THEN** the system SHALL reject the request with HTTP 403 and perform no state change


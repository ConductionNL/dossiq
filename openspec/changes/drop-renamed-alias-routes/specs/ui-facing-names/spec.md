## MODIFIED Requirements

### Requirement: A renamed address keeps its old address

Every URL the UI called under a procedure name SHALL be served at a generic URL. From dossiq 1.0 on the old URL SHALL
no longer be routed, except the payment callback's old URL, which SHALL stay routed permanently.

#### Scenario: An old address is gone at 1.0

- **GIVEN** dossiq 1.0 is installed
- **WHEN** a caller calls `GET /api/termijn/reports/kwartaal?periode=2026-Q1`
- **THEN** the API no longer answers it (the GET falls through to the app page, never a JSON answer), and
  `GET /api/deadlines/reports/quarterly?period=2026-Q1` still answers

#### Scenario: The payment callback keeps its old address

- **GIVEN** dossiq 1.0 is installed
- **WHEN** the payment provider posts to `/api/dossiq/openconnector/dwangsom-payment-callback`
- **THEN** it is handled as before

---
status: done
status-note: Reverse-synced 2026-06-13 from an archived fully-implemented change; capability code confirmed present on development.
---
# vth-lhso-classification Specification

## Purpose
Provides an LHSO lookup service and endpoints that return the full 16-cell matrix and a single intervention suggestion for a validated gedrag×gevolgen pair, rejecting out-of-range inputs. Surfaces a classification panel in the Handhavingszaak detail that shows the suggested intervention and requires an override reason when the handler chooses a different intervention.
## Requirements
### Requirement: LHSO lookup service and endpoints

The system SHALL provide an LHSO lookup service and endpoints that return the full 16-cell matrix and a single suggestion for a validated gedrag×gevolgen pair.

**Spec ref**: REQ-VTH-003-B

#### Scenario: Lookup a matrix cell
@e2e exclude covered by tests/Unit/Service/LhsLookupAnswersTheGridTest.php::testWithoutATableRowTheCellsAnswer (phpunit)

- **WHEN** a lookup is requested for gedrag=C and gevolgen=3
- **THEN** the service SHALL return the matching cell with its suggested intervention and description

#### Scenario: Reject invalid inputs
@e2e exclude covered by tests/Unit/Service/LhsLookupServiceTest.php::testLookupThrowsForInvalidGedrag and ::testLookupThrowsForInvalidGevolg (phpunit)

- **WHEN** a lookup uses an out-of-range gedrag (E) or gevolgen (5)
- **THEN** the service SHALL return a validation error

### Requirement: LHSO classification panel with override enforcement

The system SHALL provide a classification panel in the Handhavingszaak detail that shows the suggested intervention and requires an override reason when the chosen intervention differs.

The panel is the generic decision-table advice on the case page (enforcement-lhs REQ-LHS-CASE-01): the case type names the advice table, the dialog shows its recommendation, and a chosen outcome that differs from it needs a reason, which the server refuses to go without.

**Spec ref**: REQ-VTH-003-B, REQ-VTH-003-C

#### Scenario: Override requires a reason
@e2e tests/e2e/decision-table-advice.spec.ts
@e2e exclude covered in part by tests/Unit/Service/LhsOverrideAuthorizationTest.php::testAThinJustificationIsRefused (phpunit): the service refuses an override whose justification is shorter than 20 characters; that the override-reason field appears in the panel when the chosen intervention differs is not drawn in a browser

- **WHEN** a handler selects an intervention that differs from the suggested intervention
- **THEN** an override-reason field SHALL become visible and required before the classification can be saved


## ADDED Requirements

### Requirement: The location search runs through integriq when it is installed (REQ-LOC-INTEGRIQ-01)

The case location dialog SHALL search addresses through the PDOK proxy of the first installed app among integriq and openconnector, and SHALL check a saved address against the BAG through integriq. Browsers SHALL NOT call PDOK directly. Without either app the dialog SHALL offer the typed-address fields. The saved `case-location` row SHALL have the same fields whichever app answered.

#### Scenario: integriq is installed

- **GIVEN** integriq is installed
- **WHEN** a handler types "Prinsengracht 12" in the location dialog
- **THEN** the suggestions SHALL come from `/apps/integriq/api/pdok`
- **AND** the saved row SHALL carry `formattedAddress`, `addressDesignationId`, `latitude` and `longitude`

#### Scenario: no proxy answers

- **GIVEN** neither integriq nor openconnector answers the address search
- **WHEN** a handler opens the location dialog
- **THEN** the dialog SHALL say address search is not available and offer the fields to type the address in

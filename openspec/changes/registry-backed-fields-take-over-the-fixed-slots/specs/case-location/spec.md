## ADDED Requirements

### Requirement: The location search asks integriq when it has the BAG (REQ-LOC-INTEGRIQ-01)

When integriq is installed and lists the `bag` property source, the case location dialog SHALL search and resolve addresses through integriq's property-source routes. Otherwise it SHALL keep dossiq's PDOK search. The saved `case-location` row SHALL have the same fields either way, with `source` naming where the address came from.

#### Scenario: integriq has the BAG

- **GIVEN** integriq lists the property source `bag`
- **WHEN** a handler types "Prinsengracht 12" in the location dialog and picks the address
- **THEN** the suggestions SHALL come from integriq's `bag/suggest`
- **AND** the saved row SHALL carry `formattedAddress`, `addressDesignationId`, `latitude` and `longitude`

#### Scenario: integriq does not list the BAG

- **GIVEN** integriq is installed but does not list `bag`
- **WHEN** a handler searches an address
- **THEN** the dialog SHALL search PDOK as before

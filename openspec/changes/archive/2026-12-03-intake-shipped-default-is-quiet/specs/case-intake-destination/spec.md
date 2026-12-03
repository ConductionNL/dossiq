# Delta: case-intake-destination

## ADDED Requirements

### Requirement: A shipped intake path without its case type is not a warning

When the instance has not set `portal_filing_case_types`, a shipped path whose
case type is not installed SHALL open nothing and SHALL be logged at debug, not
as a warning. A reference the instance configured itself SHALL still warn.

#### Scenario: a register without Woo
- GIVEN the setting is unset and no `woo-verzoek` case type exists
- WHEN the portal reads its contributions
- THEN no warning is logged and no Woo path is offered

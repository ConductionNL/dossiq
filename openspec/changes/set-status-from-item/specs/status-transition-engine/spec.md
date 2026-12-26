## ADDED Requirements

### Requirement: A setStatus step may take its status name from the item (REQ-STE-SFI-01)

A `dossiq.setStatus` step with `statusFrom` set to a dot path SHALL read the status name from that path in the item it runs on, when the step names neither a literal `status` nor a `role`. The case SHALL then move through StatusTransitionService exactly as a literal `status` would. A literal `status` or a `role` SHALL win over `statusFrom`. A path that reads nothing, or a blank value, SHALL refuse the step with `set_status_missing_status` and the case SHALL keep its status.

#### Scenario: The status name comes from the item

- **GIVEN** a `dossiq.setStatus` step with `statusFrom: "labelStatus"` and no literal `status` or `role`
- **WHEN** it runs on an item whose `labelStatus` is `Gereed`
- **THEN** the case SHALL move to the status named `Gereed` through StatusTransitionService, exactly as a literal `status: "Gereed"` would

#### Scenario: An empty path refuses as before

- **GIVEN** a `dossiq.setStatus` step with `statusFrom` pointing at a missing or empty value
- **WHEN** it runs
- **THEN** it SHALL refuse with `set_status_missing_status` and the case SHALL keep its status

#### Scenario: A literal status still wins

- **GIVEN** a step with both `status` and `statusFrom`
- **WHEN** it runs
- **THEN** the literal `status` SHALL be used

## MODIFIED Requirements

### Requirement: Inspection checklist versioning

#### Scenario: Version checklist
- GIVEN an active checklist at version 3
- WHEN an admin changes it
- THEN a new version 4 MUST be saved in draft status beside version 3, and version 3 MUST stay active

#### Scenario: A running inspection keeps its version
- GIVEN an inspection started on version 3
- WHEN version 4 is published
- THEN that inspection MUST still show the items of version 3

#### Scenario: New inspections use the active version
- GIVEN versions 3 and 4 where 4 is active and 3 is retired
- WHEN a new inspection starts
- THEN it MUST use version 4

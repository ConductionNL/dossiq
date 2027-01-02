## MODIFIED Requirements

### Requirement: Inspection checklist versioning

#### Scenario: Version checklist
- GIVEN an active checklist at version 3
- WHEN an admin changes it
- THEN a new version 4 MUST be saved in draft status beside version 3, and version 3 MUST stay active

#### Scenario: A running inspection keeps its version
@e2e exclude covered by tests/Unit/Service/Inspection/InspectionRunServiceTest.php::testASubmittedRunIsOneCompletedTask (phpunit): a run stores the template it was started on as `templateSnapshot` with its `templateVersion`, so publishing a later version does not change it
- GIVEN an inspection started on version 3
- WHEN version 4 is published
- THEN that inspection MUST still show the items of version 3

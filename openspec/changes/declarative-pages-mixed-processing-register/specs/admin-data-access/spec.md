## MODIFIED Requirements

### Requirement: The processing register is a manifest index page for the data protection officer

#### Scenario: The register and the log are declared pages
- **GIVEN** the page `ProcessingRegister` on `/settings/processing-register`
- **WHEN** it loads
- **THEN** the manifest declares it as an index page over the processing register endpoint, with a sibling tab for the processing log, permission `fg`, and `ProcessingRegisterView` is no longer a routed `type: "custom"` page

#### Scenario: Every function stays reachable
- **GIVEN** any function the old page offered
- **WHEN** the new page is live
- **THEN** it is reachable from the page: the catalogue as the register table, the subject access export and the classification as header links, behind the same `fg` rights check

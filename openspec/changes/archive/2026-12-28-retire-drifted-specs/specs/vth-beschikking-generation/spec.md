## MODIFIED Requirements

### Requirement: A decision letter can be generated as a step of the case's flow (REQ-CRS-06)

A case type's flow SHALL be able to carry a step that generates the decision letter from its template. When the case reaches that step, the letter SHALL be generated and filed on the case without a handler opening the composer.

Rows: `7.4` (dossiq matrix).

#### Scenario: The flow reaches the decision step
@e2e exclude covered by tests/Unit/Listener/DocumentGeneratedListenerTest.php::testADocumentForACaseIsFiledOnIt and tests/Unit/Service/Flow/RetiredDocumentStepsTest.php::testCreateFilesARewrittenPdfOnTheCase (phpunit): the step runs in the flow engine without a user session, and filinq renders the letter
- **GIVEN** a case type whose flow generates the decision letter when the case enters Decision
- **WHEN** a case enters Decision
- **THEN** the decision letter is filed on the case

## REMOVED Requirements

### Requirement: Template-based beschikking generation

**Reason**: dossiq renders no beschikking itself. filinq renders it, through `DecisionTemplateEngine` and `FilinqTemplateEngineAdapter`, from the template a case type configures per kind of decision. Superseded by decision-document, "A case type configures each kind of decision it issues" (REQ-DDC-001) and "A draft starts from the kind's configuration" (REQ-DDC-002).
**Migration**: none.

### Requirement: Required-field validation and template versioning

**Reason**: the required fields are part of a kind's configuration and are checked before a decision is approved, as decision-document REQ-DDC-001 and "Only a valid decision is approved, by someone who may decide it" (REQ-DDC-003) describe. dossiq has no versioned beschikking template schema; templates are filinq's.
**Migration**: none.

### Requirement: Beschikking template management UI

**Reason**: there is no separate beschikking template editor. Document templates are listed, added and edited in the template library, as generate-fills-per-template "An administrator lists, adds and edits document templates" (REQ-CRS-11) describes.
**Migration**: none.

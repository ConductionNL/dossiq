---
status: done
status-note: Reverse-synced 2026-06-13 from an archived fully-implemented change; capability code confirmed present on development.
---
# vth-beschikking-generation Specification

## Purpose
Lets a case type's flow generate the decision letter (beschikking) as one of its steps: the `filinq.generate-document` step renders it from the template, and dossiq files the result on the case. Which template and fields a kind of decision uses is configured per case type in decision-document; templates are managed in the template library (generate-fills-per-template).
## Requirements
### Requirement: A decision letter can be generated as a step of the case's flow (REQ-CRS-06)

A case type's flow SHALL be able to carry a step that generates the decision letter from its template. When the case reaches that step, the letter SHALL be generated and filed on the case without a handler opening the composer.

Rows: `7.4` (dossiq matrix).

#### Scenario: The flow reaches the decision step
@e2e exclude covered by tests/Unit/Listener/DocumentGeneratedListenerTest.php::testADocumentForACaseIsFiledOnIt and tests/Unit/Service/Flow/RetiredDocumentStepsTest.php::testCreateFilesARewrittenPdfOnTheCase (phpunit): the step runs in the flow engine without a user session, and filinq renders the letter
- **GIVEN** a case type whose flow generates the decision letter when the case enters Decision
- **WHEN** a case enters Decision
- **THEN** the decision letter is filed on the case

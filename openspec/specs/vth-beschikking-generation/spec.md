---
status: done
status-note: Reverse-synced 2026-06-13 from an archived fully-implemented change; capability code confirmed present on development.
---
# vth-beschikking-generation Specification

## Purpose
Generates a beschikking (permit decision) document from a versioned template by substituting case merge fields such as applicant, location, activities, and conditions, rendering a PDF, and attaching it to the case. Generation is blocked when required fields are missing and always uses the current template version, and an admin UI lets staff create, edit, and test-generate templates with a merge-field picker and validity dates.
## Requirements
### Requirement: Template-based beschikking generation

The system SHALL generate a beschikking document from a versioned template, substituting case merge fields and attaching the result to the case.

**Spec ref**: REQ-VTH-005-A, REQ-VTH-005-C

#### Scenario: Generate beschikking with merged fields

- **WHEN** a beschikking is generated for a case with all required fields
- **THEN** the service SHALL substitute merge fields (applicant, location, activities, conditions) into the template, render a PDF, and attach it to the case bijlagen relation

### Requirement: Required-field validation and template versioning

The system SHALL block generation when required fields are missing and SHALL only use the current template version for new generations.

**Spec ref**: REQ-VTH-005-B, REQ-VTH-005-D

#### Scenario: Missing required field blocks generation

- **WHEN** a required field is missing
- **THEN** generation SHALL be blocked with an error naming the missing field

#### Scenario: New generations use current version

- **WHEN** a template has a prior version with validUntil before today
- **THEN** new generations SHALL use only the current version

### Requirement: Beschikking template management UI

The system SHALL provide an admin UI to create, edit, view, and delete beschikking templates with a merge-field picker, test generation, and validity dates.

**Spec ref**: REQ-VTH-008-C

#### Scenario: Manage a beschikking template

- **WHEN** an administrator creates or edits a beschikking template
- **THEN** they SHALL be able to pick merge fields, run a test generation with sample data, and set validFrom/validUntil dates

### Requirement: A decision letter can be generated as a step of the case's flow (REQ-CRS-06)

A case type's flow SHALL be able to carry a step that generates the decision letter from its template. When the case reaches that step, the letter SHALL be generated and filed on the case without a handler opening the composer.

Rows: `7.4` (dossiq matrix).

#### Scenario: The flow reaches the decision step
@e2e exclude needs Filinq to render the letter inside a flow run; covered by tests/Unit/Service/Flow/RetiredDocumentStepsTest.php
- **GIVEN** a case type whose flow generates the decision letter when the case enters Decision
- **WHEN** a case enters Decision
- **THEN** the decision letter is filed on the case

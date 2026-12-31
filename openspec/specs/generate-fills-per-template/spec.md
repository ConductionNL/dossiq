# generate-fills-per-template Specification

## Purpose
What dossiq does for generate fills per template. The requirements were first written by the change `generate-fills-per-template` (archived 2026-10-30 under `openspec/changes/archive/2026-10-30-generate-fills-per-template/`) and cover: A template names what it fills in; The generate dialog shows what the chosen template fills in.

## Requirements

### Requirement: A template names what it fills in

The template library SHALL list each template's `fills`, an empty list when it names none.

#### Scenario: the adjournment letter
@e2e exclude covered by tests/Unit/Service/TemplateLibraryFillsTest.php::testTheAdjournmentLetterListsWhatItFillsIn (phpunit)
- THEN Verdagingsbrief lists the decision deadline and the adjournment

### Requirement: The generate dialog shows what the chosen template fills in

The generate dialog SHALL list, under the addressee and the case, each fill of the chosen template whose field the case has.

#### Scenario: Verdagingsbrief on a Woo case
@e2e exclude covered by tests/vitest/templateFills.spec.js ('reads each fill off the case: a date in full, an extension in weeks with the day it ends') (vitest)
- GIVEN a case with decision deadline 1 November 2026 and a statutory extension of P14D
- THEN the dialog lists "Beslistermijn 1 november 2026" and "Verdaging 2 weken, tot 15 november 2026"

### Requirement: A template carries notes for the generate dialog

The template list SHALL answer each template's `notes` (strings, empty when the template has none).

#### Scenario: Woo decision
@e2e exclude covered by tests/Unit/Service/TemplateLibraryFillsTest.php::testTheWooDecisionTemplatesCarryTheirNotes (phpunit)

- **WHEN** the generate dialog lists the templates
- **THEN** the Woo decision templates carry their note about the objection period

### Requirement: An administrator lists, adds and edits document templates (REQ-CRS-11)

The template library SHALL let an administrator list the document templates, add a new one and edit an existing one. A saved template SHALL be offered in the generate dialog from then on.

Rows: `11.11` (dossiq matrix).

#### Scenario: A new template is offered
@e2e exclude the template is added in Filinq's own template library; proven by tests/vitest/generateDocumentFilinqTemplates.spec.js ('offers a template added in Filinq beside the library'), which offers "Ontvangstbevestiging" from Filinq's list in the generate dialog (vitest)
- **GIVEN** an administrator who adds the template "Ontvangstbevestiging"
- **WHEN** a handler opens the generate dialog on a case
- **THEN** the template is offered

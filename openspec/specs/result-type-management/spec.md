---
status: done
status-note: Reverse-synced 2026-06-13 from an archived fully-implemented change; capability code confirmed present on development.
---
# result-type-management Specification

## Purpose
Provides admin tabs for managing the result types and role types attached to a case type. Result types define the allowed case outcomes with Archiefwet/Selectielijst-compliant archival rules, while role types restrict which participant roles are available when assigning case participants; both render in the case type detail view scoped to the current case type.
## Requirements
### Requirement: Result Type Management Tab
The system SHALL provide an admin tab for managing result types on a case type.
Result types define the allowed outcomes for cases of this type, with archival
rules compliant with the Archiefwet/Selectielijst.

#### Scenario: View result types tab
@e2e exclude covered by tests/e2e/case-type-results-and-role-types-lists.spec.ts ("three results added with their archival rules are listed, and one deleted from its row is gone") (playwright): the list shows each result's name, a Retain or Destroy mark and its period, and the Add result button is used; the tab label is not asserted
- GIVEN an admin editing a case type "Omgevingsvergunning"
- WHEN they click the "Results" tab
- THEN the system MUST display all result types linked to this case type
- AND each row MUST show: name, archivalAction (retain/destroy badge), archivalPeriod (formatted)
- AND an "Add" button MUST be visible

#### Scenario: Add a result type with archival rules
@e2e exclude covered by tests/e2e/case-type-results-and-role-types-lists.spec.ts ("three results added with their archival rules are listed, and one deleted from its row is gone") (playwright): results added with Add result are stored on the case type with their action and period and appear in the list
- GIVEN an admin on the Results tab for case type "Omgevingsvergunning"
- WHEN they click "Add" and submit Name "Vergunning verleend",
  archivalAction "blijvend_bewaren", archivalPeriod "P20Y"
- THEN the system MUST create a `resultType` OpenRegister object with `caseType`
  referencing the current case type
- AND the new result type MUST appear in the tab list

#### Scenario: Edit a result type
@e2e exclude covered by tests/e2e/case-type-parts-edit.spec.ts ("a result type kept for P20Y is changed to P25Y in its Edit dialog") (playwright)
- GIVEN a result type "Vergunning verleend" with `archivalPeriod = "P20Y"`
- WHEN the admin changes `archivalPeriod` to "P25Y"
- THEN the result type MUST be updated in OpenRegister

#### Scenario: Delete a result type
- GIVEN a result type "Aanvraag ingetrokken" not referenced by any closed cases
- WHEN the admin deletes it and confirms the dialog
- THEN the result type MUST be removed from OpenRegister
- AND the tab list MUST no longer show this result type

@e2e exclude The delete runs through the case-type page's own list and the server's part-delete guard. `tests/vitest/caseTypePartsPages.spec.js` ("case-type-results opens ResultTypeDetail and deletes a row") proves the results widget is deletable, scoped to the case type and not offered an object-op row action; the refusal for a result type cases use is covered by `CaseTypePartDeleteGuardTest`.

#### Scenario: Name is required
@e2e exclude covered by tests/vitest/resultTypeManagement.spec.js::requires a name and the case type it belongs to (vitest)

- GIVEN the result type creation form
- WHEN the admin submits with an empty name
- THEN the system MUST reject with "Name is required"

### Requirement: Role Type Management Tab
The system SHALL provide an admin tab for managing role types on a case type.
Role types restrict which participant roles are available when assigning case
participants.

#### Scenario: View role types tab
@e2e exclude covered in part by tests/e2e/case-type-results-and-role-types-lists.spec.ts ("four role types added with their generic roles are listed, and an unused one deleted from its row is gone") (playwright): the list shows each role type's name and generic role; the truncated description is not asserted
- GIVEN an admin editing case type "Omgevingsvergunning"
- WHEN they click the "Roles" tab
- THEN the system MUST display all role types linked to this case type
- AND each row MUST show: name, description (truncated)
- AND an "Add" button MUST be visible

#### Scenario: Add a role type
@e2e exclude covered by tests/e2e/case-type-results-and-role-types-lists.spec.ts ("four role types added with their generic roles are listed, and an unused one deleted from its row is gone") (playwright): role types added with Add role type are stored on the case type and appear in the list
- GIVEN an admin on the Roles tab for case type "Omgevingsvergunning"
- WHEN they click "Add" and submit Name "Technisch adviseur" with a description
- THEN the system MUST create a `roleType` OpenRegister object linked to the current case type
- AND the new role type MUST appear in the tab list

#### Scenario: Edit a role type
@e2e exclude covered by tests/e2e/case-type-parts-edit.spec.ts ("the role type "Technisch adviseur" is renamed to "Externe adviseur" and keeps its generic role") (playwright)
- GIVEN a role type "Technisch adviseur"
- WHEN the admin renames it to "Externe adviseur"
- THEN the name MUST be updated in OpenRegister

#### Scenario: Delete a role type
@e2e exclude covered by tests/e2e/case-type-results-and-role-types-lists.spec.ts ("four role types added with their generic roles are listed, and an unused one deleted from its row is gone") (playwright): an unused role type deleted from its row is gone
- GIVEN a role type "Beslisser" not assigned on any active cases
- WHEN the admin deletes it
- THEN the role type MUST be removed from the case type

### Requirement: Case type detail MUST integrate the new tabs
The system SHALL register the Result and Role tabs in `CaseTypeDetail.vue` and
establish the tab-integration framework consumed by member 04.

#### Scenario: Tabs render in the case type detail view
@e2e exclude covered by tests/vitest/caseTypeDetailParts.spec.js::places every widget it declares in its layout, and nothing else and tests/vitest/caseTypeDetailParts.spec.js::scopes the status and field lists to the case type that is open (vitest); the page now draws the parts as widgets, not tabs, and the results and roles come with the blueprint widget
- GIVEN an admin editing a case type
- WHEN the detail view loads
- THEN the General, Statuses, Results, and Roles tabs MUST render without console errors
- AND switching to Results or Roles MUST fetch the correct sub-entities scoped to the case type
- AND each tab component MUST receive the `caseTypeId` prop


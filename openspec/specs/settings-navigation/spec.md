---
status: done
status-note: Synced 2026-11-30 from the archived change advanced-holds-the-catalogue-folders.
---
# settings-navigation Specification

## Purpose

Where case types, attributes, templates and object types sit in dossiq's navigation: each is its own entry under Advanced, case types first; there is no Catalogue level.

## Requirements

### Requirement: The catalogue's folders MUST be entries under Advanced, case types first

dossiq SHALL NOT offer a Catalogue menu entry or page. In both menu structures the Advanced foldout SHALL carry Case types, Attributes, Templates and Object types, in that order and before every other entry of the foldout. Case types, Attributes and Templates SHALL be shown to every user; Object types SHALL be admin-only, for the entry and for the page.

#### Scenario: An administrator opens Advanced
@e2e tests/e2e/settings-advanced-foldout.spec.ts

- **GIVEN** an administrator, in either menu structure
- **WHEN** they open the Advanced foldout
- **THEN** it starts with Case types, Attributes, Templates, Object types
- **AND** there is no Catalogue entry

#### Scenario: A user who is not an administrator opens Advanced
@e2e exclude covered by tests/vitest/advancedHoldsCatalogueFolders.spec.js::🔴 a user who is not an administrator keeps Case types, Attributes and Templates (vitest): the menu is built with the library's own builder and filtered by permission as the app navigation does, and it lists the three entries without Object types
@e2e exclude covered by tests/vitest/advancedHoldsCatalogueFolders.spec.js::a user who is not an administrator keeps Case types, Attributes and Templates and ::has no Catalogue page, and an admin-only Object types page (vitest)

- **GIVEN** a user who is not an administrator
- **WHEN** they open the Advanced foldout
- **THEN** they see Case types, Attributes and Templates, and no Object types

### Requirement: The Object types page MUST keep what only the catalogue offered

The page `ObjectTypes` at `/settings/object-types` SHALL list the object types cases link from `/api/catalogue/object-types`, four per page, with Download as CSV, New object type and Add object type leading to OpenRegister's schemas.

#### Scenario: An administrator opens Object types
@e2e tests/e2e/settings-catalogue-bookmarks.spec.ts

- **WHEN** an administrator opens Advanced, Object types
- **THEN** the object types table, Download and New object type are there, as on the catalogue before

### Requirement: An old catalogue link MUST land on the matching entry

`/settings/catalogue` SHALL redirect: with a `category` query to the Case types page with that query, otherwise to the Object types page.

#### Scenario: A bookmark to a case type folder of the catalogue
@e2e tests/e2e/settings-catalogue-bookmarks.spec.ts

- **GIVEN** a bookmark `/settings/catalogue?category=VTH`
- **WHEN** it is opened
- **THEN** the Case types page opens filtered on VTH

#### Scenario: A bookmark to the catalogue
@e2e tests/e2e/settings-catalogue-bookmarks.spec.ts

- **GIVEN** a bookmark `/settings/catalogue`
- **WHEN** it is opened
- **THEN** the Object types page opens

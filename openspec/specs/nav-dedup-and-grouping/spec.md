---
status: done
---

# nav-dedup-and-grouping Specification

## Purpose
Cleans up the dossiq left navigation so no group and its child share the same label, relabelling the duplicate "Cases" and "Analytics" leaves and retiring the duplicate substitution entry while keeping every page routable. It introduces a "Work" group for the operational work-queue surfaces and completes the Cases and Analytics groups with their dossier and reporting surfaces, implemented purely through src/manifest.json and src/menu-layout.json with no backend, schema, or engine changes.

## Requirements

### Requirement: REQ-PNDG-001 — The system SHALL render each navigation label at most once per group

The system SHALL ensure no navigation group container and its own child render an identical label.
The `Cases` leaf menu entry SHALL be relabelled from "Cases" to "All cases" and the `Analytics`
leaf menu entry SHALL be relabelled from "Analytics" to "Doorlooptijd", while the `CasesGroup`
container keeps label "Cases" and the `AnalyticsGroup` container keeps label "Analytics". The
routes (`Cases`, `Doorlooptijd`) and pages of the relabelled leaves SHALL be unchanged. (ADR-012
deduplication; ADR-037 the labels live in `src/manifest.json#menu`.)

#### Scenario: Cases group no longer contains a child labelled "Cases"

- **GIVEN** the merged navigation after `applyMenuRelocations` runs
- **WHEN** a behandelaar opens the "Cases" group in the left nav
- **THEN** the group container SHALL be labelled "Cases"
- **AND** its case-index child SHALL be labelled "All cases", not "Cases"
- **AND** the child SHALL still route to `Cases` (`/cases`)

#### Scenario: Analytics group no longer contains a child labelled "Analytics"

- **GIVEN** the merged navigation after `applyMenuRelocations` runs
- **WHEN** a team lead opens the "Analytics" group in the left nav
- **THEN** the group container SHALL be labelled "Analytics"
- **AND** its doorlooptijd child SHALL be labelled "Doorlooptijd", not "Analytics"
- **AND** the child SHALL still route to `Doorlooptijd` (`/doorlooptijd`)

### Requirement: REQ-PNDG-002 — The system SHALL expose a single substitution navigation entry while keeping the substitution-settings page routable

The system SHALL retire the duplicate `SubstitutionMenu` top-level navigation entry (label
"Substitution") by adding its id to `src/menu-layout.json#removals`, leaving `SubstitutionAdminMenu`
(label "Substitutions & reassignment") as the only substitution navigation entry. The
`SubstitutionSettings` page (`/substitution`, component `SubstitutionSettingsView`) SHALL remain
declared in `src/manifest.json#pages` and SHALL stay routable for deep links and e2e specs.
This change SHALL NOT relocate that page under Settings (that is the sibling
`dossiq-config-to-settings`).

#### Scenario: Only one substitution entry appears in the nav

- **GIVEN** the merged navigation after `applyMenuRemovals` runs with `SubstitutionMenu` in removals
- **WHEN** a user scans the navigation
- **THEN** exactly one substitution-related top-level entry SHALL be present ("Substitutions & reassignment", route `SubstitutionAdmin`)
- **AND** no entry labelled "Substitution" SHALL appear in the navigation

#### Scenario: The per-user substitution settings page stays reachable

- **GIVEN** the `SubstitutionMenu` nav entry has been removed
- **WHEN** a user opens `/substitution` directly (deep link or e2e spec)
- **THEN** the `SubstitutionSettingsView` page SHALL render
- **AND** the page SHALL remain declared in `src/manifest.json#pages`

### Requirement: REQ-PNDG-003 — The system SHALL group the operational work-queue surfaces under a single "Work" group

The system SHALL add a route-less `WorkGroup` container (label "Work") to `src/manifest.json#menu`
and SHALL relocate the work-queue leaves `MyWork`, `Werkvoorraad`, `WorkflowBoard`, and `Transfers`
under it via `src/menu-layout.json#relocations`, so these four surfaces render as children of one
"Work" group rather than as flat top-level entries. This grouping is the full structure
(`menu_structure` = `full`). The default simple structure (REQ-PNDG-007) is the one board
DqSidebar draws: My work and Team queue stay top-level entries and Board stands under Cases.
The relocations SHALL be applied by the
existing `applyMenuRelocations` engine; no engine code SHALL be added. Each relocated leaf's route
and page SHALL be unchanged.

#### Scenario: Work-queue surfaces render under the Work group

- **GIVEN** the full structure (`menu_structure` = `full`)
- **AND** the merged navigation after `applyMenuRelocations` runs
- **WHEN** the left nav is rendered
- **THEN** a top-level "Work" group SHALL contain `MyWork`, `Werkvoorraad`, `WorkflowBoard`, and `Transfers` as children
- **AND** none of those four SHALL appear as a flat top-level entry
- **AND** each child SHALL keep its original route

#### Scenario: An empty Work group does not render

- **GIVEN** the `applyMenuRelocations` engine's final route-less-and-childless filter
- **WHEN** the `WorkGroup` container has no children for a user's role
- **THEN** the "Work" group SHALL NOT render (route-less container with no children is filtered out)

### Requirement: REQ-PNDG-004 — The system SHALL complete the Cases and Analytics groups for the operational dossier and reporting surfaces

The system SHALL relocate `LocationsMenu`, `StatusRecordsMenu`, and `ArchiefDashboardMenu` under
`CasesGroup`, and SHALL keep `Cases` under `CasesGroup`; and SHALL keep `Analytics`, `CaseMap`, and
`TermijnDashboardMenu` under `AnalyticsGroup` — all via `src/menu-layout.json#relocations`. The
work-queue leaves (`Werkvoorraad`, `WorkflowBoard`, `Transfers`) SHALL be moved off `CasesGroup`
onto `WorkGroup` (REQ-PNDG-003), so `CasesGroup` holds only case-dossier surfaces. No page SHALL be
deleted and no route SHALL change.

#### Scenario: Cases group holds case-dossier surfaces only

- **GIVEN** the merged navigation after relocations
- **WHEN** the "Cases" group is opened
- **THEN** it SHALL contain "All cases" (`Cases`), `Locations`, `StatusRecords`, and `ArchiefDashboard`
- **AND** it SHALL NOT contain `Werkvoorraad`, `WorkflowBoard`, or `Transfers` (those live under "Work")

#### Scenario: Analytics group holds the reporting surfaces

- **GIVEN** the merged navigation after relocations
- **WHEN** the "Analytics" group is opened
- **THEN** it SHALL contain "Doorlooptijd" (`Analytics`), `CaseMap`, and `TermijnDashboard`
- **AND** each SHALL keep its original route

### Requirement: REQ-PNDG-005 — The system SHALL confine all dedup and grouping edits to manifest.json and menu-layout.json

The system SHALL implement this change using only `src/manifest.json` (relabel the two duplicate
leaves; add the `WorkGroup` container) and `src/menu-layout.json` (relocations + the one removal),
honouring ADR-037's separation: `src/manifest.d/*` fragments own *what exists* and SHALL NOT be
edited here, while `src/menu-layout.json` owns *where entries live*. No backend, schema, repair
step, or `applyMenuRelocations`/`applyMenuRemovals` engine code SHALL be modified.

#### Scenario: No fragment or backend file is touched

- **GIVEN** the diff for this change
- **WHEN** the changed file set is inspected
- **THEN** only `src/manifest.json`, `src/menu-layout.json`, and openspec/test files SHALL be modified
- **AND** no file under `src/manifest.d/` and no PHP under `lib/` SHALL be modified

### Requirement: The simple structure is the default and an administrator can bring the full one back (REQ-PNDG-007)
dossiq MUST show the simple structure unless the app setting `menu_structure`
holds the word `full`. Admin settings MUST offer the choice between Simple and
Full. The page controller MUST provide the setting as initial state, so the menu
is right on the first render.

#### Scenario: A case handler opens dossiq on a new instance
- **GIVEN** an instance where `menu_structure` was never set
- **WHEN** a case handler opens dossiq
- **THEN** the main menu MUST show eight entries, the first group without a
  caption and the others under the captions Cases and Relations, with the
  caption My case types between them (amended by case-types-in-my-menu)
- **AND** the entries MUST be Dashboard, My work, Team queue, All cases, Board,
  Tasks, Contacts and Organisations, in that order
- **AND** the case types the user chose MUST stand under My case types

#### Scenario: An administrator brings the full menu back
@e2e exclude The e2e instance runs on the full structure for the whole suite (tests/e2e/ci-seed.sh sets it), and MenuStructureTest plus structureProfile.spec.js cover the setting itself.
- **GIVEN** an administrator on the admin settings page
- **WHEN** they choose Full under Menu structure
- **THEN** `menu_structure` MUST be stored as `full`
- **AND** the next time somebody opens dossiq the menu MUST be the full one

#### Scenario: A stored value that is not a structure
@e2e exclude A unit rule on a string, covered by MenuStructureTest and structureProfile.spec.js.
- **GIVEN** `menu_structure` holds `ful`
- **WHEN** somebody opens dossiq
- **THEN** the menu MUST be the simple one

### Requirement: One manifest carries both structures (REQ-PNDG-008)
Both structures MUST be built from the same manifest and the same fragments.
The full structure MUST be exactly what it was before profiles existed. Neither
structure may remove a page or a route.

#### Scenario: The full structure is unchanged
@e2e exclude An equality between two built manifests, asserted in structureProfile.spec.js against the library's real buildManifest.
- **GIVEN** `menu_structure` is `full`
- **WHEN** the manifest is built
- **THEN** it MUST equal what `buildManifest` makes from the manifest, the
  fragments and `src/menu-layout.json`
- **AND** the menu MUST count 34 entries

#### Scenario: Every page keeps its route
@e2e exclude A comparison of two page lists, asserted in structureProfile.spec.js.
- **GIVEN** either structure
- **WHEN** the manifest is built
- **THEN** it MUST hold the same 66 pages, with the same ids

### Requirement: What leaves the simple menu stays one step away (REQ-PNDG-009)
An entry the full menu offers MUST, in the simple structure, be in the menu, in
settings, in the footer or integrations, or be linked from a page the simple
menu opens.

#### Scenario: A page that left the menu is one link away
- **GIVEN** the simple structure
- **WHEN** a case handler opens My work
- **THEN** the page MUST offer links to Your queue, Assigned to me and Close out
  your day
- **AND** each of those pages MUST still open by its own address

#### Scenario: Set-up entries move to settings
@e2e exclude A reading of the built menu, asserted in structureProfile.spec.js.
- **GIVEN** the simple structure
- **WHEN** the menu is built
- **THEN** Deleted cases, Objects and Mail intake log MUST be in settings
- **AND** every entry the full structure has in settings MUST still be there

#### Scenario: Woo requests open the cases list narrowed to Woo
@e2e exclude The Woo default and the entry's target are asserted in MenuCaseTypesServiceTest and ManifestControllerTest; the list reading `?caseType=` is library behaviour.
- **GIVEN** the simple structure and a user who never chose their menu case types
- **WHEN** a case handler chooses Woo requests under My case types
- **THEN** the cases list MUST open filtered on the Woo request case type that
  `register.d/81-woo-verzoek.json` seeds
- **AND** the entry MUST come from the user's menu choice (case-types-in-my-menu), not from a fixed entry in the profile

### Requirement: An instance can overlay the structure profile through app config (REQ-PNDG-010)

The app config key `menu_overlay` SHALL hold a JSON object shaped like a structure profile file, and the frontend SHALL apply it over the profile the instance picked before it builds a route. A value that is not a JSON object SHALL read as no overlay.

#### Scenario: no overlay
- GIVEN `menu_overlay` is unset, empty or not a JSON object
- WHEN a user opens dossiq
- THEN the navigation is exactly the profile's

#### Scenario: an overlay renames a caption and lifts an entry into the main list
- GIVEN `menu_overlay` holds `{"menu":[{"id":"CasesCaption","label":"Handelsregister"},{"id":"CaseTypesMenu","section":"main","order":29}]}`
- WHEN a user opens dossiq on the simple profile
- THEN the cases caption reads "Handelsregister"
- AND "Case types" is listed under it in the main navigation, not in the settings foldout
- AND its route, icon and every entry the overlay does not name are unchanged

#### Scenario: an overlay removes an entry and narrows a page
- GIVEN `menu_overlay` holds `{"removals":["CaseObjectsMenu"],"pages":[{"id":"CaseTypes","title":"Zaaktypen Handelsregister"}]}`
- WHEN a user opens dossiq
- THEN Objects is not in the navigation and its page stays routable
- AND the case types page is titled "Zaaktypen Handelsregister", after the profile's own overlay on that page

#### Scenario: an example set configures it
- GIVEN the `kvk` example set is installed
- THEN the main navigation reads Dashboard, Mijn werk, Werkvoorraad; Handelsregister with Alle zaken, Werkbord, Taken, Zaaktypen; Relaties with Ondernemingen, Personen

### Requirement: An instance overlay can add a team work queue view to the cases list (REQ-PNDG-011)

An instance overlay (`menu_overlay`) SHALL be able to append a seeded saved view to the Cases page through `configAppend.defaultSavedViews`, with its own title, columns and quick filters, and point a menu entry at it through the entry's `query.savedView`. The shipped views and the shipped Queue entry SHALL stay unchanged on an instance without the overlay.

#### Scenario: the KvK werkvoorraad
- GIVEN the `kvk` example set is installed
- WHEN a member of the registration team opens Werkvoorraad in the navigation
- THEN the cases list opens on the view `werkvoorraad`, titled "Werkvoorraad Handelsregister"
- AND it lists every case of the reader's team, claimed or not
- AND its columns are Zaak, Onderneming, KVK-nummer, Stap, Status, Termijn and Behandelaar
- AND Onderneming and KVK-nummer show the case's own answers `handelsnaam` and `kvkNummer`
- AND its tabs are Open, Termijn deze week, Wacht op ondernemer and Afgesloten, each with its count

#### Scenario: no overlay
- GIVEN `menu_overlay` is unset
- WHEN a user opens Queue
- THEN it opens the unclaimed pool of the user's team, as before

### Requirement: An instance overlay can name and head the organisation pages of a story (REQ-PNDG-012)

An instance overlay (`menu_overlay`) SHALL be able to retitle the Organisations list, remove its default filters,
and replace the OrganisationDetail header keys (`breadcrumb`, `statusPill`, `headerFields`, `headerMeta`) after the
page template is expanded, keeping the template's cards. Without the overlay both pages SHALL stay as shipped.

#### Scenario: the KvK company page
- GIVEN the `kvk` example set is installed
- WHEN a user opens Ondernemingen and then Groenwerk Van Dijk B.V.
- THEN the list is titled Ondernemingen and lists companies from every place
- AND the company's breadcrumb reads Ondernemingen
- AND its header shows the pill Actief, the KVK number 90733105 and the line "ingeschreven" with the registration date
- AND the cards Kerngegevens, Vestigingen, Functionarissen and UBO's are drawn as the template draws them

#### Scenario: no overlay
- GIVEN `menu_overlay` is unset
- WHEN a user opens an organisation
- THEN the breadcrumb reads Organisations and the header is the shipped one

### Requirement: The voorbeeldzaken example set configures the ministry's navigation
The voorbeeldzaken example set MUST carry a `menu_overlay` that draws the navigation of board
`rijkshuisstijl/Sidebar` over the simple structure profile, with configuration only.

#### Scenario: The ministry's groups
- GIVEN an instance with the voorbeeldzaken example set installed
- WHEN Dossiq builds its navigation
- THEN the main list MUST read Dashboard, Mijn werk, the caption Beleid en wetgeving, Dossiers,
  Nota's, Kamervragen, Taken, the caption Relaties, Organisaties and Personen
- AND Werkvoorraad, Werkbord and Objecten MUST NOT be drawn

#### Scenario: Kamervragen asks for attention
- GIVEN open Kamervragen cases
- THEN the Kamervragen entry MUST open the cases list on the saved view over case type kamervragen
- AND it MUST show their count as an attention count

#### Scenario: The create button reads Nieuwe nota
- GIVEN an instance with the voorbeeldzaken example set installed
- WHEN Dossiq draws its navigation's create button (and the workplace header repeats it)
- THEN its label MUST read Nieuwe nota, as boards `rijkshuisstijl/Sidebar` and `rijkshuisstijl/Header` draw it
- AND it MUST open the simple profile's New case form unchanged

### Requirement: REQ-PNDG-006: the navigation carries a Contacts domain at the top level

You reach the people and organisations dossiq knows from the left navigation.
The manifest `menu` SHALL carry one entry with id `Contacts`, label Contacts,
icon `AccountGroupOutline`, route `Contacts` and order 25, so it renders
after the My work group and before the footer. `menu-layout.json` SHALL NOT
relocate, remove or lift it into the settings foldout. The entry SHALL have
no children and SHALL be the only entry whose route leads to the `Contacts`
page. The effective top level SHALL count Dashboard, My work and Contacts,
which stays inside the ADR-097 ceiling of six. This is the full structure
(`menu_structure` = `full`). In the default simple structure (REQ-PNDG-007)
Contacts stands with Organisations under the Relations caption, as board
DqSidebar draws it.

#### Scenario: Contacts is a top-level entry
@e2e tests/e2e/contacts-domain.spec.ts

- **GIVEN** a signed-in handler on the full structure
- **WHEN** you open dossiq
- **THEN** the navigation SHALL show a link labelled Contacts after My work
- **AND** the link SHALL open the Contacts index at `/contacts`

#### Scenario: Contacts stays alone at the top level
@e2e tests/e2e/contacts-domain.spec.ts

- **GIVEN** the full structure
- **AND** the effective menu after `menu-layout.json` is applied
- **WHEN** you count the top-level entries outside the footer and the settings foldout
- **THEN** they SHALL be Dashboard, My work and Contacts and nothing else
- **AND** Contacts SHALL render as a leaf, not a group

#### Scenario: The layout file leaves Contacts where the manifest put it
@e2e exclude a unit test over src/menu-layout.json asserts that `Contacts` appears in neither `relocations`, `removals` nor `settingsSection`; no browser is needed

- **GIVEN** `src/menu-layout.json`
- **WHEN** the unit test reads its relocation, removal and settings lists
- **THEN** none of them SHALL name `Contacts`

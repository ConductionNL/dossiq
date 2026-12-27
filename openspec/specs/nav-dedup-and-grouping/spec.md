---
status: done
---

# nav-dedup-and-grouping Specification

## Purpose
Keeps the dossiq left navigation free of duplicate labels and duplicate entries while every page stays routable. In the full structure the operational work surfaces stand under one "My work" group and the reports are one Reports page in the settings foldout; the default simple structure is the one board DqSidebar draws (REQ-PNDG-007). Implemented through `src/manifest.json`, `src/menu-layout.json` and `src/menu-layout.simple.json`, with no backend, schema or engine changes.

Amended 2026-12-10 to what ships (cov-pw-local NOTE 9 Dec: the earlier text described a "Cases" group, an "Analytics" group and two substitution entries that no longer exist).

## Requirements

### Requirement: REQ-PNDG-001 — The system SHALL render each navigation label at most once per group

The system SHALL ensure no navigation group container and its own child render an identical label.
The `WorkGroup` container is labelled "My work"; its case-list child `MyWork` SHALL be labelled
"Assigned to me" and the case index leaf `Cases` SHALL be labelled "All cases". Routes and pages of
the leaves SHALL be unchanged. (ADR-012 deduplication; ADR-037 the labels live in `src/manifest.json#menu`.)

#### Scenario: The My work group has no child labelled "My work"
@e2e exclude the menu the layout files build, with no user action of its own; covered by tests/vitest/navDedupAndGrouping.spec.js::has no child labelled My work, and names its two case lists apart (vitest)

- **GIVEN** the full structure (`menu_structure` = `full`) after `applyMenuRelocations` runs
- **WHEN** a behandelaar opens the "My work" group in the left nav
- **THEN** the group container SHALL be labelled "My work"
- **AND** its assigned-cases child SHALL be labelled "Assigned to me" and route to `Cases` with saved view `default:my-work`
- **AND** its case-index child SHALL be labelled "All cases" and route to `Cases` (`/cases`)

### Requirement: REQ-PNDG-002 — The system SHALL offer no substitution entry in the navigation

Substitution is administered in the Substitution tab of the admin settings. `SubstitutionAdminMenu`
SHALL stay in `src/menu-layout.json#removals` with its waiver in `removalsReplacedBy`, and
`/substitution-admin` SHALL redirect to that tab. No navigation entry labelled "Substitution" or
"Substitutions & reassignment" SHALL render.

#### Scenario: No substitution entry appears in the nav
@e2e exclude the menu the layout files build, with no user action of its own; covered by tests/vitest/navDedupAndGrouping.spec.js::the %s structure renders none (vitest)

- **GIVEN** the merged navigation in either structure
- **WHEN** a user scans the navigation
- **THEN** no substitution-related entry SHALL be present
- **AND** substitution SHALL be reachable through the admin settings' Substitution tab

### Requirement: REQ-PNDG-003 — The system SHALL group the operational work surfaces under a single "My work" group

The system SHALL keep the `WorkGroup` container (label "My work", route `MyWorkHome`) in
`src/manifest.json#menu` and SHALL relocate `Queue`, `PersonalQueueMenu`, `EndOfDayMenu`, `MyWork`,
`Cases`, `Tasks`, `CaseObjectsMenu` and `WorkflowBoard` under it via `src/menu-layout.json#relocations`,
so these surfaces render as children of one group rather than as flat top-level entries. This
grouping is the full structure (`menu_structure` = `full`). The default simple structure
(REQ-PNDG-007) is the one board DqSidebar draws: My work and Team queue stay top-level entries,
and All cases, Board, Tasks and Objects stand under the Cases caption. The relocations SHALL be
applied by the existing `applyMenuRelocations` engine; each relocated leaf's route and page SHALL
be unchanged.

#### Scenario: Work surfaces render under the My work group
@e2e exclude the menu the layout files build, with no user action of its own; covered by tests/vitest/navDedupAndGrouping.spec.js::holds the eight work surfaces, none of them top-level, each on its own route (vitest)

- **GIVEN** the full structure and the merged navigation after `applyMenuRelocations` runs
- **WHEN** the left nav is rendered
- **THEN** a top-level "My work" group SHALL contain those eight entries as children
- **AND** none of them SHALL appear as a flat top-level entry
- **AND** each child SHALL keep its original route

#### Scenario: An empty group does not render

- **GIVEN** the `applyMenuRelocations` engine's final route-less-and-childless filter
- **WHEN** a route-less container has no children for a user's role
- **THEN** that container SHALL NOT render

### Requirement: REQ-PNDG-004 — The system SHALL offer the reports as one Reports page, not a menu branch

The leaf entries `Analytics` (Lead time), `TermijnDashboardMenu` and `ProcessMiningDashboardMenu`
SHALL be in `removals` of both layout files with `Reports` as their waiver, and the `AnalyticsGroup`
entry (label "Reports", route `Reports`) SHALL stand in the settings foldout (`section: settings`).
The Reports page carries a card per report routing straight at its page, so the `Doorlooptijd`,
`TermijnDashboard` and `ProcessMiningDashboard` pages SHALL stay declared and routable (ADR-112).

#### Scenario: Reports is one page of cards
@e2e exclude the menu the layout files build, with no user action of its own; covered by tests/vitest/navDedupAndGrouping.spec.js::the %s structure offers Reports in the settings foldout only (vitest)

- **GIVEN** either structure
- **WHEN** a team lead looks for a report
- **THEN** the settings foldout SHALL show "Reports", opening `/reports`
- **AND** no "Analytics" group and no Lead time, Deadline monitoring or Process mining leaf SHALL render in the main navigation
- **AND** `/doorlooptijd`, `/termijn-dashboard` and `/process-mining` SHALL still open their pages

### Requirement: REQ-PNDG-005 — The system SHALL confine dedup and grouping to the manifest and the layout files

The system SHALL implement the navigation's dedup and grouping only in `src/manifest.json` (labels,
containers) and `src/menu-layout.json` / `src/menu-layout.simple.json` (relocations, removals,
sections), honouring ADR-037's separation: `src/manifest.d/*` fragments own *what exists*, the
layout files own *where entries live*. No backend, schema, repair step, or
`applyMenuRelocations`/`applyMenuRemovals` engine code SHALL be needed for it.

#### Scenario: Where an entry lives is decided in the layout files

- **GIVEN** a change that moves or retires a navigation entry
- **WHEN** its changed file set is inspected
- **THEN** the move SHALL be in `src/menu-layout.json` or `src/menu-layout.simple.json`
- **AND** no file under `src/manifest.d/` and no PHP under `lib/` SHALL be needed for it

### Requirement: The simple structure is the default and an administrator can bring the full one back (REQ-PNDG-007)
dossiq MUST show the simple structure unless the app setting `menu_structure`
holds the word `full`. Admin settings MUST offer the choice between Simple and
Full. The page controller MUST provide the setting as initial state, so the menu
is right on the first render.

#### Scenario: A case handler opens dossiq on a new instance
@e2e exclude the menu is built from the layout files, with nothing to click; covered by tests/vitest/structureProfile.spec.js ('shows nine fixed entries, the first group without a caption as on DqSidebar, in the order of the design') (vitest)
- **GIVEN** an instance where `menu_structure` was never set
- **WHEN** a case handler opens dossiq
- **THEN** the main menu MUST show nine entries, the first group without a
  caption and the others under the captions Cases and Relations, with the
  caption My case types between them (amended by case-types-in-my-menu)
- **AND** the entries MUST be Dashboard, My work, Team queue, All cases, Board,
  Tasks, Objects, Contacts and Organisations, in that order
- **AND** the case types the user chose MUST stand under My case types

#### Scenario: An administrator brings the full menu back
@e2e exclude covered by tests/Unit/Service/Settings/MenuStructureTest.php::testTheWordFullBringsTheFullStructureBack and ::testAStoredFullReachesThePage and ::testTheSettingsEndpointAcceptsTheKey (phpunit)
- **GIVEN** an administrator on the admin settings page
- **WHEN** they choose Full under Menu structure
- **THEN** `menu_structure` MUST be stored as `full`
- **AND** the next time somebody opens dossiq the menu MUST be the full one

#### Scenario: A stored value that is not a structure
@e2e exclude covered by tests/Unit/Service/Settings/MenuStructureTest.php::testAnythingThatIsNotFullReadsAsSimple (phpunit)
- **GIVEN** `menu_structure` holds `ful`
- **WHEN** somebody opens dossiq
- **THEN** the menu MUST be the simple one

### Requirement: One manifest carries both structures (REQ-PNDG-008)
Both structures MUST be built from the same manifest and the same fragments.
The full structure MUST be exactly what it was before profiles existed. Neither
structure may remove a page or a route.

#### Scenario: The full structure is unchanged
@e2e exclude the menu the layout files build, with no user action of its own; covered by tests/vitest/navDedupAndGrouping.spec.js::builds the full structure exactly as buildManifest builds it from the layout file (vitest)
- **GIVEN** `menu_structure` is `full`
- **WHEN** the manifest is built
- **THEN** its menu MUST equal what `buildManifest` makes from the manifest, the
  fragments and `src/menu-layout.json`, and its pages MUST keep the same ids and routes
- **AND** the menu MUST count 32 entries

#### Scenario: Every page keeps its route
@e2e exclude the menu the layout files build, with no user action of its own; covered by tests/vitest/navDedupAndGrouping.spec.js::holds the same pages, with the same ids and routes, in both structures (vitest)
- **GIVEN** either structure
- **WHEN** the manifest is built
- **THEN** it MUST hold the same 78 pages, with the same ids and routes

### Requirement: What leaves the simple menu stays one step away (REQ-PNDG-009)
An entry the full menu offers MUST, in the simple structure, be in the menu, in
settings, in the footer or integrations, or be linked from a page the simple
menu opens.

#### Scenario: A page that left the menu is one link away
@e2e exclude the menu and page links are built from the manifest and the layout files, with nothing to click; covered by tests/vitest/structureProfile.spec.js ('adds the links to My work and the dashboard without changing the manifest or the full profile') (vitest: My work offers Your queue, Assigned to me and Close out your day as links)
- **GIVEN** the simple structure
- **WHEN** a case handler opens My work
- **THEN** the page MUST offer links to Your queue, Assigned to me and Close out
  your day
- **AND** each of those pages MUST still open by its own address

#### Scenario: Set-up entries move to settings
@e2e exclude the menu is built from the layout files, with nothing to click; covered by tests/vitest/structureProfile.spec.js ('moves the mail intake log to settings, and has no recycle bin') (vitest)
- **GIVEN** the simple structure
- **WHEN** the menu is built
- **THEN** Mail intake log MUST be in settings, and there MUST be no Deleted cases entry because a case is never deleted (cases-are-archival-no-delete)
- **AND** every entry the full structure has in settings MUST still be there

#### Scenario: Woo requests open the cases list narrowed to Woo
- **GIVEN** the simple structure and a user who never chose their menu case types
- **WHEN** a case handler chooses Woo requests under My case types
- **THEN** the cases list MUST open filtered on the Woo request case type that
  `register.d/81-woo-verzoek.json` seeds
- **AND** the entry MUST come from the user's menu choice (case-types-in-my-menu), not from a fixed entry in the profile

### Requirement: An instance can overlay the structure profile through app config (REQ-PNDG-010)

The app config key `menu_overlay` SHALL hold a JSON object shaped like a structure profile file, and the frontend SHALL apply it over the profile the instance picked before it builds a route. A value that is not a JSON object SHALL read as no overlay.

#### Scenario: No overlay keeps the profile navigation
@e2e exclude covered by tests/vitest/menuOverlay.spec.js::'leaves the profile as it is without an overlay or with a malformed one' (an unset, empty or non-object overlay returns the profile unchanged) (vitest)
- GIVEN `menu_overlay` is unset, empty or not a JSON object
- WHEN a user opens dossiq
- THEN the navigation is exactly the profile's

#### Scenario: an overlay renames a caption and lifts an entry into the main list
@e2e exclude covered in part by tests/vitest/menuOverlay.spec.js::'renames, moves, brings in and removes entries the way the overlay says' and ::'keeps what the overlay does not name' (the caption is renamed, case types move under it, route and untouched entries stay; the test uses its own caption text) (vitest)
- GIVEN `menu_overlay` holds `{"menu":[{"id":"CasesCaption","label":"Handelsregister"},{"id":"CaseTypesMenu","section":"main","order":29}]}`
- WHEN a user opens dossiq on the simple profile
- THEN the cases caption reads "Handelsregister"
- AND "Case types" is listed under it in the main navigation, not in the settings foldout
- AND its route, icon and every entry the overlay does not name are unchanged

#### Scenario: an overlay removes an entry and narrows a page
@e2e exclude covered in part by tests/vitest/menuOverlay.spec.js::'renames, moves, brings in and removes entries the way the overlay says' (a removed entry leaves the menu) and ::"applies its page overlays after the profile's" (the page title follows the overlay); that the removed page stays routable has no test (vitest)
- GIVEN `menu_overlay` holds `{"removals":["CaseObjectsMenu"],"pages":[{"id":"CaseTypes","title":"Zaaktypen Handelsregister"}]}`
- WHEN a user opens dossiq
- THEN Objects is not in the navigation and its page stays routable
- AND the case types page is titled "Zaaktypen Handelsregister", after the profile's own overlay on that page

#### Scenario: an example set configures it
@e2e exclude covered by tests/vitest/menuOverlay.spec.js::'draws the main navigation of the boards: three groups, case types under the register caption' (the kvk example set's menu overlay gives the listed main navigation) (vitest)
- GIVEN the `kvk` example set is installed
- THEN the main navigation reads Dashboard, Mijn werk, Werkvoorraad; Handelsregister with Alle zaken, Werkbord, Taken, Zaaktypen; Relaties with Ondernemingen, Personen

### Requirement: An instance overlay can add a team work queue view to the cases list (REQ-PNDG-011)

An instance overlay (`menu_overlay`) SHALL be able to append a seeded saved view to the Cases page through `configAppend.defaultSavedViews`, with its own title, columns and quick filters, and point a menu entry at it through the entry's `query.savedView`. The shipped views and the shipped Queue entry SHALL stay unchanged on an instance without the overlay.

#### Scenario: the KvK werkvoorraad
@e2e exclude covered in part by tests/vitest/menuOverlay.spec.js::"opens Werkvoorraad on the team view of the cases list, counting the team's open cases" and ::"adds the werkvoorraad view to the cases list with the board's columns and tabs" (the view, its title, the seven columns, the two case answers and the tabs); that it lists every case of the team, claimed or not, is only the `@myTeam` filter and has no test over real cases (vitest)
- GIVEN the `kvk` example set is installed
- WHEN a member of the registration team opens Werkvoorraad in the navigation
- THEN the cases list opens on the view `werkvoorraad`, titled "Werkvoorraad Handelsregister"
- AND it lists every case of the reader's team, claimed or not
- AND its columns are Zaak, Onderneming, KVK-nummer, Stap, Status, Termijn and Behandelaar
- AND Onderneming and KVK-nummer show the case's own answers `handelsnaam` and `kvkNummer`
- AND its tabs are Open, Termijn deze week, Wacht op ondernemer and Afgesloten, each with its count

#### Scenario: No overlay keeps Queue on the team pool
- GIVEN `menu_overlay` is unset
- WHEN a user opens Queue
- THEN it opens the unclaimed pool of the user's team, as before

### Requirement: An instance overlay can name and head the organisation pages of a story (REQ-PNDG-012)

An instance overlay (`menu_overlay`) SHALL be able to retitle the Organisations list, remove its default filters,
and replace the OrganisationDetail header keys (`breadcrumb`, `statusPill`, `headerFields`, `headerMeta`) after the
page template is expanded, keeping the template's cards. Without the overlay both pages SHALL stay as shipped.

#### Scenario: the KvK company page
@e2e exclude covered in part by tests/vitest/menuOverlay.spec.js::'names the companies Ondernemingen and draws the company header of board DqCompany' (the list title, the breadcrumb, the Actief pill, the KVK number and the registration line) (vitest); the four register cards are only counted, not drawn
- GIVEN the `kvk` example set is installed
- WHEN a user opens Ondernemingen and then Groenwerk Van Dijk B.V.
- THEN the list is titled Ondernemingen and lists companies from every place
- AND the company's breadcrumb reads Ondernemingen
- AND its header shows the pill Actief, the KVK number 90733105 and the line "ingeschreven" with the registration date
- AND the cards Kerngegevens, Vestigingen, Functionarissen and UBO's are drawn as the template draws them

#### Scenario: No overlay keeps the organisation breadcrumb and header
- GIVEN `menu_overlay` is unset
- WHEN a user opens an organisation
- THEN the breadcrumb reads Organisations and the header is the shipped one

### Requirement: The voorbeeldzaken example set configures the ministry's navigation
The voorbeeldzaken example set MUST carry a `menu_overlay` that draws the navigation of board
`rijkshuisstijl/Sidebar` over the simple structure profile, with configuration only.

#### Scenario: The ministry's groups
@e2e exclude covered by tests/vitest/menuOverlay.spec.js::"draws the board's groups: Beleid en wetgeving over Dossiers, Nota's, Kamervragen and Taken, then Relaties" (the voorbeeldzaken example set's main list and captions) (vitest)
- GIVEN an instance with the voorbeeldzaken example set installed
- WHEN Dossiq builds its navigation
- THEN the main list MUST read Dashboard, Mijn werk, the caption Beleid en wetgeving, Dossiers,
  Nota's, Kamervragen, Taken, the caption Relaties, Organisaties and Personen
- AND Werkvoorraad, Werkbord and Objecten MUST NOT be drawn

#### Scenario: Kamervragen asks for attention
@e2e exclude covered by tests/vitest/menuOverlay.spec.js::"opens Nota's and Kamervragen on saved views over their case types, Kamervragen with an attention count" (the entry opens the saved view over the case type and counts open, non-draft cases as an attention count) (vitest)
- GIVEN open Kamervragen cases
- THEN the Kamervragen entry MUST open the cases list on the saved view over case type kamervragen
- AND it MUST show their count as an attention count

#### Scenario: The create button reads Nieuwe nota
@e2e exclude covered by tests/vitest/menuOverlay.spec.js ("labels the create button Nieuwe nota and keeps the simple profile's New case form") (vitest)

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

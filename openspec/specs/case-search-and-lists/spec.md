---
status: done
---

# case-search-and-lists Specification (dossiq consumer, OpenRegister engine)

**Scope:** dossiq. The query layer is OpenRegister's.
**Depends on:** OpenRegister search quality, operators and facets (openregister#3768, openregister#3806), the objects provider behind Nextcloud unified search, saved views, and the task inbox (openregister#3581).
**Capability area:** `search` in `openspec/parity/capabilities.json`.

## Purpose

A handler types `dakkapel` and expects the four cases about dakkapellen. A
coordinator wants yesterday's list back without rebuilding its filters. A team lead
wants the tasks due next week on one case. This capability is what dossiq does with
a typed term and with the list it produces.

Decision D22 puts the query layer in OpenRegister. dossiq writes no search engine,
no index and no query planner. What dossiq owns is what a case type says about
itself: which of its fields are worth typing a term against, which are worth
filtering on, which belong in a column, and what the page does when the platform
refuses a term.

That ownership is the point. Before it, every surface guessed which fields to scan,
and they guessed differently, so `2026-0042` found the case with that number and the
four that merely mentioned it.

This spec is the index of that capability for the features page. Each requirement
names the change that built it rather than restating that change's rules.

## Where the line runs

| Question | Answered by | Rule lives in |
|---|---|---|
| Which rows match this term | OpenRegister | the search index and the query layer |
| How is this field searched, and with which control | dossiq declares | `lib/Settings/register.d/39-search-declarations.json` |
| Which fields of this case type are worth filtering on | dossiq | the case type's own declaration |
| Which columns does this list show | dossiq | the case type layout and `src/manifest.json` |
| Where is a saved list kept, and who may open it | OpenRegister | saved views, its owner's and the public ones |
| Does a case appear in the platform's own search bar | OpenRegister | the objects provider |

## Requirements

### Requirement: A term matches the fields the case declares, and no others (REQ-CSL-01)

Each `case` property a person types a term against SHALL declare a `matchType`, and
each property a list offers as a filter SHALL declare an `inputControl`. The
declaration SHALL live in the register, so that the list, the facet, the API and the
citizen portal read one answer instead of four.

An identifier SHALL be matched whole. A free text field SHALL be matched as text. A
boolean SHALL be filterable without joining the free text scan, because a column
answering to the word "true" is a wrong answer rather than a better one.

Built by `case-search-declares-its-fields`, requirement REQ-CSD-01.

#### Scenario: The identifier answers to the whole case number
@e2e tests/e2e/case-search-declares-its-fields.spec.ts

- **GIVEN** a case whose identifier is a case number, and a second case that only
  mentions that number in its description
- **WHEN** a handler searches for the number
- **THEN** the first case SHALL be found by its identifier
- **AND** the second SHALL NOT be found by its identifier

### Requirement: A refused term says where it broke (REQ-CSL-02)

A search term takes the platform's operators, brackets and quoted phrases. When the
platform refuses a malformed term, dossiq SHALL show the position and the term
beside the box it was typed into, and SHALL NOT render the refusal as a list with
nothing in it. A reader who cannot tell a broken query from an empty result stops
trusting the count.

A term the platform accepted SHALL draw no hint.

Built by `case-search-declares-its-fields`, requirement REQ-CSD-02.

#### Scenario: The Cases page says where a refused term broke
@e2e tests/e2e/case-search-declares-its-fields.spec.ts

- **GIVEN** the Cases page
- **WHEN** a handler searches with an unbalanced bracket
- **THEN** a hint SHALL name the position and the term
- **AND** the list SHALL NOT report that nothing matched

#### Scenario: A term the page could read draws no hint
@e2e tests/e2e/case-search-declares-its-fields.spec.ts

- **GIVEN** the Cases page
- **WHEN** a handler searches for a plain word
- **THEN** the term SHALL reach the platform as typed
- **AND** no hint SHALL be shown

### Requirement: A case type's own fields filter the list it appears in (REQ-CSL-03)

A case type SHALL say which of its own fields are worth filtering on, and the Cases
page SHALL offer exactly those once that type is picked. A field the case type did
not declare SHALL NOT appear in the bar. With no case type picked there SHALL be no
bar, because a filter over fields no row shares filters nothing.

The filter SHALL be answered by the platform, not applied over a page already
fetched, so that the count under the list and the list itself cannot disagree.

Built by `case-type-fields-filter-the-case-list`, archived 2026-09-20, requirements
REQ-CTF-01 and REQ-CTF-02.

#### Scenario: The bar offers the declared field and not the silent one
@e2e tests/e2e/case-type-fields-filter-the-case-list.spec.ts

- **GIVEN** a case type declaring one of its two extra fields as filterable
- **WHEN** a handler picks that case type on the Cases page
- **THEN** the filter bar SHALL offer the declared field
- **AND** it SHALL NOT offer the one the case type left silent

#### Scenario: A field filter keeps the matching case and drops the other
@e2e tests/e2e/case-type-fields-filter-the-case-list.spec.ts

- **GIVEN** two cases of one type differing in one declared field
- **WHEN** a handler filters on that field
- **THEN** only the matching case SHALL remain in the list

### Requirement: The columns of a list follow the case type (REQ-CSL-04)

A case type SHALL carry its own list layout, so that picking it changes the columns
of the list rather than leaving a reader to read a permit through the columns of a
complaint. Clearing the case type SHALL restore the shared columns.

The layout SHALL live on the case type record, not only in a shipped file, so an
administrator can change it without a release.

Built by `columns-follow-the-case-type`, archived 2026-09-20.

#### Scenario: Picking a case type changes the header
@e2e tests/e2e/columns-follow-the-case-type.spec.ts

- **GIVEN** a case type carrying a list layout of its own
- **WHEN** a handler picks it on the Cases page and then clears it again
- **THEN** the columns SHALL follow the case type
- **AND** clearing it SHALL bring the shared columns back

#### Scenario: Picking one case type under Filter in the simple profile (dossiq#5321)
@e2e exclude the pane-less scope is asserted by nextcloud-vue tests/components/CnIndexPageFolderPaneOff.spec.js and the overlay by tests/vitest/simpleListAndDashboard.spec.js; a live check on All cases follows the nextcloud-vue bump.

- **GIVEN** the simple menu profile, whose Cases list draws no case type pane
- **WHEN** a handler picks one case type under Filter, Case type
- **THEN** the columns SHALL follow that case type and the field filters of its filterable fields SHALL show
- **AND** removing the Case type chip SHALL bring the shared columns back and hide the field filters

### Requirement: A saved list of cases is a lens, not a place (REQ-CSL-05)

A saved view on the Cases and Queue pages SHALL be applied in place. The page's own
address SHALL carry the view's filters, its search term and its sort, and no saved
view SHALL have an address of its own. A handler still sends a colleague the list
rather than a description of it: the address they copy reproduces it.

A sort in an address SHALL be spelled `_order`, the JSON-encoded ordered array
`[{"key": …, "order": "asc"|"desc"}, …]`. That is the spelling every other list in
this app already writes (`src/manifest.json` dashboard `viewAllRoute.query`) and the
only one OpenRegister's object API reads. No other spelling SHALL be written.

Clearing the filters SHALL leave nothing of an applied view in the address — its
filter keys, its search term and its sort all go. A view sets state the reader did
not choose and cannot see the origin of, so anything left behind is state no control
on the page can undo.

**Reason**: the route worked, but what it wrote into the address was a sort format
nothing in the stack reads — not `parseSortKeysFromQuery`, which seeds a list's sort
on load, and not OpenRegister, which accepts `_order` alone. A view's sort therefore
survived only in memory, the two keys reached `searchObjects()` as filters on
whole-result bulk selections, and clearing the filters could remove neither them nor
the view's own filter keys. A view stores filters, a search term and a sort, which is
not enough to be somewhere you go.

#### Scenario: A saved view narrows the list at the page's own address
@e2e tests/e2e/a-saved-view-is-not-a-place.spec.ts

- **GIVEN** a saved view on the Cases page
- **WHEN** it is applied
- **THEN** the address SHALL stay the page's own, carrying the view's filters, its
  search term and its sort

#### Scenario: The sort a view carries survives a reload
@e2e tests/e2e/a-saved-view-is-not-a-place.spec.ts

- **GIVEN** the address a view left behind, opened in a tab that never applied it
- **WHEN** the page loads
- **THEN** the list SHALL be sorted the way the view was

#### Scenario: Clearing the filters leaves nothing of the view behind
@e2e tests/e2e/a-saved-view-is-not-a-place.spec.ts

- **GIVEN** a view carrying filters, a search term and a sort has been applied
- **WHEN** the handler clears the filters
- **THEN** the address SHALL carry none of them

### Requirement: The task list answers its search fields at the engine (REQ-CSL-06)

The Tasks page SHALL offer filters on case, due date range, state and priority, each
answered by the task engine server side. No filter SHALL be applied over a page
already fetched. A lens and a field SHALL compose rather than replace one another,
and both SHALL be carried in the address.

Built by `task-search-fields`, requirement REQ-TASK-021.

#### Scenario: Narrowing the tasks to one case
@e2e tests/e2e/task-search-fields.spec.ts

- **GIVEN** tasks on two cases
- **WHEN** a handler picks one case in the sidebar
- **THEN** only that case's tasks SHALL remain
- **AND** the address SHALL carry the case filter

#### Scenario: A due window narrows inside a lens
@e2e tests/e2e/task-search-fields.spec.ts

- **GIVEN** the Mine lens is active on the Tasks page
- **WHEN** a handler sets a due window
- **THEN** the list SHALL hold their tasks due in that window
- **AND** the lens SHALL still be active

### Requirement: The Cases list filters from its column headers (REQ-CSL-07)

The Cases list in the simple structure SHALL show a filter funnel in the
header of each of its columns, as the DqCases board draws them on Zaak, Type,
Status, Behandelaar and Termijn. A header filter SHALL write into the same
active filters as the filter panel, so the list, its count and the panel
agree.

#### Scenario: Every column of the Cases list has a funnel
@e2e exclude The page and column configuration is asserted in tests/vitest/simpleListAndDashboard.spec.js; the funnel itself is the library's CnIndexPage, covered by nextcloud-vue's own tests.

- **GIVEN** the simple structure is on
- **WHEN** a handler opens the Cases list
- **THEN** the Case, Type, Status, Handler and Deadline columns SHALL each show a filter funnel in the header
- **AND** neither the page nor any of those columns SHALL opt out of header filters

### Requirement: The case list offers the orders the board draws

The Cases page SHALL offer, in this order, sorting by deadline, case title, handler and last change (newest first),
followed by urgency and newest. A list sorted by deadline SHALL show "Termijn" as the chosen order.

#### Scenario: DqCasesSort

- GIVEN the Cases cards sorted by deadline, ascending, with the side panel open
- THEN "Sorteren op" reads "Termijn" and the line under the direction reads the order in words, not the field name

### Requirement: The case cards fit three beside the side panel

In the board look dossiq's index pages SHALL set the card track minimum to 232px, so the case cards fit three beside the
open side panel and four at full width.

#### Scenario: DqCasesSort

- GIVEN the Cases cards with the side panel open
- THEN three cards of about 240px stand in a row

### Requirement: The open-cases list opens on open cases

A case list whose count line speaks of open cases in the reader's teams SHALL open on those cases (`isFinalStatus: false`
and `assignedGroup: @myTeam`) as removable filters, unless the address carries filters of its own or a saved view is
opened. A reader in no team SHALL get no team filter. When the address carries filters of its own, the list and board
views SHALL still hide closed cases (`heldDefaultFilters: ["isFinalStatus"]`) unless the address names `isFinalStatus`
itself (Ruben, 29 October).

#### Scenario: DqCases

- GIVEN /apps/dossiq/cases opened from the menu
- THEN no closed case and no other team's case is listed, and the Active line reads "Status: lopend" and "Team: Woo en informatie"

#### Scenario: DqWorkBoard from a link with its own filters

- GIVEN the Cases board opened from a link that names a case type and a team
- THEN no closed case is listed, and no "Elders" column holds one

### Requirement: The case list shows three lens chips, the rest behind More

In the simple profile the Cases list SHALL show its first three lenses (All, Mine, Due this week) as chips on the row and
every other lens, in its order, behind the More chip.

#### Scenario: DqCases

- GIVEN the Cases list
- THEN the row reads "Alles · Mijn zaken · Termijn deze week · ⋯"

### Requirement: A board card's owner reads as the handler's name

The Cases board view SHALL draw a card's owner as the handler's display name and its initials.

#### Scenario: DqWorkBoard

- GIVEN a case assigned to pieter (Pieter Jansen)
- THEN its card shows the owner "PJ", titled "Pieter Jansen"

### Requirement: Assigned to me explains its order under the list

The Assigned to me view MUST say on its footer that it is sorted by urgency, and MUST explain under the list, as an info
notice, what the urgency follows from and that covered work carries the colleague's name.

#### Scenario: A handler opens Assigned to me

- GIVEN a handler with open cases in their name
- WHEN they open Assigned to me
- THEN the footer reads "{shown} of {total} · sorted by urgency"
- AND an info notice under the list explains the urgency and covered work

### Requirement: The team queue's list columns are the board's

The team queue's list view MUST draw the wait 60px, the case type 172px and the deadline 96px wide, leaving the rest to
the title column.

#### Scenario: A long meta line

- GIVEN a queue row whose meta line is wider than the title column
- WHEN the list renders in the board look
- THEN the title column is the row less the three fixed columns, and the meta line wraps in it

### Requirement: Cases with the same deadline keep one order

Every deadline order the case list declares MUST order cases with the same deadline by when they were received,
earliest first.

#### Scenario: Two cases due the same day

- GIVEN 2026-4865 received 23 Oct and 2026-4866 received 24 Oct, both due 3 Nov
- WHEN the list is sorted by deadline
- THEN 2026-4865 comes first

### Requirement: The team queue deadline reads late under five days

The team queue MUST read a deadline fewer than five days away as late and one up to seven days away as soon.

#### Scenario: Four and six days left

- GIVEN queue rows due in four and in six days
- WHEN the team queue renders
- THEN the first reads late and the second soon

### Requirement: A saved view sorted by deadline keeps equal deadlines in the order they came in

A saved view whose sort starts with the deadline SHALL sort cases with the same deadline by `receivedAt`, oldest first, as the case list's own deadline orders do.

#### Scenario: DqFilterInMenu "Termijn deze week"

- GIVEN Pieter's cases Parkeervergunningen binnenstad (received 28 days ago) and Bezwaar parkeerboete Havenstraat (received 16 days ago) fall due the same day
- WHEN he opens his saved view "Termijn deze week"
- THEN Parkeervergunningen binnenstad is listed first

### Requirement: A reader chooses which columns a list shows (REQ-CSL-COL-01)

The Cases and Tasks lists SHALL offer a Columns tab in their side panel. Each column of the list SHALL be listed there
with a switch, and turning a switch off SHALL remove that column from the list without leaving the page.

#### Scenario: A column is turned off and on again

- **GIVEN** a handler on the Cases list, which shows the column Type
- **WHEN** they open the side panel, choose Columns and turn Type off
- **THEN** the list SHALL no longer show the Type column
- **AND** turning Type on again SHALL bring the column back

### Requirement: A saved case view can be shared with a team (REQ-CSL-SHARE-01)

A user who saves a view on a case, task or queue list SHALL be able to share it with one or more of the teams or departments they belong to, read-only or editable. Members of those groups SHALL see the view in their saved views with the owner's columns and label, and only the owner, an editor or an administrator SHALL change or delete it.

#### Scenario: A team lead shares a view with the handling desk

- **GIVEN** a team lead in group "Team Vergunningen" saves the view "Te beoordelen deze week"
- **WHEN** they share it read-only with "Team Vergunningen"
- **THEN** every member SHALL see the view under shared views with the same columns
- **AND** a member SHALL NOT be able to overwrite it
- @e2e tests/e2e/case-views-shared.spec.ts

#### Scenario: Share targets are the reader's own teams

- **GIVEN** a handler in two teams
- **WHEN** they open the share picker
- **THEN** the picker SHALL offer those two teams and SHALL NOT list groups the handler is not in
- @e2e tests/e2e/case-views-shared.spec.ts

## What this capability does not cover

Stated here rather than left for a reader to discover.

### Answered by a sibling capability

- **A case in the platform's own search bar.** `case-search-via-or-unified-search`
  covers the objects provider and the deep links that make a hit open a page rather
  than a JSON document.
- **Results narrowed to what you may see.** The provider delegates to OpenRegister's
  access rules, so a case outside your grants is not in the answer.
  `case-access-control` holds that half.

### Not built

- **Full text over the content of a document.** The term reaches the case and its
  metadata. It does not reach the words inside an attached file.
- **An alert when a saved list crosses a number.** Threshold alerts sit on complaint
  analytics, not on a saved search.
- **A filter on what a case has ever been.** Every transition is stored and queried
  by process mining, and no list filter asks "was ever in status X".

### Requirement: A handler saves a search as a view of their own (REQ-CRS-08)

A handler SHALL be able to save the current filters, search term and sort of the Cases page as a named view. The view SHALL be offered to that handler only, and applying it SHALL restore the list as it was saved.

Rows: `9.3` (dossiq matrix).

#### Scenario: A handler saves and reapplies a view
@e2e exclude saved views are OpenRegister's, switched on by allowSavedViews; covered by tests/vitest/manifestSavedViews.spec.js, sharing by tests/e2e/case-views-shared.spec.ts
- **GIVEN** a handler who filtered the Cases page to their open permits
- **WHEN** they save it as "My permits" and later apply it
- **THEN** the list shows the same filters and only they see the view

### Requirement: The search page finds a document by the text in it (REQ-CRS-09)

The search page SHALL find a case document by a word that appears only in its file's text, read as the reader, and SHALL show the passage around the word with the word marked. The document's Kind SHALL read "Document" over "hit in the content". A document the reader may not read SHALL not appear.

Rows: `9.6` (dossiq matrix). Board DqZoekresultaten. Issue dossiq#6607.

#### Scenario: A word only in a document's text finds it
@e2e exclude needs OpenRegister text extraction of an uploaded file on the rig (live pass); the source is covered by nextcloud-vue tests/composables/indexSourcesSearchContent.spec.js and the manifest by tests/vitest
- **GIVEN** a case document whose file reads "de masten langs de Lindelaan worden vervangen door ledarmaturen" and whose title and file name do not hold "Lindelaan"
- **WHEN** a handler who may read the case opens `/apps/dossiq/search?q=Lindelaan`
- **THEN** the document is a result, its Kind reads "Document" over "hit in the content"
- **AND** the Result cell shows "de masten langs de **Lindelaan** worden vervangen" with Lindelaan marked

# objections-appeals-nav-group

## MODIFIED Requirements

### Requirement: REQ-POAG-003 — Every Grouped Page Stays Routable (Relocation Moves The Entry, Not The Page)

dossiq SHALL keep every objections-and-appeals DETAIL page routable at its existing route.
Relocation moves only the menu entry, so `/bezwaar-decisions` (+`/bezwaar-decisions/:id`),
`/bezwaar-advice-requests` (+`/bezwaar-advice-requests/:id`), `/bezwaren/:id` and `/beroepen/:id`
SHALL remain registered and reachable by direct URL and e2e specs.

AMENDED 2026-09-02. The `/bezwaren` and `/beroepen` INDEX pages are retired outright, not hidden.
Each was an index over register `dossiq` and schema `case` whose only narrowing was
`filter: { caseType: <uuid> }`, and Cases carries the same register, the same schema and the same
narrowing through its `folderSidebar` (`filterField: caseType`). A second list over identical data
is the duplication this grouping set out to remove, so hiding the entry stopped half way. Detail
routes stay, so every objection and appeal link keeps resolving. The original clause forbidding a
`src/menu-layout.json#removals` entry now holds for a different reason: there is no entry left to
remove.

AMENDED 2026-11-30 (page-topology-cleanup D2.2). `/settings/bezwaar-committees` and
`/settings/bezwaar-committees/:id` are retired with their `BezwaarCommitteesMenu` entry and the
`bezwaaradviescommissie` deep link. An objection advisory committee is a governance body
administered in decidiq (migrate-committees-to-decidiq); a committee assigned to a case is shown
through the decision-making leaf (decision-making-surface).

#### Scenario: Deep links to grouped pages still resolve

- **GIVEN** the grouping has shipped
- **WHEN** a user navigates directly to `/bezwaar-decisions` or `/bezwaar-advice-requests`
- **THEN** the corresponding page SHALL load
- **AND** the page route SHALL be unchanged from before the grouping

#### Scenario: Detail routes remain reachable

- **GIVEN** a `:id` detail route such as `/bezwaren/:id` or `/beroepen/:id`
- **WHEN** it is visited by direct URL
- **THEN** the detail page SHALL load (the grouping did not touch `pages[]`)

#### Scenario: The committee pages are gone

- **GIVEN** the dossiq manifest
- **THEN** no `/settings/bezwaar-committees` or `/settings/bezwaar-committees/:id` page exists
- **AND** no menu entry, `removals` entry or deep link names a bezwaar committee page

# Proposal: case-type-picks-its-tabs

## Why

KvK demo gap 5. Boards DqZaakEenmanszaak and DqZaakJaarrekening draw a case page whose panels belong to the case type: an inschrijving shows its documents, tasks and history and nothing about objections, tenders or grants. Today a case type can pick its side cards (`sideCards`) and its header row (`headerActions`, `primaryAction`), but not its tabs: every case shows the full tab strip, narrowed only by `visibleWhen` conditions written per domain into the page. nextcloud-vue already has `tabsFrom` (detail-tabs-from), which Dossiq does not use, and `caseType` has no field for it.

Which tabs a case shows is a choice of its case type, so it belongs in the case type's configuration, not in page conditions named after a procedure (decision 182).

## What changes

- `caseType.tabs`: an optional, ordered list of ids of the case page's tabs. The case page reads it through `tabsFrom: "@context.caseType.tabs"`. A case type that lists none keeps every tab, so nothing changes on an existing instance.
- Every tab of the case panels gets an id a case type can name. The ten stacked tabs (Files, Contact, Tasks, Email, History, Parties, Decisions, Related, Fees and payments, Archiving) had only `widgetIds`, which `tabsFrom` cannot match; each now carries the id it already resolved to (its first widget id), so deep links and read state keep working.
- The case type editor gets a Case page card (`case-type-case-page`, a data widget scoped to `tabs`, `sideCards`, `headerActions`, `primaryAction`), in the full layout and as an overflow tab Case page in the simple structure. Until now `sideCards`, `headerActions` and `primaryAction` were reachable only through the whole-record edit.

## Out of scope

- The KvK case type packages that set `tabs` (lane C1).
- A picker that lists the page's tab ids by label; the field description names them.

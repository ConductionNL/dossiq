# lead-time-refusal-sentence

## Why

Live on the Zuiddrecht set (live-dossiq-4, 7 Dec 2026), the Doorlooptijd page shows a reader outside the reporting
audience (Pieter, `dossiq-coordinators`) four empty figures, a Download button that answers 403 and a generic
"Niets om te tonen" below them. The Procesanalyse page got a refusal sentence for the same situation the day before
(FINISH-ORDER DECISIONS 2026-12-06T23:35:28Z: a report page never answers a refused reader with a blank page). The
lead time audience stays as it is; only what the refused reader reads changes.

## What changes

- Banner `lt-refused` on the Doorlooptijd page: "Lead time covers every case, so it is for the controller and
  beheerder roles.", shown when `visible.processing-time-monthly` is false; fail-safe hidden when it cannot be read.
- The Download header action shows only when `visible.processing-time-monthly` is true.
- en/nl strings; `WidgetDeclaresRolesTest` lists the banner as a fixed sentence without data.

The empty KPI tiles above the sentence are drawn by nextcloud-vue's KPI row, which keeps a tile whose endpoint
`visibleWhen` answered false; that is fixed in nextcloud-vue, not here.

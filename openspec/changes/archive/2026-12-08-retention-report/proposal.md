# Retention report

## Why

The reports page (board DqRapportages) draws an Archiving card, "Cases per retention period and what is destroyed or transferred this year", but dossiq has no report behind it: the card opens nothing and says the report is not available yet (dossiq#5279). An archivist and a team lead have no place that shows which closed cases reach the end of their retention period this year, which of them are destroyed and which transferred, and which passed their action date without being archived.

## What changes

- A retention report page (`RetentionReport`, `/reports/retention`), listed on the reports page only, with no menu entry of its own (ADR-112: a report is a card or a menu entry, not both; gate 104 `reports-one-page`).
- The report counts the closed cases that carry an archive nomination (`archiveNomination`: destroy or keep permanently) and an archive action date (`archiveActionDate`, the day their retention period ends). For the chosen year it shows how many are destroyed and how many transferred, how many passed their action date and still wait to be archived (`archiveStatus` `nog_te_archiveren`), the cases per year their retention period ends, and the chosen year's cases in date order. The year is a page filter starting on the current year.
- `GET /api/reports/retention?year=YYYY` answers the figures, read as the reader and only for the reporting audience, as the other reports.
- The Archiving card opens the page; its "not available yet" text goes.

## Impact

- New: `lib/Service/Archival/RetentionFigures.php`, `RetentionReport.php`, `lib/Controller/RetentionReportController.php`, `lib/Kernel/Contracts/RetentionReportInterface.php`, `src/manifest.d/99-retention-report.json`.
- Changed: the Archiving card in `src/manifest.json`, `appinfo/routes.php`, `openapi.json`, l10n.
- Spec: new capability `retention-report`.

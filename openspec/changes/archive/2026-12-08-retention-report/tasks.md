# Tasks: retention-report

## 1. The figures

- [x] 1.1 `RetentionFigures` counts the closed cases with an archive nomination and action date: destroyed and transferred in the year, past their action date and still waiting, per year their retention period ends, and the year's cases in date order (`tests/Unit/Service/Archival/RetentionReportTest.php`).
- [x] 1.2 `GET /api/reports/retention?year=YYYY` (`RetentionReportController`, `RetentionReport`) reads the closed cases as the reader, behind the reporting audience gate; the current year when none is given (`tests/Unit/Service/Archival/RetentionReportTest.php`).

## 2. The page

- [x] 2.1 `RetentionReport` page in `src/manifest.d/99-retention-report.json`: a year filter, the three figures, the cases per year and the year's cases; no menu entry.
- [x] 2.2 The Archiving card on the reports page opens the page; `requiresApp` and the "not available yet" text are gone.

## 3. Verification

- [x] 3.1 Live: the Archiving card opens the report on an instance with archived cases, and gate 104 (`reports-one-page`) reports no finding (`tests/e2e/retention-report.spec.ts`, run 8 Dec 2026 on NC 34.0.6 + OpenRegister main: 1 passed; gate 104 findings=0).

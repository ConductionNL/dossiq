# notices-table-reads-its-schema Specification

## Purpose
What dossiq does for notices table reads its schema. The requirements were first written by the change `notices-table-reads-its-schema` (archived 2026-10-30 under `openspec/changes/archive/2026-10-30-notices-table-reads-its-schema/`) and cover: The notices table names its schema where the table reads it.

## Requirements

### Requirement: The notices table reads its rows from the notices endpoint

The Termijnbewaking page's notices-of-default `table` widget (`deadline-report-notices`, type `object-table`) SHALL read its
rows from the endpoint source `/apps/dossiq/api/deadlines/notices` and carry a `limit` of 10. It SHALL carry no `register`,
`schema` or `source` on its content: the endpoint answers the rows by case, so the widget has no schema to read.

#### Scenario: DqDeadlines

@e2e exclude covered by tests/vitest/termijnNoticesTable.spec.js ('reads its rows from the notices endpoint, not from a register list (notices-of-default-by-case)') (vitest) for the widget's content, and by tests/Unit/Service/NoticeOfDefaultRowsTest.php::testNamesEachNoticeByItsCase (phpunit) and tests/vitest/termijnenNoticesByCase.spec.js ('reads the notices by case from the deadlines API, each row opening its case') (vitest) for the rows a stored notice becomes and the table that draws them
- **GIVEN** three stored notices of default
- **THEN** "Ingebrekestellingen en dwangsom" lists them
- **AND** the widget reads them from `/apps/dossiq/api/deadlines/notices` with a limit of 10, and names no register, schema or source

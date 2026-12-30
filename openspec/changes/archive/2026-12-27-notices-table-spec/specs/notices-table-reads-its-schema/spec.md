# notices-table-reads-its-schema delta

## MODIFIED Requirements

### Requirement: The notices table reads its rows from the notices endpoint

The Termijnbewaking page's notices-of-default `table` widget (`deadline-report-notices`, type `object-table`) SHALL read its
rows from the endpoint source `/apps/dossiq/api/deadlines/notices` and carry a `limit` of 10. It SHALL carry no `register`,
`schema` or `source` on its content: the endpoint answers the rows by case, so the widget has no schema to read.

#### Scenario: DqDeadlines

- **GIVEN** three stored notices of default
- **THEN** "Ingebrekestellingen en dwangsom" lists them
- **AND** the widget reads them from `/apps/dossiq/api/deadlines/notices` with a limit of 10, and names no register, schema or source

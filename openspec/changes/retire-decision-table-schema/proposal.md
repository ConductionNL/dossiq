# Retire the old decision-table schema

## Why

Every decision table lives in OpenRegister's `decision-tables` register since
`decision-tables-live-in-openregister` (archived 20 Nov 2026). Dossiq still
ships its own `decisionTable` schema and the repair that copied its rows over,
so an administrator can still find and edit a copy that no flow reads.

The rows that stayed behind are tables that were switched off, or that
OpenRegister refused. No worker can check the live instances, so Ruben decided
on dossiq#10473: export, then remove. The rows are written to a file first, so
removing the schema loses nothing.

## What changes

- The repair `MoveDecisionTablesToOpenRegister` is replaced by
  `ExportRetiredDecisionTables`. On upgrade it writes every row still in the old
  schema to dossiq's app data, `retired/decision-tables.json`, and says how many
  it wrote. With none left it writes nothing.
- `register.d/95-dmn-decision-tables.json`, the `decisionTable` entry in
  `SchemaSlugMap` and its schema digest are removed.
- The Decision tables connection card no longer reads `decision_table_schema`,
  which a fresh install would never set again. Dossiq probes OpenRegister's
  decision-tables register and reports the card, at upgrade
  (`ReportTemplatesConnection`, which now reports both cards) and when dossiq or integriq is enabled.

The `decisionTable` property on `decisionAdvice` stays: it names a table in
OpenRegister's register, not the old schema.

## Impact

- Specs: `decision-tables` (REQ-DTO-002 rewritten, REQ-DTO-006 added),
  `dossiq-decisions-to-decidiq` (REQ-DDTD-003 text).
- Code: `lib/Repair`, `lib/Service/IntegrationStatusService.php`,
  `lib/Listener/TemplatesConnectionListener.php`, `lib/Settings`,
  `appinfo/info.xml`.

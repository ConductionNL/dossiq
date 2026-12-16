# inspection-checklists

## ADDED Requirements

### Requirement: An inspector carries out an inspection without a connection (REQ-CRS-45)

An inspector SHALL be able to fill in a checklist and take photos without a connection. The answers and photos SHALL be kept on the device and sent when the connection returns.

Rows: `16.2` (dossiq matrix).

#### Scenario: No signal on site
@e2e exclude cuts the browser's connection mid-inspection; keepOffline is nextcloud-vue's (#2705, #2706, tested there), switched on by src/manifest.d/72-field-inspection.json (tests/vitest/fieldInspectionConfig.spec.js); verified live 3 Dec 2026 (tasks.md 1.24)
- **GIVEN** an inspector who loses the connection on site
- **WHEN** they finish the checklist and take two photos
- **THEN** the answers and photos reach the case once the connection returns

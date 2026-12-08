# process-mining-bottlenecks

## ADDED Requirements

### Requirement: Process analytics shows dwell time as a heatmap (REQ-CRS-36)

The process analytics page SHALL show a heatmap of statuses against weeks, shaded by median dwell time. Each cell SHALL name its value when read. A column SHALL be named by its week (`W12`), with the year before it only on the first column and where a new ISO year starts (`2026 W12`), and a cell SHALL print whole hours, so half a year of weeks stays legible on one row.

Rows: `10.4` (dossiq matrix).

#### Scenario: A slow week stands out
@e2e exclude needs weeks of status history; covered by tests/Unit/Service/ProcessMining/DwellHeatmapTest.php and tests/vitest/dwellHeatmap.spec.js
- **GIVEN** cases that waited far longer in Review in week 12 than in other weeks
- **WHEN** you open the heatmap
- **THEN** the Review cell for week 12 is the darkest and names its median

#### Scenario: Half a year of weeks stays legible
@e2e exclude needs weeks of status history; covered by tests/Unit/Service/ProcessMining/DwellHeatmapTest.php
- **GIVEN** visits entered in the last week of 2026 and the first weeks of 2027
- **WHEN** you open the heatmap
- **THEN** the columns read `2026 W52`, `W53`, `2027 W01`, `W02`

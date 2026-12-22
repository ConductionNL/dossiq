# vth-checklists-as-rows Specification

## Purpose
The VTH checklists read as the board's list, with an accessible status pill.

## Requirements

### Requirement: The VTH checklists are library rows with a status pill

The VTH admin tab SHALL list each inspection checklist as a library list row: its name, its version and number of items,
and its state as a status pill (success when active, neutral when not). Edit and Delete SHALL be in the row's menu. The
pill's text SHALL meet WCAG AA contrast against its ground.

#### Scenario: An active checklist
@e2e exclude covered by tests/vitest/vthChecklistsAsRows.spec.js ('draws one row per checklist with its name, version and size, and its state as a pill'; the success tint's contrast is the library's) (vitest)

- **GIVEN** the VTH tab with an active checklist "Brandveiligheid", version 3
- **THEN** its row shows "Brandveiligheid", "Versie 3 · …" and an "Actief" pill in the success tint at 5.77:1

#### Scenario: Active checklists first
@e2e exclude covered by tests/vitest/vthChecklistsAsRows.spec.js ('lists the active checklists first and the inactive ones last, each by name') (vitest)

- **GIVEN** the active checklists "Bouwtoezicht fase 1 - Fundering" and "Brandveiligheid" and the inactive "Asbest"
- **THEN** the list reads the two active ones by name and "Asbest" last, as board DqVthSettings draws it

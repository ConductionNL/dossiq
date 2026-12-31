# dossiq-pills-library-tag Specification

## Purpose
What dossiq does for dossiq pills library tag. The requirements were first written by the change `dossiq-pills-library-tag` (archived 2026-10-30 under `openspec/changes/archive/2026-10-30-dossiq-pills-library-tag/`) and cover: dossiq tags are the library tag.

## Requirements

### Requirement: dossiq tags are the library tag

A status, priority or label pill in dossiq SHALL render as nextcloud-vue's tag (`cn-status-badge` with a variant) and
SHALL declare no shape of its own (padding, corner, size, weight, line height); a local rule MAY colour it and then SHALL
set `--cn-status-badge-ink` to its text colour.

#### Scenario: The Cases status column in the board look
@e2e exclude covered in part by tests/vitest/pillsDeclareNoShape.spec.js (vitest): every pill class on a library tag declares no padding, corner, size, weight or line height, and by tests/vitest/localPillsUseLibraryTag.spec.js ('declares no full-pill corner outside the non-tag pill') (vitest): no dossiq stylesheet draws its own pill corner. Not asserted: the board tag's 13px at 600, 12px corner and 21px height in the status colour, which is the library's CSS and needs the rendered Cases page, which the shared e2e instance does not give a stable status column for.

- **GIVEN** the cases index in the board look
- **THEN** each status tag is the board tag (13px at 600, 12px corner, 21px) in its status colour

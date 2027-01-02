# my-work-waiting-longest Specification

## Purpose
The waiting tile on the simple Mijn werk page and its caption, which says how many days the case that waits longest on the applicant has waited. Created by change my-work-waiting-longest (2026-10-30).

## Requirements

### Requirement: The waiting tile says how long the longest wait is

The "Waiting on the applicant" tile on the simple Mijn werk SHALL caption its count with the whole days since the
waiting case that entered its current status first did so, over the same cases the tile counts. Without a wait of
a day or more the caption SHALL be left out.

#### Scenario: Pieter's longest wait
@e2e exclude a tile declaration read; covered by tests/vitest/waitingLongestCaption.spec.js ('captions the longest wait in days since the status was entered', 'reads the same cases the tile counts', 'reads "langste: {count} dagen" in Dutch') (vitest)
- **GIVEN** Pieter has four cases waiting on the applicant, the oldest in its status since 9 days ago
- **WHEN** he opens Mijn werk
- **THEN** the tile reads 4 with "langste: 9 dagen" under it

#### Scenario: Nobody waits
@e2e exclude covered in part by tests/vitest/waitingLongestCaption.spec.js 'captions the longest wait in days since the status was entered' (vitest: the tile declares no `zeroText`, so a zero count has no caption text to show) and nextcloud-vue tests/components/CnStatWidgetCaptionDaysSince.spec.js 'reads zeroText when nothing waits or the oldest entered today' (jest: at zero the caption reads `zeroText`, and 'leaves the caption out when the list cannot be read'). No test mounts the tile with no waiting case and no `zeroText` and asserts that the caption is absent and the count reads 0
@e2e exclude a tile declaration read; covered by tests/vitest/waitingLongestCaption.spec.js ('reads 0 without a caption when nobody waits') (vitest)
- **GIVEN** Pieter has no case waiting on the applicant
- **WHEN** he opens Mijn werk
- **THEN** the tile reads 0 and shows no caption

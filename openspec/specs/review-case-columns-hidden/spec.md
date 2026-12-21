# review-case-columns-hidden Specification

## Purpose
What dossiq does for review case columns hidden. The requirements were first written by the change `review-case-columns-hidden` (archived 2026-10-30 under `openspec/changes/archive/2026-10-30-review-case-columns-hidden/`) and cover: A review case hides Scan and Visible to by default.

## Requirements

### Requirement: A review case hides Scan and Visible to by default

The Files tab on a case whose case type sets `documentReview.enabled` SHALL
start with the Scan result and Visible to columns hidden, and SHALL keep both
in the Columns menu. On any other case both columns SHALL show by default.

#### Scenario: a review case
@e2e exclude covered by tests/vitest/filesTabColumns.spec.js ('a review case starts without Scan and Visible to, which stay in Columns') (vitest)
- GIVEN a case whose case type reviews its documents
- WHEN the Files tab opens for a user who never chose columns
- THEN the table shows the name column without Scan result and Visible to
- AND Columns lists both, unticked

#### Scenario: a plain case
@e2e exclude covered by tests/vitest/filesTabColumns.spec.js ('a review case starts without Scan and Visible to, which stay in Columns', the columnsFor(false) half) (vitest)
- GIVEN a case whose case type does not review its documents
- WHEN the Files tab opens
- THEN the table shows Document, Scan result and Visible to

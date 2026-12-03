---
kind: config
---

# Proposal: frankendesk-cases-segments

## Summary

Board frankendesk/DqCases draws a switch beside the state tabs: Mijn zaken, Team werkplekken, Alles. nextcloud-vue
2.214.0's schema adds `segmentFilters` (nextcloud-vue#2650); the My cases view of dossiq's frankendesk set now
declares it, and moves the reader narrowing from the view's own filter into the switch's default entry, so pressing
Team werkplekken or Alles widens the list.

## Scope

- `lib/Settings/example-sets/frankendesk.json`: the my-caseload view's `overrides.segmentFilters` (My cases
  `assignee: @me` by default, Team workplaces `assignedGroup: @myTeam`, All) and `segmentFiltersLabel` Whose cases;
  the view's `filters` become empty; its description names the three.
- Three en/nl strings.

## Depends on

A nextcloud-vue release that carries #2650 (and #2651 for the count line), and dossiq's lock on it. Merge together
with that lock bump: on an older library the switch is dropped and the view would show every case.

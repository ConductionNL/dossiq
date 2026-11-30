---
kind: code
depends_on:
  - nextcloud-vue/aggregate-list-op (ConductionNL/nextcloud-vue#2590)
  - nextcloud-vue/table-row-groups (ConductionNL/nextcloud-vue#2595)
---

# Proposal: case-types-by-package

## Summary

The case types overview (board DqZaaktypen) shows the case types per package that placed them, each section headed by the package's title, summary, count and version, with the organisation's own case types last. Each row names its steps and its fee.

## What changes

1. Page `CaseTypes` (`src/manifest.json` and `src/menu-layout.simple.json`) sets `rowGroups` on `package`, described by `GET /apps/dossiq/api/packages`.
2. Two columns: Steps (the status types' names in `order`, nextcloud-vue `aggregate.op: "list"`) and Fee (the highest default of the case type's property in group `Kosten`, `aggregate.op: "max"` with the `currency` formatter). `Kosten` is the packages' fee group: configuration, not code.
3. `GET /api/packages` opens to every signed-in user, read only: an administrator still gets the full catalogue; any other user gets only `id`, `title`, `summary` and `version`, so the section heads show for everyone. Install and reload stay admin-only.
4. Dutch labels: Stappen, Kosten, Eigen zaaktypen, "{count} zaaktypen · versie {version}".

Generic: nothing here is named after a package; any package's case types group the same way.

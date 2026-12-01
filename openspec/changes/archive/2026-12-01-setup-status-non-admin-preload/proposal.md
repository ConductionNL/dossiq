---
kind: code
---

# Proposal: setup-status-non-admin-preload

## Why

First-time setup is admin-only: `GET /apps/dossiq/api/setup/status` answers 403 to a user. The shell (nextcloud-vue `useSetupStatus`) still asks on every page load, so every user's first load carries a failed request and a console error (KvK board comparison, 1 Dec 2026, lane DQ item 6). The library already reads a preloaded `setup_status` initial state before it fetches, and treats `{forbidden: true}` as settled.

## What changes

- Dossiq's own page preloads `setup_status: {forbidden: true}` for a user who is not an admin (an initial-state listener on `BeforeTemplateRenderedEvent`, like the other first-load states). An admin gets no preload and keeps reading the live status.
- No change to the endpoint, its admin-only attribute, or the wizard.

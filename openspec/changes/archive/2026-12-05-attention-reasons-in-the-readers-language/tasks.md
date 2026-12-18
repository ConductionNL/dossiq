# Tasks

- [x] 1. Inject optional `IL10N` into `CaseAttentionConditionService`; route the three reasons through `t()` / `n()`.
- [x] 2. Dutch reasons in `l10n/nl.json`.
- [x] 3. Unit test: a Dutch `IL10N` gives the Dutch reason; no `IL10N` keeps English.

> Archived 2026-12-05 (app lane portaliq, overflow). Found while archiving: the three reasons were in `l10n/nl.json`
> only, not in the source catalogue `l10n/source/nl.json`, so the next `npm run l10n:build` would have dropped them.
> Added to `l10n/source/nl.json` and `l10n/source/en.json`, regenerated; `npm run test:l10n` green.

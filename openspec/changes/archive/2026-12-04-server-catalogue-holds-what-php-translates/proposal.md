# The server catalogue holds what PHP translates

## Why

Nextcloud decodes an app's whole `l10n/<lang>.json` the first time a request translates one
of its strings in PHP. Every dashboard widget list and every launchpad render translates a
dossiq widget title or button, so each paid for the full catalogue: `en.json` was 1,428,626
bytes (13,889 of its 14,135 entries equal to their key) and `nl.json` 1,494,433 bytes,
7-8 ms CPU per request (PERF-HANDOFF.md, perf-K1/perf-K2, 4 Dec 2026). The browser never
reads that file; it reads `l10n/<lang>.js`.

Decision: FINISH-ORDER.md DECISIONS, 29 Nov 2026, "fleet backend l10n catalogue size",
option (a): `l10n/<lang>.json` holds only the strings PHP translates, the frontend set stays
in `<lang>.js`, and the app's scanner for dynamically translated backend keys
(`scripts/backend-l10n-keys.js`, `check:backend-l10n`) comes first. Step 1 (the scanner) is
in; this is step 2.

## What changes

- The full catalogue a person edits moves to `l10n/source/<lang>.json`. Every reader
  (`test:l10n`, `check:schema-l10n`, `check:backend-l10n`, the merge driver, the vitest and
  PHPUnit tests that read a catalogue) reads it there.
- `npm run l10n:build` generates both server files from it: `l10n/<lang>.js` as before, and
  `l10n/<lang>.json` with the backend keys only, minus every entry equal to its key (PHP's
  `t()` and `n()` fall back to the key). `check:l10n-js` fails on a stale one.
- Measured on this tree: `en.json` 1,428,626 -> 1,495 bytes, `nl.json` 1,494,433 -> 878,408,
  the other locales about 125 KB -> about 13 KB.
- Hydra gate 102 (manifest-l10n-coverage) reads `l10n/source/nl.json` when it exists
  (ConductionNL/.github#1020); until dossiq's hydra-gates carries that, the v1.19.0 gate
  reports every manifest string missing from `l10n/nl.json`.

Reversible: point `build-l10n-js.js` at writing the full source back to `l10n/<lang>.json`.

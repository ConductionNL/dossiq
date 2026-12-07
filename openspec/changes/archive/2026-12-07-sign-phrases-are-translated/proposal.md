# A phrase picked by sign is translated

## Why

nextcloud-vue's built-in `conditionalPhrase` formatter takes its phrases pre-translated, and a manifest string is not translated, so three dossiq columns read English to a Dutch reader: Termijnsignalen "249 days overdue" / "Due today" / "n days remaining" (DqMyWork, full menu), and "n days inactive" on two stalled-case lists. The Dutch catalogue already holds every phrase. Found live by live-dossiq-4, 7 Dec 2026.

## What changes

- dossiq registers its own `conditionalPhrase` (app formatters take precedence over the library's built-ins): the same pick and fallbacks, with the picked phrase translated through `t('dossiq', phrase, {n})`.
- Spec `sign-phrases-translated` REQ-SPT-01.

## Impact

`src/services/formatters.js`; `tests/vitest/conditionalPhraseTranslated.spec.js`. No manifest change.

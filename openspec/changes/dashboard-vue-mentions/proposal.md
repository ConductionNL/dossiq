## Why

`src/views/Dashboard.vue` and `src/views/dashboard/*.vue` no longer exist: the dashboard is the manifest page `Dashboard` in `src/manifest.json` with widgets. Two specs still name the removed files, so they point at code that is gone.

## What changes

- `dashboard` spec: the implementation notes name the manifest dashboard page and its widgets instead of the removed Vue files.
- `dossiq-case-management` spec: scenarios 12.1 to 12.4 and the implementation note describe the dashboard page and its widgets, not component files.

No scenario is removed. Only the wording that named files changes; the requirements stay.

## Impact

Spec text only. No code changes.

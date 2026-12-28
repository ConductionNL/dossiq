## Why

An admin who edited an active checklist overwrote it under the same id and only raised its version, so version 3 never stayed active beside a draft version 4, and the spec scenario "Version checklist" was not true. Ruben decided on 28 Dec 2026 on dossiq#10816 to build versioning as the spec describes.

## What changes

- Editing the active version saves a new draft with the next version and a `previousVersion` link, beside the active one. The active version keeps serving new inspections.
- Editing a draft or a retired version saves in place and keeps its version.
- A new action, `POST /api/checklists/{id}/publish`, makes a draft the active version and retires the version it was made from.
- The admin list shows a draft as Draft and offers Publish on it.
- A run keeps the template snapshot and version it started with (`templateSnapshot`, `templateVersion` on its task), so inspections in progress do not change.

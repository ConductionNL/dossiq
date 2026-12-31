# A resync can fill a case's first response once

## Why
`firstResponseAt` is declared `readOnly: true`. OpenRegister's `readOnly` refuses any value that
differs from what is stored on an update, including the first one, so a case created without
the date (a Jira case imported before the first response is known) can never get it on a
resync.

## What changes
- `firstResponseAt` is declared `immutable: true` instead of `readOnly`: while it is empty an
  update may fill it, and from the first value on every change is refused.
- The case schema version moves (fragment `99-case-first-response-fillable-once.json`) so an
  instance re-imports the property.

## Impact
- A resync that writes a different date over a stored first response is refused for that
  case; the import mapping should write the date only while the case has none.
- The property is no longer flagged read-only for forms; an empty first response can be filled
  in by a person with update on the case.

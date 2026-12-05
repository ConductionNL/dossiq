# The KvK example set attaches the designed confirmation letter

## Why
The KvK movie opens the confirmation letter on Fenna Roelofs' registration case (HR-2026-0412)
in the word processor. The set attached a plain, unstyled letter, so workspace-demo swapped in
the designed one from `movies/kvk/build-letter.py` at prep time. The set should ship the
designed letter itself.

## What changes
- `lib/Settings/example-sets/kvk/Bevestiging inschrijving Bakkerij De Gouden Korst.docx` is the
  designed letter (real paragraph and table styles, the kvk token colours, Open Sans, a text
  mark instead of a logo), with its default language set to nl-NL so the editor spell-checks Dutch.
- The letter's unit test reads the designed letter's text.

## Impact
Configuration only (example set). No code change.

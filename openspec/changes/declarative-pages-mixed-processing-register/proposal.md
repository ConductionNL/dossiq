# The processing register page is manifest config

## Why
`ProcessingRegisterView` was a hand-written page (348 lines, its own heading, card and table) for a read-only overview. It shared none of the fleet's header, actions or tabs.

## What changes
- `ProcessingRegister` and a new `ProcessingLog` are `type: "index"` pages over the `endpoint` source, reading OpenRegister's processing register (`/api/avg/processing-activities`) and processing log (`/api/avg/verwerkingen`). Both carry `permission: "fg"` and are linked by page tabs.
- The subject access export and the case-type classification stay reachable as header links ("Export a subject access request", "Classify case types").
- `ProcessingRegisterView`, its registry entry, its row helper and their specs are deleted.
- The count of unclassified case types is no longer drawn on this page; a case type without a processing activity is classified on the case types page the "Classify case types" link opens.

# Three dossiq specs follow what ships: in-sight tier, 404 for unlisted readers, the shipped relation types

## Why

The coverage lanes listed these scenarios as drifts: the spec described behaviour dossiq does not have, so no test could be linked.

- `werkvoorraad-intelligent-queue`, Warning tier boundary: the spec says a deadline 8 working days away is `normal`. `UrgencyScorer` has an `inSight` tier between `warning` and `normal` (default window 10 working days, never below the warning threshold), scored on the same base as `normal`. The spec never mentioned it.
- `document-access-exception`, detail and download: the spec says 403. `InformatieobjectReader` answers 404, the same answer as for a document that does not exist, so a reader who is not listed cannot learn that the document exists.
- `related-case-linking`, Relation type is mandatory: the spec lists `vervolg`/`onderwerp`/`bijdrage`. The shipped types are `vervolg`, `subject`, `bijdrage`, `samenhang` and `waitsOn` (`CaseRelationService::RELATION_TYPES`, one typed property each in `CaseRelationCodec`).

Decision (coordinator rule of 23 Dec 2026, same as openregister and keepiq): the shipped code is the authority unless the code is the bug. None of the three is a bug: the in-sight tier is deliberate queue signalling, 404 discloses less than 403, and the relation types are the ones the register, the codec and the UI use.

## What changes

- Deterministic Urgency Scoring names the `inSight` tier; the Warning tier boundary scenario expects `inSight` at 8 days and `normal` at 11.
- The detail and download scenario expects 404 and says why.
- The relation type scenario lists the shipped types and the refusal reason.
- Each changed scenario is linked to the PHPUnit test that proves it (two new tests, three existing).

## Impact

Spec and tests only. No code, schema or API change.

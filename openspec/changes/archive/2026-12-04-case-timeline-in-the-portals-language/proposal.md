# The case timeline in the portal's language

## Why

With the case labels, steps and turn words in English, MijnOverheid (voorbeeld) in English still told Esther what happened on MVZ-2026-1187 in Dutch: the timeline entries are stored text, written once in Dutch (helper-portaliq-2, seen live, 4 Dec 2026).

## What changes

- A timeline entry may carry its message in other languages in its field `portalTranslations` (`{"en": {"message": "..."}}`). `DeclareTimelineKinds` declares that field (type object) on every kind, because OpenRegister drops an undeclared field.
- `PortalContributionProvider::caseTimeline()` hands the entries through `OverviewWords::entriesSpoken()`: the message in the language of the contribution call (full code, then primary subtag), else as written; the map itself is not handed on.
- The voorbeeldzaken set's four public entries on MVZ-2026-1187 carry their English message.

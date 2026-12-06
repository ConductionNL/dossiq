# Case words in the portal's language

## Why

On MijnOverheid (voorbeeld) read in English, the case page's status badge said "In behandeling" and the term note "Wij hebben de termijn met vier weken verlengd." (demo-portals, 4 Dec 2026). The case carries `statusPublicLabel` and `termNote` as one Dutch string each, while the statusType already holds its public label in English and the portal already knows the reader's language. Nothing carried the other languages to the portal.

## What changes

- The case gets `portalTranslations`: per language besides Dutch, the applicant's words (`statusPublicLabel`, `termNote`). Written by `ApplicantTermNoteListener` on every save; named in `CITIZEN_CASE_FIELDS`.
- `CaseTypeReader::statusPublicLabels()` reads the statusType's public label per language (its name only when it declares no public label).
- `ApplicantTermNote::noteIn()` writes the term sentence in Dutch or English.
- The public steps (`caseSteps`) read the status labels in the portal's language; they were read Dutch first although the provider call already speaks it.
- portaliq (companion change `a-record-reads-in-the-readers-language`) reads a field in the reader's language from the row's `portalTranslations` and never shows the map.

## Decision (lane, Ruben offline)

One map on the case rather than a second field per word: the portal reads it generically, a new word needs no portal change, and the Dutch fields every other reader uses stay as they are.

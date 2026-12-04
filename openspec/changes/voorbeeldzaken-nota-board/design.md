# Design

- Sections, not a new widget: `overviewSections` rows read the case's properties by name, with labels
  in Dutch and English. The board's quote block is one row in a one-column section; the six facts
  are a three-column section; the core is a one-column section of three numbered rows.
- `overviewCards` lists only `case-overview-sections`. Per `register.d/99-case-type-overview-cards.json`,
  the generic cards show only while that list is empty, so the note loses them without a page change.
- Datum reads the case's `receivedAt`, so it moves with the seed's date offsets.

## Decisions to confirm
- The board's Parafen route, Documenten list, Termijn anchor, Gekoppeld, Taken and Verloop side
  cards are not in this change; they follow per card.

## Paraaf buttons (task 4)
The board's three header buttons are the case type's own transition buttons (case-type-transition-actions).
`label` is a plain string and the beleidsnota package is also used in English (La Frankendesk's
hot-desking policy), so `transitionActions` becomes translatable in the caseType schema: OpenRegister's
TranslationHandler resolves a language-keyed value of any type, so `{ "nl": [...], "en": [...] }` hands
each reader one list, and a plain list (the KvK packages) is not language-keyed and stays as it is.
Paraaf zetten and Paraaf met opmerking move the note to Vastgesteld (the decision); the per-signatory
parafen route has no status of its own in this package. request-information stays in headerActions so
La Frankendesk keeps its button.

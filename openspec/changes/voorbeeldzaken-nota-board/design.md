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

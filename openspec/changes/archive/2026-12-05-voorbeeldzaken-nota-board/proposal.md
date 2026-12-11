# The ministry's nota reads as its board

## Why
Board `rijkshuisstijl/DqNota` shows a policy note as the note itself: what it asks the decision maker
to decide, its key facts (kind, policy area, dossier, date, classification, Woo) and the three points
of its core. Live, a beleidsnota case shows the generic overview cards (case data, priority,
locations, case plan, term and payment, flows), none of which the board draws. The ministry movie
films this page.

## What changes
- The beleidsnota package declares eight more fields (gevraagdBesluit, soortNota, dossier,
  rubricering, openbaarheid, kernpunt1 to kernpunt3), three overview sections (Gevraagd besluit,
  Kerngegevens, Kern van de nota) and `overviewCards: ["case-overview-sections"]`, so its overview
  shows only those sections.
- The voorbeeldzaken example set fills them on MVZ-2026-4021 with the board's text.

Configuration only: `overviewCards` and `overviewSections` are existing case type keys. No other case
type changes, so kvk, zuiddrecht and frankendesk look as before.

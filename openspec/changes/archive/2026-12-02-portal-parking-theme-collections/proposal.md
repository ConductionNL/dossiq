# Proposal: portal-parking-theme-collections

## Why

portaliq's theme page Parkeren (`life-domain-theme-pages` T09, board
ThemeOverview) draws "Wat moet ik regelen", "Wat kan ik regelen", "Mijn zaken
over parkeren" and "Mijn parkeervergunningen". dossiq tagged only its permits
and the plate change with `theme: parkeren`, so the tasks and cases blocks
stayed empty, "Parkeervergunning aanvragen" and "Bezoekersuren kopen" were
declared by no app, and the address in the permit's meta line carried the
label "Adres", which the board does not draw.

## What changes

- A case type may name a portal theme (`portalTheme`); a type that issues a
  permit already names one in `issuesPermit.theme`, which counts when
  `portalTheme` is empty. dossiq copies the type's theme onto every case on
  each save, and onto each request for completion from its case when the
  request is written.
- Per theme dossiq declares `<theme>Zaken` ("Mijn zaken" narrowed on the
  theme by a server-side `filter`, tagged with the theme) and `<theme>Taken`
  (the open requests narrowed the same way).
- A case type may declare `portalStart` (label, the line under it, and what
  the form asks). Every current case type that does becomes a create action
  `start<Identifier>` that opens a case of that type, tagged with the type's
  theme. It is a start point, so it also gets its page and a tile under
  "Wat kan ik regelen" on the overview. The shipped `parkeervergunning-bewoners`
  ("Parkeervergunning aanvragen") and the new shipped type
  `bezoekersuren-kopen` ("Bezoekersuren kopen") declare one. Which procedures
  a resident starts online is configuration; the code names none.
- The permit's address stands in the meta line without a label.

## Out of scope

- The plate written with dashes (GZ-482-K) and the visitor permit's
  "Nog 26 bezoekersuren over": dossiq stores the plate without dashes and
  keeps no hours balance. Both are presentation the portal would format, or
  a balance the permit would have to keep; left for a decision.
- The three tasks the board draws for the parking case are portal tasks on
  the case, not requests for completion; the theme page reads the requests.
- Mijn zaken lists a case once per cases collection that holds it; with a
  theme collection beside Mijn zaken, portaliq must list a case once.

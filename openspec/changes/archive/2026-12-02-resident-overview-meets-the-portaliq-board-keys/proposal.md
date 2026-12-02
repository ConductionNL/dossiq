---
kind: code
---

# Proposal: resident-overview-meets-the-portaliq-board-keys

## Why

portaliq built three board keys for the Zuiddrecht resident pages (board MyOverview, change
`zuiddrecht-resident-pages-match-the-boards` and `a-resident-opens-one-message`) and asked the dossiq
lane to declare them (COORDINATOR-QUEUE, helper-portaliq-1, 2 Dec 2026 19:07Z, 19:10Z, 19:22Z):

1. portaliq#3320: a `cta` tile may carry `groupHeading` / `groupLead`; the run of start tiles on
   Mijn overzicht stands under "Wat kan ik regelen" / "Dit kunt u meteen online regelen.".
2. portaliq#3321: an inbox collection may name `recordField` + `recordCollection`; Sanne's message
   case card and "Naar uw zaak" then open the case.
3. portaliq#3325: an `inbox` block with `display: recent` lists the changes to the resident's
   records under "Recent".

## What changes

- `PortalPages::residentOverviewBlocks()`: the first start tile carries the heading and line; a
  "Recent" inbox block closes the page, after "Nieuwe berichten".
- `PortalContributionProvider::CITIZEN_INBOX` (the `berichten` collection): `recordField: caseId`,
  `recordCollection: mijnZaken`.

Declarations only; portaliq renders them. "Mijn dossiers" is not part of this: its board draws only a
loading state, so its content is not drawn yet.

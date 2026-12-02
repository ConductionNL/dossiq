---
kind: code
---

# Proposal: resident-overview-ends-with-recent

## Why

portaliq#3325 gave the `inbox` block `display: recent`: the messages about the resident's records,
each with its first line and day, and "Alles gezien" (board MyOverview, "Recent"). The portaliq lane
asked the dossiq lane to place it on the resident overview (COORDINATOR-QUEUE, helper-portaliq-1,
2 Dec 2026 19:22Z). The two other asks of that round, the "Wat kan ik regelen" heading on the start
tiles and the message's case link, landed in dossiq#7808 and dossiq#7807.

## What changes

`PortalPages::residentOverviewBlocks()` ends the overview with
`{type: inbox, collection: berichten, limit: 5, label: Recent, display: recent}`, after "Nieuwe
berichten". A message lands in it through the case link dossiq#7807 declares (REQ-PORTAL-035).

"Mijn dossiers" is not part of this: its board draws only a loading state.

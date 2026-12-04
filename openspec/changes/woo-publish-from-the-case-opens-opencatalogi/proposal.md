---
kind: code
---

# Proposal: woo-publish-from-the-case-opens-opencatalogi

## Why

`a-delivered-set-is-written-by-publishing-only` (archived 2026-12-04) removed the hand-made delivered set and named
"Publish (Woo)" under More as the way a set is made. That action is still a confirm-only `api-call` to
`POST /api/cases/{id}/woo/publish`. The drawn board `opencatalogi/OcPublish` shows the publish as a screen: what is
published (the decision and the public documents), the catalogue, the publication date, the information category and
a toggle to tell the requester. Decision 256 places that screen in opencatalogi, so dossiq links out to it rather than
drawing its own dialog.

## What changes

- "Publish (Woo)" on a Woo request opens opencatalogi's publish screen for this case, carrying the case so the screen
  can read its decision and public documents, in place of the confirm-only call.
- The delivered set is still written by the publish itself (the requirement of the archived change stands).
- Without opencatalogi the action stays the confirm-only call it is today.

## Depends on

opencatalogi's publish screen (board OcPublish) taking a case reference. If it does not yet, that is opencatalogi's
half and is built there first.

---
kind: code
---

# Proposal: woo-publish-from-the-case-opens-opencatalogi

## Why

`a-delivered-set-is-written-by-publishing-only` (archived 2026-12-04) named "Publish (Woo)" under More as the way a
delivered set is made. This change was opened to make that action link out to an opencatalogi publish screen that
takes a case reference (decision 256: publishing is opencatalogi's screen, dossiq links out).

The drawn boards settle where the link-out sits, and it is not before the publish:

- `opencatalogi/OcPublish` notes: "Publiceren (Woo) staat alleen bij de behandelaar van de zaak en vraagt eerst een
  bevestiging. Na het publiceren toont de zaak: Gepubliceerd: publicatie bekijken." Its own publish dialog lists a
  publication that "de behandelaar publiceerde ... vanuit de zaak" with an "Open zaak" link back.
- `dossiq/DqDecision` and `dossiq/DqCaseDocuments` draw Publish (Woo) under More on the case.

So the publish stays on the case (the `CasePublishDialog` the case already opens: what goes along, what never does,
then a confirm), and the link out to opencatalogi is "Published: view the publication" afterwards. opencatalogi has
no publish screen that takes a case reference, and the board draws none.

That link was broken: dossiq wrote `wooPublicationUrl` as `/index.php/apps/opencatalogi/<catalogSlug>/<id>`, a path
no opencatalogi page route answers (its publication page is `/publications/:catalogSlug/:id`; the catch-all serves
the app shell, which matches no route). The intake side (`CollectionCaseLinks::publicationPath`, the objectUrl of a
case's linked publication) built the same wrong path.

The live pass found a second break on the same path: opencatalogi's publication schema requires `organization` (the
OpenRegister organisation uuid) on a published publication and reads its DiWoo publisher from it. dossiq's payload never
sent it, so every Publish (Woo) from a case was refused ("Field organization is required in state published").

## What changes

- The publication link dossiq writes on a case (`wooPublicationUrl`, and the case-object `objectUrl` of a collected
  publication) points at opencatalogi's publication page, `/index.php/apps/opencatalogi/publications/<catalogSlug>/<id>`.
- The publication payload names the organisation that owns the case as `organization`.
- Publish (Woo) keeps publishing from the case after its dialog's confirm; no opencatalogi screen is built for it.
- Cases already published keep their stored link until they are published again (no repair step: a wrong link opens
  the opencatalogi app, not a page of somebody else's).

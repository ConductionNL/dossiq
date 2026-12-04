# Tasks: woo-publish-from-the-case-opens-opencatalogi

- [x] 1.1 Find or build opencatalogi's publish screen route that takes a case reference (board OcPublish). Found none, and the board draws none: OcPublish keeps Publish (Woo) on the case behind a confirm and links out afterwards ("Gepubliceerd: publicatie bekijken"). DECISION (lane, RUBEN ASLEEP): follow the board; proposal and delta rewritten to it.
- [x] 1.2 The case's link out points at opencatalogi's publication page: `OutcomePublisher::buildPublicationUrl` and `CollectionCaseLinks::publicationPath` write `/index.php/apps/opencatalogi/publications/<catalogSlug>/<id>` (was `/apps/opencatalogi/<catalogSlug>/<id>`, which no page route answers); unit tests follow
- [ ] 1.3 Live: from a decided Woo request, Publish (Woo) and confirm; "Published: view the publication" opens opencatalogi's publication page (decision 139)

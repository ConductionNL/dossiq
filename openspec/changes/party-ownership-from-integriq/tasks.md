# Tasks: party-ownership-from-integriq

- [x] 1.1 `Registry/PartyOwnership` asks integriq's `RecordOwnershipServiceInterface::forObject()` when integriq is installed and answers `local` otherwise; `sourceOwned` is added to the answer. Unit test `tests/Unit/Service/Registry/PartyOwnershipTest.php`.
- [x] 1.2 `GET /api/parties/{id}/ownership` (`PartyOwnershipController`): 401 without a caller, 400 for a schema other than `brpPerson`/`kvkCompany`, 404 when the caller may not read the party, 503 when integriq fails. Unit test `tests/Unit/Controller/PartyOwnershipControllerTest.php`.
- [x] 1.3 Contact page: "Source" side card for a source-owned person; "Delete contact" hidden for it (manifest `visibleWhen` on the dossiq read).
- [x] 1.4 Organisation page: the same Source card in the `cn:organisation-detail` instance's own `sideColumn` override (it offers no delete action). Vitest `tests/vitest/partyOwnershipSource.spec.js` reads both pages from the expanded manifest.
- [ ] 1.5 Live: with integriq and a BRP synchronisation set to `source`, a synchronised person shows the card and no delete; a person made in dossiq keeps the delete; without integriq the delete shows.

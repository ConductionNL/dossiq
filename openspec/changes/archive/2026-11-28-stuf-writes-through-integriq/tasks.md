# Tasks: stuf-writes-through-integriq

- [x] `ConnectedSystemCaseWriter` and `ConnectedSystemDocumentFiler`, with tests on real collaborators.
- [x] `StufProviderQueryListener` hands a mapped write to the writer and returns its outcome.
- [x] `stufEndpoint` 1.2.0: `acceptsWrites`, `documentTypeMappings`; case `originSystem`, `originIdentifier`.
- [x] Integriq event stubs refreshed from integriq's `stuf-provider-writes` change.
- [x] Live pass: creeerZaak, updateZaak and voegZaakdocumentToe through integriq's route on an
  instance with both apps, the background service account set and an endpoint that accepts writes.
  - Done 28 Nov 2026 on a sandbox (NC 34.0.6, MariaDB, OpenRegister main, integriq and dossiq
    development): an integriq `stuf-zkn` source with a WS-Security UsernameToken (nonce + created)
    and `acceptsProviderRequests`, a dossiq `stufEndpoint` naming it with `acceptsWrites`, `KAP` mapped
    onto a case type and `Besluit` onto a document type, `background_service_account` set.
    FIRST RED: every provider request (query and write) went unanswered, integriq answered "not
    answered by any app" with HTTP 500. The request runs with nobody signed in and the endpoint row is
    readable only by dossiq staff and the background service, so `findOne(stufEndpoint)` came back
    empty. Fixed: `StufRegisterAccess::endpointOfSource()` reads that row as configuration, used by
    both provider listeners (`StufRegisterAccessTest`). Then: creeerZaak Bv03 (HTTP 200), case
    "Kapvergunning Dorpsstraat 1" opened, owner `dossiq-svc`; updateZaak Bv03, title now
    "Kapvergunning Dorpsstraat 1 (drie eiken)"; voegZaakdocumentToe Bv03, `besluit.pdf` on the case.
    Refused, read from the caller's side: an unmapped zaaktype Fo03 HTTP 400 "Het zaaktype is niet
    gekoppeld aan een zaaktype in dossiq."; a document marked BEPERKT OPENBAAR under a type whose
    default is intern Fo03 HTTP 400 "Het document is niet opgenomen in het dossier."; a wrong
    password HTTP 401.

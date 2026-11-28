# Tasks: bsn-reveal-logged

- [x] 1.1 Tests: bsnRevealLogged (red on development), requesterProjection two new cases (red on development).
- [x] 1.2 Schema flags + version, card reveal url + line, projection guard.
- [x] 1.3 Live with openregister #4843: the page payload holds the mask; one property.revealed row per Tonen. (live 28 Nov 2026, help-launchpad-2: NC 34.0.6 + MariaDB + Redis, OpenRegister main (property-explicit-reveal), dossiq development, Zuiddrecht set: on DqContact Henk Bakker every brpPerson payload the page reads (list and object) holds the mask '*****4013'; Identiteit reads 'BSN *****4013 [Tonen]' and 'Het tonen van het BSN wordt gelogd.'; Tonen reads the object with _reveal=citizenServiceNumber, the number 999994013 shows, and OpenRegister holds exactly one audit row property.revealed {property: citizenServiceNumber} for that one press)

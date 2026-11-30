# Tasks: organisation-header-open-cases

- [x] 1.1 Test: the header counts open cases and names them in nl singular/plural; no pill (`tests/vitest/organisationHeaderOpenCases.spec.js`, red on development).
- [x] 1.2 Config + en/nl keys.
- [x] 1.3 Live: DqOrganisation reads "· 1 lopende zaak" on :8080 after the nextcloud-vue release. (live 28 Nov 2026, help-launchpad-2: NC 34.0.6 + MariaDB + Redis, OpenRegister main, dossiq development 0.4.72 with nextcloud-vue 2.235.2, Zuiddrecht set: DqOrganisation Buurtvereniging Oost reads 'Organisaties / Buurtvereniging Oost · 1 lopende zaak' in the header line; no count pill (only the legal-form pill Vereniging))

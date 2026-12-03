# Tasks: organisations-count-pills

- [x] 1.1 Test: count columns purple + zeroAs text, board widths (`tests/vitest/organisationsCountPills.spec.js`, red on development).
- [x] 1.2 Config.
- [x] 1.3 Live: DqOrganisations on :8080 with nextcloud-vue fix/aggregate-zero-as-text. (live 28 Nov 2026, help-launchpad-2: NC 34.0.6 + MariaDB + Redis, OpenRegister main, dossiq development 0.4.72 with nextcloud-vue 2.235.2, Zuiddrecht set: on DqOrganisations Buurtvereniging Oost's Lopende zaken is a purple pill "1" (cn-status-badge--purple), the other rows read the muted text "Geen" (cn-table-cell__zero); KvK-nummer (139px) and Rechtsvorm (161px) read in full. The Open tickets column needs pipelinq, not installed on this sandbox; it uses the same count config)

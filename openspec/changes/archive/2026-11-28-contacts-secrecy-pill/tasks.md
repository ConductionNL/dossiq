# Tasks: contacts-secrecy-pill

- [x] 1.1 Test: the BSN column declares the pill (`tests/vitest/contactsSecrecyPill.spec.js`, red before).
- [x] 1.2 Config.
- [x] 1.3 Live: a protected resident shows "Geheimhouding" beside the BSN on :8080. (live 28 Nov 2026, help-launchpad-2: NC 34.0.6 + MariaDB + Redis, OpenRegister main, dossiq development 0.4.72 with nextcloud-vue 2.235.2, Zuiddrecht set: on DqContacten (view Met geheimhouding) Jan de Cuykelaer's BSN cell read '*****0792...' with the pill cut off entirely in the 211px column; with the cell wrapping (cn-cell--wrap, this PR) it reads '*****0792' with 'Geheimhouding' in full under it, inside the column, row height unchanged (83px, the name column already takes two lines))
  - 25 Nov 2026 live: the pill renders for Jan de Cuykelaer (`cn-cell-pill` "Geheimhouding" / "Data protection"), but the BSN column's 211px (from `contacts-list-columns-as-drawn`) clips it: the cell needs 228px in Dutch, 225px in English. Tick once that column fits the pill.

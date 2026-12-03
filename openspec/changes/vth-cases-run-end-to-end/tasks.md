# Tasks: vth-cases-run-end-to-end

## 1. Package admin tab (generic)

- [x] 1.1 Package manifest key `adminTab` (`title`, `lists`: any of `caseTypes`, `flows`, `feeRules`, `templates`, `connections`, `checklists`) documented next to the installer that reads `package.json`; `tests/Unit/Service/Package*Test.php` covers parsing.
- [x] 1.2 An endpoint (or initial state from `lib/Settings/AdminSettings.php`) that lists installed packages with an `adminTab` and the ids of what each installed, read from the package ledger.
- [x] 1.3 `src/views/settings/AdminRoot.vue`: one tab per package from 1.2, each list row opening the existing generic editor (case type, flow, fee rule, template, connection, checklist).
- [x] 1.4 `lib/Settings/packages/vth/package.json`: `adminTab` with title "VTH" and all six lists; bump the version.

## 2. DSO actions on the case

- [x] 2.1 `src/dialogs/DsoForwardDialog.vue` and `src/dialogs/DsoCollaborationDialog.vue` calling `POST /api/dso/cases/{caseId}/doorsturen` and `/samenwerking`.
- [x] 2.2 `src/manifest.json` CaseDetail `headerActions` `dso-forward` and `dso-collaborate`, `visibleWhen` the case's source is DSO.

## 3. Inspection on the case

- [x] 3.1 Case type property `inspectionChecklist` (template id); the VTH package sets it on the supervision case types.
- [x] 3.2 CaseDetail places the inspection checklist widget with `visibleWhen: "@context.caseType.inspectionChecklist"` (the run is the inspection task of `inspection-checklists-onto-task`).

## 4. Tests and checks

- [x] 4.1 `tests/e2e/package-admin-tab.spec.ts`: both scenarios of REQ-VAS-PKG-01.
  - Written, runs in nightly (`tests/e2e/package-admin-tab.spec.ts`, #6685); not run here, the live pass owns it.
- [x] 4.2 Newman: forward and collaborate calls against the DSO mock in `tests/integration/packages/dso-intake.postman_collection.json`.
  - Six requests added (29 Nov 2026), run live with Newman on a sandbox (NC 34.0.6, MariaDB, OpenRegister main): 13/13 assertions green for the DSO acts; the three read-backs before them need integriq and the dso-intake package, which `packages.yml` installs. dossiq makes no outbound DSO call for these acts (the forward is an event for its listeners, the collaboration a stored `samenwerkverzoek`), so no mock is involved. The run found two reds, fixed here: every collaboration answered 500 (`initiatorCompetentAuthority` is required and was never set; now the case's `competentAuthority`, else the handler's organisation, else 422), and neither act reached the case history (both now an internal `bericht` entry on the DSO channel).
- [ ] 4.3 Live pass against DqVthSettings, DqCaseTypes and DqInspection.
  - Live pass 29 Nov 2026 (sandbox NC 34.0.6, PostgreSQL 16, OpenRegister main 232b9774, dossiq development 064c3a91, VTH package 1.4.1, demo seed). `tests/e2e/package-admin-tab.spec.ts` 2/2 passed live (English, as CI runs it). Fixed here: the CaseDetail inspection checklist (3.2) was declared but placed in no layout entry, so no supervision case showed it (now placed, hidden on other case types, guarded by `tests/vitest/manifestWidgetsArePlaced.spec.js`); four shipped case types filed under English domains (Permits, Grants, Complaints, Information requests) beside the Dutch ones, splitting the DqCaseTypes folders.
  - Still red against the boards, so not ticked: DqVthSettings draws no package-list block (the six "Geïnstalleerd door VTH" cards of 1.3 sit above the drawn sections and repeat Legesregels and Inspectiechecklists; the board needs amending for REQ-VAS-PKG-01, or the lists fold into the drawn sections), and the drawn band "Workflows, voorbeeldweergave en DSO-toewijzing" (workflow version and state with Deactiveren/Bekijken/JSON downloaden, the checklist phone preview, the DSO field mapping) is not built; the DSO and fee sections show the drawn empty states (integriq and shillinq not installed). DqCaseTypes: the row subline lacks "N lopende zaken" and long names are cut with an ellipsis where the board wraps them. DqInspection: the offline phone screens belong to `inspection-checklists-onto-task`; the case panel now renders its empty state, a run with answers was not exercised.
  - Live pass 30 Nov 2026 (sandbox NC 34.0.6, PostgreSQL 16, php -S with APCu, OpenRegister main 12774b4c, dossiq development 9dff4a2e, menu_structure simple, nl): `package-admin-tab.spec.ts` 2/2, with `tender-case.spec.ts` 4/4 and `tenant-quota.spec.ts` 3/4 + 1 skipped (shillinq not installed) in the same run. DqCaseTypes compdiff: the Case type column was 198px under the board look's fixed table (title 18%, the rest spread over the sized columns), so names and sublines were cut ("Omgevingsvergunning bouwactivi...", "Meegeleverd · Omgevi..."); the simple profile now gives it the board's 439px and lets it and Domain wrap (Domain 149px, "Klachten en / meldingen" as drawn). Still different: the column renders 361px, not 439px, because nextcloud-vue caps a header cell at `--cn-table-cell-max-width` while only the body cell takes the declared width as its max (library); the subline's "N lopende zaken" is not built (needs an open-case count per case type); fonts (sandbox, no Fira Sans).
  - 3 Dec 2026 (helper-dossiq-2): the DqCaseTypes subline's "N lopende zaken" is built. The case type column's line reads `{@self.owner} · {subject} · {own.openCases}`, the open cases counted over the visible rows in one request (nextcloud-vue#2703: a `secondaryRefs` alias with `self: true` counts what points at the row; one template over references keeps `secondaryLabels`; a label may hold `{n}`), labelled "1 lopende zaak" / "{n} lopende zaken". Live (NC 34 + PostgreSQL 16, php -S, OpenRegister main, dossiq development + this branch built on nextcloud-vue main ba851179, simple profile, nl): "Meegeleverd · Omgevingsvergunning · 3 lopende zaken", "Meegeleverd · Aanvraag tot subsidieverstrekking · 1 lopende zaak", "Meegeleverd · Jeugdhulp · 0 lopende zaken"; one count request per load.
- [ ] 4.4 `openspec/parity/capabilities.json` row 11.56: built when 1 to 3 are live.

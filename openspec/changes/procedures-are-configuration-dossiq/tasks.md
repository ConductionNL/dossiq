# Tasks: procedures-are-configuration-dossiq

Lane order, waits and file coordination: hydra `openspec/changes/procedures-are-configuration/tasks.md`.

- [x] **T01** Inventory (`inventory.md`)
- [x] **T02** R1 package installer reads `lib/Settings/packages/`; bezwaar, VTH, besluitvorming, subsidie and DSO seeds become packages; 24 seeder classes deleted
  - Measured 5 Dec 2026 against `development` at c2ce7dc4: `Repair/InstallShippedPackages` installs every package under
    `lib/Settings/packages/` (`Service/CaseDefinition/PackageDirectory`, `occ dossiq:package:install` for one), and the
    packages `bezwaar-beroep`, `vth`, `besluitvorming`, `subsidie` and `dso-intake` are there with 18 others. 22 of the
    24 classes inventory.md lists under `seed` are gone.
  - The two left are not seeders: `Repair/MigrateGrantSchemeToCaseType` moves existing `subsidieRegeling` rows onto case
    types and `Repair/RealignLhsActorTypeVocabulary` repairs rows an earlier rename broke. Both act on data an older
    instance already holds, which no package can carry. DECISION (dossiq-2, 5 Dec 2026): they stay as upgrade
    migrations and retire with the next release that stops supporting upgrades from before them.
- [x] **T03** Package install CI job: install every package on a clean instance, read rows back through the API
  - `tests/packages/read-back.py` (5 Dec 2026). It runs `occ dossiq:package:install --all`, checks GET `/api/packages`
    says each installed version is the shipped one, and reads every shipped row with an id back through
    OpenRegister's GET `/api/objects/dossiq/{schema}/{id}` (example rows only with `--examples`, since they are
    written only on an instance that opted into example data). A job rather than a workflow: lanes run no GitHub CI
    (Ruben, 2 Dec 2026), so it runs on a live instance.
  - Run 5 Dec 2026 on a fresh NC 34 + PostgreSQL 16, OpenRegister main 723bae8f, integriq development 1be5825: exit 0,
    23 of 23 packages OK, 1189 rows read back. Without integriq, `dso-intake` is refused with "needs integriq's schema
    'dso_verzoek', and integriq is not installed" and the script reports SKIP, as designed.
  - One row reads as adopted, not missing: `wmo-melding`'s case type. `register.d/30-beschikking.json` ships a case type
    with the same identifier, the import writes it first, and the installer adopts it and points the package's status
    types at it (8 status types on the adopted id). Working as built; the duplicate case type row in that fragment is
    for T02-style cleanup when 30-beschikking becomes a package.
- [ ] **T04** R2 StUF, DigiD, eHerkenning and external ZGW and ZTC clients out to integriq
- [ ] **T05** R2 BRP, KvK and BAG through integriq property sources; LibreSign to filinq
- [ ] **T06** R3 LHS onto OpenRegister DMN; dwangsom and notice of default onto C16; inspection checklist onto C18
- [ ] **T07** R4 subsidie package
- [ ] **T08** R5 decision document, frozen record, numbered series, reference guard
- [ ] **T09** R6 one term capability and notice templates
- [ ] **T10** R7 bezwaar and beroep package on C11 to C14 and C24
- [ ] **T11** R8 woo-verzoek package on C06 to C10, C22, C23
- [ ] **T12** R9 mandate registry in decidiq
  - Carries admin-dead-settings-cards-removed 4 (mandate half, moved 4 Dec 2026): the stored keys
    `mandaat_decidesk_connection`, `mandaat_default_extension_days` and `mandaat_auto_finalize_approved` have no
    reader in dossiq; they get one in decidiq's registry or are retired with it (stored values kept until then).
- [ ] **T13** R11 renames: `Zaakdossier` to case documents, `Deelzaak` to sub-case
  - PHP half of `Deelzaak`: `Service\SubCase`, `SubCaseService`, `SubCaseServiceInterface`, `SubCaseController` (the `/api/deelzaken` paths stay, they are the published API). Frontend half: `SubCaseCreateModal`, `useSubCaseStore` (store id `subCase`), `subCaseApi.js`, `subCaseHelpers.js`. Left: the schema.
  - Fragment filenames (5 Dec 2026): `register.d/45-deelzaak-seed.json` is now `45-sub-case-demo.json` and
    `70-document-zaakdossier.json` is `70-documents-of-the-case.json` (both keep their merge position), and
    `DocumentZaakdossierSchemaTest` is `DocumentsOfTheCaseSchemaTest`. Every citation of the old paths moved with
    them, including the schema version digests and the parity evidence. Left: schema slugs (`informatieobject`,
    `zaakinformatieobject`) are the ZGW DRC standard's own names and stay with the standards adapter, and the spec
    capability `document-zaakdossier` keeps its name until it is archived under a new one.
  - PHP half of `Zaakdossier`: `Service\CaseDocuments`, `CaseDocumentsService`, `CaseDocumentsServiceInterface`, `CaseDocumentsController`, `CaseDocumentsDownloadController` (the `/api/cases/{caseId}/dossier` and `/api/informatieobjecten` paths are unchanged).
- [x] **T14** gate-119 baseline `.hydra/procedure-names.json`, then shrink it with every lane
  - The baseline is `.procedure-code-baseline.json` at the repo root (AGENTS.md, decision 182; the
    quality-gates spec names it as gate-119's input), not `.hydra/procedure-names.json`. It shrank with every
    slice: 103 (#7664) -> 88 (#7668) -> 80 (#7670) -> 67 (#7671) -> 62 (#7672) -> 61 (#8247), measured from its
    git history on 5 Dec 2026. Shrinking it further is part of each R-task above, not a task of its own.

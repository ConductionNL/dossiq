# Tasks

- [x] 1. `CaseTypeReader::statusPublicLabels()`: the statusType's public label per language; the name only when it declares none
- [x] 2. `ApplicantTermNote::noteIn()`: the term sentence in Dutch or English; `fieldsFor()` reads it in Dutch as before
- [x] 3. `ApplicantTermNoteListener` writes `portalTranslations` on every case save, only when it changed
- [x] 4. Case schema `portalTranslations` (register.d/86-case-portal-translations.json); `CITIZEN_CASE_FIELDS` names it; manifest golden updated
- [x] 5. PHPUnit: English note, the label rule, the listener's write and no-rewrite
- [x] 6. Live: NC 34 + PG16, voorbeeldzaken set, MijnOverheid (voorbeeld) in English shows "In progress" (see the pull request)

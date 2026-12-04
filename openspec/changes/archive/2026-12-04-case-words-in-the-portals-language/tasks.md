# Tasks

- [x] 1. `CaseTypeReader::statusPublicLabels()`: the statusType's public label per language; the name only when it declares none
- [x] 2. `ApplicantTermNote::noteIn()`: the term sentence in Dutch or English; `fieldsFor()` reads it in Dutch as before
- [x] 3. `ApplicantTermNoteListener` writes `portalTranslations` on every case save, only when it changed
- [x] 4. Case schema `portalTranslations` (register.d/86-case-portal-translations.json); `CITIZEN_CASE_FIELDS` names it; manifest golden updated
- [x] 5. `caseSteps` reads the public labels and descriptions in the contribution call's language (`PortalCaseSteps` asks `IFactory::findLanguage`), folded on the Dutch label
- [x] 6. PHPUnit: English note, the label rule, the listener's write and no-rewrite
- [x] 7. Live: NC 34 + PG16, OpenRegister main, voorbeeldzaken set, MijnOverheid (voorbeeld) as Esther in English: badge and Status "In progress", steps in English, term note "We extended the term by two weeks. The reason: …"; Dutch page unchanged

# Tasks: search-result-declared

- [x] 1.1 Declare `x-openregister-search-result` on case, caseType, decision, kvkCompany and brpPerson in `register.d/99-search-result.json`, each at a re-import version; record their digests.
- [x] 1.2 `tests/Unit/Settings/SearchResultDeclarationTest.php`: the merged declarations, each named property a text or date property of its schema (what OpenRegister's `SearchResultDeclaration::faults` checks on save), no citizen service number, the case subline left to its card, every declaring schema claimed by a deep link.
- [x] 1.3 Hand back to OpenRegister: or-12 may count platform-search-provider 3.1 as answered by dossiq.

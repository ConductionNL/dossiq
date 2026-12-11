# Tasks: search-result-records

- [x] 1.1 Declare `x-openregister-search-result` on decision, kvkCompany and brpPerson in `register.d/99-search-result-records.json`, each at a re-import version; record their digests.
- [x] 1.2 `tests/Unit/Settings/SearchResultRecordsDeclarationTest.php`: the merged declarations, each named property a text or date property of its schema (what OpenRegister's `SearchResultDeclaration::faults` checks on save), no citizen service number, every declaring schema claimed by a deep link.

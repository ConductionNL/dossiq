# Tasks: starting-documents-follow-the-house-style

- [x] 1 `HouseStyleSource`: the switch and theming's name, primary colour and PNG logo.
- [x] 2 `StartingDocumentStyler`: texts, colour roles, logo refit, no stale thumbnail (`StartingDocumentStylerTest`).
- [x] 3 `StartingDocuments::file` styles the copy when switched on and declared (`StartingDocumentsTest`).
- [x] 4 Schema `documentType.startingFileStyle` (register.d, documentType 1.4.0).
- [x] 5 besluitvorming Collegeadvies declares its name, demo note, palette and logo part.
- [x] 6 workspace-demo: the style step switches it on for a style that is another organisation's.
  - workspace-demo#121 (merged on main, 242352e): `demo`'s style step runs `occ config:app:set dossiq starting_documents_follow_house_style --value=1` on every style switch when dossiq is installed, and docs/SETUPS.md says so. Checked 5 Dec 2026 (app lane dossiq-3).

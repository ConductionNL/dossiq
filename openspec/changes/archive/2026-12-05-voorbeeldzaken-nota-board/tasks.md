# Tasks

- [x] 1. beleidsnota: fields, overview sections and overviewCards
- [x] 2. voorbeeldzaken: the Wdto nota's values
- [x] 3. Verify: ShippedPackageRules, lookup names, vitest overview specs
- [x] 4. Header buttons Terug naar opsteller, Paraaf met opmerking, Paraaf zetten (beleidsnota transitionActions per language; caseType.transitionActions translatable, 1.67.0)
- [x] 5a. The side column of board DqNota: Termijn, Gekoppeld, Taken, Verloop (beleidsnota sideCards; generic side cards
  `side-case-tasks` and `side-case-course` shown on a case type that lists them; the set gives the Wdto note the board's two
  finished tasks and its course as internal timeline entries; package 1.4.0)
- [x] 5b. Documenten in the body of board DqNota: a generic Overview card `case-documents-list` (record-list over the
  dossier listing the Files tab reads, file name, when, by whom and a note, the document type as a chip, Add document
  opening the Files tab), listed by beleidsnota after its sections (package 1.5.0); the set gives the Wdto note the
  board's other three documents with their files (Kamerbrief bijlage 1, advies toezichthouder bijlage 2,
  consultatieverslag).
- [x] 5c. Parafen in the body of board DqNota: the per-signatory route is decidiq's (ApprovalRoute, its DecisionStages
  for the case, its append-only ApprovalActions); a generic Overview card `case-approval-route` reads it through
  `GET /api/cases/{id}/approval-route` (decidiq's own `stagesFor`, the actions, the signers' display names), listed by
  beleidsnota between its sections and Documenten (package 1.6.0); the set gives the Wdto note the board's route as
  optional decidiq objects (Wouter submitted, Daan with his remark, Annemiek on turn, the DG and the minister after).

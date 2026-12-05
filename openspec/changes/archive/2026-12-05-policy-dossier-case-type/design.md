# Design

- The phases are statuses with `stepProgress`, so the case page draws the six-step bar the board
  draws. Closing statuses carry `offPath` (register.d 99-status-type-off-path), so the bar keeps six
  steps until the dossier is closed.
- The notes and Kamervragen of the dossier are related cases (`relatedCases`, aardRelatie
  `onderwerp`) set by a change, the mechanism the set already uses between the nota and its
  Kamervragen. The existing relations of the nota and the questions are unchanged.
- The package is generic: any organisation running a policy or legislative trajectory can install
  it; the Wdto data lives only in the example set.
- Workspace-demo installs the package next to kamervragen and beleidsnota, and the compdiff spec row
  DqDossier opens DOS-2026-014.
- A dossier has no statutory term, so the case type declares no processingDeadline (as re-integratietraject); the board's Planning is milestones, not a term.

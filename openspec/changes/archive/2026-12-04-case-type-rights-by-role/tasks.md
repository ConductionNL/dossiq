# Tasks: case-type-rights-by-role

- [x] 1.1 CaseTypeRightsByRole + PHPUnit (tests/Unit/Service/CaseType/CaseTypeRightsByRoleTest.php)
- [x] 1.2 CaseTypeRightsController + route rights-by-role
- [x] 1.3 Overview Rights card as a per-role table; the matrix stays on the Rights tab (vitest caseTypeRightsByRole; caseTypeOverviewCards follows)
- [x] 1.4 l10n See cases, Handle, All (cases)
- [x] 2.1 Ruben's answers on own team, phase scope and mandate limits (DECISIONS-FOR-RUBEN.md)
  - Answered and built since (4 Dec 2026 check, dossiq development e7006b0f): own team and phase scope by
    case-type-rights-enforced (Ruben, 23 Oct 2026; archived 2026-11-16): a rights row takes `$ownTeam` and
    `statuses`, and the card reads Own team / the status names / All phases. Mandate limits are read from the
    mandate register (`RoleMandateCeilings`: Up to € <amount>, Unlimited, No), requirement 'The Overview reads
    decisions from the mandate register' in openspec/specs/case-types. Pinned by
    tests/Unit/Service/CaseType/CaseTypeRightsByRoleTest.php (testHandleNamesItsStatusesAsText,
    testTheBoardsRightsCard, testTheCeilingCell, ...). Nothing of the lossy mapping is left.

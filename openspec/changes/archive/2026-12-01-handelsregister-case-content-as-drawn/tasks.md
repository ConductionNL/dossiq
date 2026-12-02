# Tasks: handelsregister-case-content-as-drawn

- [x] 1.1 Counter registrations guard on `datumIdentiteitscontrole`, no `Identiteitsbewijs` document (scripts/packages/handelsregister/inschrijving.py)
- [x] 1.2 `Afspraak gepland` and `Wacht op aanvulling` off the main path (scripts/packages/handelsregister/kvklib.py)
- [x] 1.3 Jaarrekening five steps, `Te laat gesignaleerd`, own `nextStep.stages` (scripts/packages/handelsregister/mutaties.py, lib/Service/StatusTypePalette.php)
- [x] 1.4 Regenerate the three Handelsregister packages
- [x] 1.5 Example set: HR-2026-0412 `datumInschrijving`, HR-2026-0349 history (lib/Settings/example-sets/kvk.json)
  - Test: tests/vitest/handelsregisterCaseContent.spec.js
- [x] 1.6 Example set: HR-2026-0412 and HR-2026-0349 titled as their boards' headers (lib/Settings/example-sets/kvk.json); the header card itself is the kvk set's (thematiq #2417)
  - Test: tests/vitest/handelsregisterCaseContent.spec.js

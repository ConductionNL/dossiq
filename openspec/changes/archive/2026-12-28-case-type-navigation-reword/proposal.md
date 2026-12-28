# Reword the case-type-navigation manifest requirement

## Why
REQ-CTN-001 still said the `/api/manifest` delta adds one navigation child per case type under `CasesGroup`. The code no longer does that: a pinned case type is a view of the Cases list and the menu delta is always empty ("A pinned case type is a view of the case list"). Its scenario "Case types appear as Cases children" could therefore name no passing test, and "Delta never breaks the shell" listed an anonymous user among the no-op cases although the endpoint answers 401.

## What changes
- REQ-CTN-001 is reworded: the delta's menu is always empty, pinned case types arrive as views, and an anonymous caller is refused.
- The scenario "Case types appear as Cases children" is removed; "A user pinned two case types" covers what replaced it and names its test.
- "Delta never breaks the shell" says an anonymous caller gets 401 with an empty body and names its tests.

No behaviour changes. Spec: `openspec/specs/case-type-navigation/spec.md`. Story: ConductionNL/dossiq#10684.

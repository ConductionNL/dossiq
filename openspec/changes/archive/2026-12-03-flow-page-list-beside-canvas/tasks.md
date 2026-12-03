# Tasks: flow-page-list-beside-canvas

Decision (24 Nov 2026): the List view is built in dossiq beside the canvas it mirrors
(`src/views/settings/components/WorkflowList.vue` over `src/utils/flowList.js`), not as a
nextcloud-vue list mode. The canvas, the step panel and the flow definition's shape
(`workflowTemplate.steps` with `status`/`order`) are still dossiq's own editor; no library
flow-definition widget exists to add a list mode to. Both views read and write the one
template through the workflow store, which is what the requirement asks. Moving the whole
editor into the library is its own change.

Decision (24 Nov 2026): on a status step, "Step name" is the status's own name, "Name of the
status" is its public label (what a resident reads), "Deadline in this status" is
`phaseTermDays`, and "Next status" is the target of the status's first outgoing transition
(added when it has none, retargeted when it has one, removed when cleared). Choosing a status
on the canvas opens the same panel.

### Task 1: Header row and the Canvas | List switch
- **spec_ref**: `openspec/changes/flow-page-list-beside-canvas/specs/visual-workflow-editor/spec.md#requirement-a-case-types-flow-reads-as-a-list-beside-the-canvas`
- **files**: `src/manifest.json` (CaseTypeFlow page), `l10n/en.json`, `l10n/nl.json`
- [x] Header: case type title, version pill, Check, More, Save, as board DqCaseTypeFlow (`WorkflowTab` `boardHeader`, on the flow page only; the case type page keeps its toolbar; test `tests/vitest/flowPageHeaderRow.spec.js`)
- [x] Canvas | List switch with the board's line under it (`WorkflowTab.vue`)

### Task 2: The List view
- **spec_ref**: `openspec/changes/flow-page-list-beside-canvas/specs/visual-workflow-editor/spec.md#requirement-a-case-types-flow-reads-as-a-list-beside-the-canvas`
- **files**: nextcloud-vue flow widget (list mode), `src/manifest.json`
- [x] Trigger first, then statuses and steps in order, numbered, with kind pills (a template without a trigger reads "When: Case created"; a step without a known `kind` is a Task)
- [x] Move up/down, edit and delete per row; changes write the same flow definition as the canvas (`workflowStore.moveStep`, the canvas's own step panel and delete)
- [x] Test: `tests/vitest/flowPageListBesideCanvas.spec.js` over the rows, the move, the store write and the editor in list mode (the list mode is dossiq's, see Decision)

### Task 3: The step side panel
- **spec_ref**: `openspec/changes/flow-page-list-beside-canvas/specs/visual-workflow-editor/spec.md#requirement-the-step-panel-follows-the-board-in-both-views`
- **files**: nextcloud-vue step panel, `src/manifest.json`
- [x] Fields and buttons as the board draws them, in both views (`StatusStepPanel.vue` for a status step: Step name, Name of the status, Steps in this status, Next status, Deadline in this status, Done, Delete step; a task step keeps `StepConfigPanel` and gains Done; the same panel opens from a List row and from the canvas)
- [x] Test: the panel's fields per step kind (`tests/vitest/flowPageListBesideCanvas.spec.js` StatusStepPanel and editor status step; `workflowPanelsThroughTheDom.spec.js` Done on a task step)

### Task 4: Live pass
- [x] compdiff of DqCaseTypeFlow on the demo stack, English board
  - 3 Dec 2026 (helper-dossiq-1), live (NC 34.0.6 + PostgreSQL 16, php -S, OpenRegister main 3fe7504b, dossiq development 4892dd67 + this branch, en) on the Environmental permit case type against `preview/screens/boards/DqCaseTypeFlow.html?lang=en`. Red before: the list was a table of text buttons (Edit, Add step, Delete) with grey pills at the far right, no When / Statuses and steps headings, the trigger a bold line, no "Add a status or step", the chosen view in the switch nearly unreadable (pale text on a pale fill), More a bare word, the version a pill and a "Back to the case type" link above the title. Fixed: the When heading over a trigger card (green bolt, Trigger pill, "case type <name>"); "Statuses and steps, in order" over one card per row with the number in a round badge, the kind's icon, the name with its kind pill beside it, a second line ("first status", "end status", or the step's description) and icon buttons (up, down, edit, delete; a status: add a step, edit, delete); the dashed "Add a status or step" with the board's hint (adds a status as the canvas palette does, off on a published version); the switch as a grey track with the chosen view white, with icons; More bordered with a chevron; under the title the board's line "Case types / <case type> / Flow · version N (state) · the statuses of the case type with the steps per status · export and import under More", which replaces the version pill and the back link. Still different, kept on purpose: a status row offers Add step where the board draws up/down (statuses are ordered by their own order, not moved in the list); the Version selector row stays (the board has one draft version); the step side panel is open on the board, closed until a row is edited here. Tests: `flowPageListBesideCanvas.spec.js` 22, `flowPageHeaderRow.spec.js`, `localPillsUseLibraryTag.spec.js` green; full vitest fails the same 24 tests in the same files as development.

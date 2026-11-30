# Design: case-type-picks-its-tabs

- Schema: `lib/Settings/register.d/91-case-type-tabs.json` adds `tabs` (array of strings, unique, default `[]`) and moves caseType to 1.54.0. A fragment, per ADR-037.
- Page: `src/manifest.json` CaseDetail `tabsFrom: "@context.caseType.tabs"`. The page already resolves `@context.caseType` (`visibilityContext.caseType`). nextcloud-vue keeps the listed tabs in the listed order and leaves the rest out; a list that names none of the tabs keeps them all, and edit mode shows every tab. Each listed tab still follows its own `visibleWhen`.
- Tab ids: `tabsFrom` matches a tab's `id`, else its `widgetId`. A stacked tab resolved its id to its first visible widget, so giving it that first widget id as `id` keeps `#case-decisions-panel`-style links and its read-state key as they were.
- Editor: a `data` widget opens an edit dialog limited to its `include` fields (the `case-type-list-layout` pattern), so the case page keys are edited in one place without the whole-record form.
- Labels: "Case page", "Tabs on the case page", "Header actions", "Primary action" and the field description get Dutch entries.

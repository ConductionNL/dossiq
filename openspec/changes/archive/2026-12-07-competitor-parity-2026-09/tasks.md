# Tasks: competitor-parity-2026-09

The build order of the proposal as checkboxes. A box is ticked when the
named change is archived.

- [x] 1 `terms-on-the-engine-calendar`, `counting-mode-per-term`
- [x] 2 `case-followers`
- [x] 3 `citizen-status-labels`, then `timeline-entries-default-internal`
- [x] 4 `refusals-carry-a-status`
- [x] 5 `substituted-work-reaches-my-work`
- [x] 6 `no-schema-without-a-surface`
- [x] 7 No dependency: `case-claim-action`, `case-type-version-chain`,
  `admin-inspect-entry`, `data-model-link`,
  `gemachtigde-role-on-every-case-type`, `attribute-catalogue-folders`,
  `live-updates-on-the-case-page`, `declared-prerequisites`,
  `task-defaults-to-case-handler`, `case-delete-guard`,
  `dwell-time-on-the-working-calendar`
- [x] 8 After `remove-casetask`: `task-search-fields`,
  `case-reminder-as-task`
- [x] 9 After `documents-on-the-case`: `document-correspondents`,
  `scan-verdict-on-the-row`
- [x] 10 After `email-case-matching`: `case-merge`
- [x] 11 On termijnbewaking phase 1: `pause-reason-with-chasing`,
  `dependent-term-follows-predecessor`, `planned-case-series`
  > Done (checked 3 Dec 2026): all three are archived (2026-10-07-pause-reason-with-chasing, 2026-10-10-dependent-term-follows-predecessor, 2026-10-07-planned-case-series).
- [x] 12 Openregister specs exist: `sensitive-fields-declared`,
  `field-rules-declared`, `code-lists-from-concepts`,
  `duplicate-warning-at-intake`
- [x] 13 After openregister lands them: `edit-lock-on-the-case-page`,
  `case-type-rebind`
- [x] 14 Re-run the re-read when the register's batch 7 and 9 rows land
  > Done 7 Dec 2026 (app lane dossiq-p1): both landed (gap register README, "Batches 9 and 10 merged, and batch 7 reached the ledger"). Our own column on the ten proposals they added, read against development ccecad31: Q3.22, Q13.23 and Q8.21 no -> yes and Q2.33 partial -> yes, each from its archived change (status-capacity-limit, deelzaken-inherit-the-parent-grants with openregister rbac-inherits-to-children, intake-says-when-the-term-starts, archived-cases-leave-the-lenses with openregister object-archive-state), logged in `_rerated` (cause built) with a `built` block in `openspec/parity/capabilities.json`, `reratedOn` 2026-12-07, RERATED_IDS in tests/vitest/capabilityComparison.spec.js (52/52). Unchanged: Q9.16 stays partial (built and retracted by a-saved-view-is-not-a-place), Q6.20 stays partial (integriq signs its push subscriptions since signed-outbound-webhooks, but a case-type webhook step is an integriq source call, which that change does not sign), and Q3.23, Q2.32, Q11.33 and Q1.16 already read yes.
- [x] 15 The regenerated register's five dossiq changes (2026-09-13):
  `status-capacity-limit` and `intake-says-when-the-term-starts` have no
  dependency; `archived-cases-leave-the-lenses` and
  `deelzaken-inherit-the-parent-grants` wait on openregister;
  `cases-views-are-places` waits on nextcloud-vue
  > Done (checked 3 Dec 2026): all five are archived (status-capacity-limit, archived-cases-leave-the-lenses and deelzaken-inherit-the-parent-grants on 2026-10-07, cases-views-are-places 2026-09-23, intake-says-when-the-term-starts 2026-11-24).
- [x] 16 `one-date-write-path` (batch 11 row 8.22): no dependency, the
  structural test first
- [x] 17 `every-term-on-the-engine-calendar` (batch 12 row 8.23): the
  audit first, which depends on nothing; the three fixes wait on
  `terms-on-the-engine-calendar` for the roll rule
- [x] 18 Discovery wave 1, the nine changes opened 2026-09-14:
  `casetype-field-vocabulary` (CT-1, no dependency, the cheapest rows in
  the study); `inbound-mail-filters` (cluster 25, D12 as answered for
  Nextcloud Mail); `ontvangstbevestiging` (cluster 32, Awb 4:3a, after
  the mail gateway); `case-priority-impact-urgency` (D14);
  `case-page-and-list-as-a-place` (cluster 58, waits on nextcloud-vue);
  `case-recycle-window`, `bulk-actions-report-progress` and
  `unread-state-on-the-case` (wait on openregister, wave 1);
  `case-grants-name-their-source` (openregister's halves already open)
  > Done (checked 3 Dec 2026): all nine are archived, the last two being inbound-mail-filters (2026-11-24) and case-page-and-list-as-a-place (2026-11-28).
- [x] 19 Record the openregister slug in each of the four proposals that
  wait on one, as that lane opens it
  > Done (checked 3 Dec 2026): the four proposals are archived with their changes; nothing waits on an openregister slug any more.
- [x] 20 Follow the property source key integriq asked openregister for,
  `x-openregister-property-source`, in `casetype-field-vocabulary`; if
  openregister picks another name, follow it rather than the reverse
  > Done: casetype-field-vocabulary (archived 2026-10-07) forwards `x-openregister-property-source`, the name openregister kept (its task 2.2; the key is in lib/Settings/dossiq_register.json).
- [x] 21 Ask the corpus lane for the missing priority row, in D14's own
  words, and rate every driven column for it
  > Done (checked 7 Dec 2026, app lane dossiq-p1): the corpus carries it as row 2.34, "Priority levels administered per case type, derived from impact and urgency" (market-intelligence `procest/_round4/tools/corpus-rows.json`, source dossiq#2314), and every column is read with evidence (opencase, gzac, zaaksysteem, zac and openzaak all `no`; ours `yes` since 3 Dec, item 24). DECISION (lane): the row keeps the corpus's wording; the ordering and the raise D14 also names are requirements of the archived change, not separate rows.
- [x] 22 Carry the two rating corrections above back to the discovery
  lanes: C-intake-23 and C-search-6
  > Done 7 Dec 2026 (app lane dossiq-p1): a correction note under each originating lane file, `procest/_round4/discovery/freescout.md` (D-freescout-22) and `gitlab.md` (D-gitlab-3), market-intelligence#209. Both rows have since been built (ontvangstbevestiging, case-priority-impact-urgency).
- [x] 23 The pending proposals of 2026-09-14, thirty rows: ten changes,
  none of which blocks another. `aanvullingsverzoek-as-a-record` waits on
  `pause-reason-with-chasing`; `term-configuration-beyond-the-case-type`
  waits on `termijnbewaking-op-engine-timers`;
  `what-a-status-declares`, `what-a-transition-declares`,
  `task-dependencies-and-the-next-planned-action`,
  `routing-by-weight-position-and-area`,
  `custody-and-handover-of-a-case`,
  `markers-and-assessments-on-the-case`,
  `splitting-a-case-and-its-incidents` and
  `the-social-domain-plan-and-its-grounds` have no dossiq dependency and
  each names the openregister slug it consumes
  > Done (checked 3 Dec 2026): all ten changes are archived (aanvullingsverzoek-as-a-record, term-configuration-beyond-the-case-type, what-a-status-declares, what-a-transition-declares, markers-and-assessments-on-the-case, splitting-a-case-and-its-incidents, the-social-domain-plan-and-its-grounds on 2026-10-07; routing-by-weight-position-and-area and custody-and-handover-of-a-case on 2026-10-10; task-dependencies-and-the-next-planned-action on 2026-11-20).
- [x] 24 Rows 2.34, 7.8 and Q8.23 are carried by `case-priority-impact-urgency`,
  `frozen-beschikking-and-numbered-successor` and
  `every-term-on-the-engine-calendar`. Re-rate them from those changes
  when each is archived, not from a fresh reading of the tree
  > Done 3 Dec 2026: all three changes are archived (2026-10-10-case-priority-impact-urgency, 2026-10-10-frozen-beschikking-and-numbered-successor, 2026-10-07-every-term-on-the-engine-calendar, every task ticked). Our own column on the three proposals re-rated from them in `openspec/parity/capabilities.json`: 2.34 no -> yes, 7.8 partial -> yes, Q8.23 partial -> yes, each logged in `_rerated` (cause built) with the reason, 7.8 and Q8.23 given a `built` block; `reratedOn` 2026-12-03; tests/vitest/capabilityComparison.spec.js RERATED_IDS carries them (63/63).
- [x] 25 `one-timeline-on-the-case` (row 6.4), the consumer of
  openregister `timeline-entries-are-records` (#3762, merged 2026-09-15).
  No dossiq dependency. Rows 6.2 and 6.15 read the same entries:
  `timeline-entries-default-internal` owns the visibility half, and the
  Communication tab stays the place a contact moment is logged
  > Done: the change is archived as 2026-10-10-one-timeline-on-the-case (checked 3 Dec 2026).
- [x] 26 `case-search-declares-its-fields` (rows 9.2, 9.1, 9.12), the
  consumer of openregister `search-quality-operators-and-facets` (#3768
  and #3806, both merged 2026-09-15). No dossiq dependency. The
  missing-value chip in the facet sidebar waits on
  ConductionNL/nextcloud-vue#1176 and is not built here; the change ships
  a not-set lens instead, which needs no facet payload
  > Done: the change is archived as 2026-11-28-case-search-declares-its-fields (checked 3 Dec 2026).
- [x] 27 Row 12.3, dossiq's half of integriq `objecten-api-facade` (handed
  over 30 Nov 2026 by integriq; the facade is built, verified live and
  archived there): declare the `caseObject` types as objecttypes in
  `lib/Settings/objecttypes.json` (a list under `objecttypes`, each entry
  with `uuid`, `name`, `register`, `schema` and `versions`; integriq reads
  the file of every enabled app on each request, see integriq
  `docs/features/objecten-api.md`). The proposal also says to delete the
  controller answering today: on development (30 Nov 2026) dossiq has no
  Objecten or Objecttypen API route, so there is nothing to delete; the ZRC
  `zaakobjecten` routes (ZrcController) are the Zaken API and stay. Which
  types to declare is the open part: `caseObject` is the case-to-object link
  (ZaakObject), so the objecttypes are the kinds of object it points at
  > Done 4 Dec 2026: `lib/Settings/objecttypes.json` declares `permit`
  > (Vergunning, uuid 4a574bbd-521d-5c9c-92db-d19b52f3cfff, register `dossiq`,
  > no pinned versions): the object of a decided case another supplier reads,
  > enforcement by plate and address, integriq's own example of an Objecten
  > object. DECISION (lane): `caseObject` itself is not declared, it is the
  > link the Zaken API serves as zaakobjecten; the other kinds it points at
  > (pand, adres, perceel) are BAG/BRK records dossiq does not hold. More types
  > follow by adding an entry. Live NC 34.0.6 + PostgreSQL 16, OpenRegister
  > main 246a8e23, integriq development: the reader returns the entry as
  > declared by dossiq, /api/v2/objecttypes lists it, the version read serves
  > the permit schema's jsonSchema. Test: tests/vitest/objecttypesDeclared.spec.js.
  > 7 Dec 2026 (after integriq#4421, which serves the declared
  > `dataClassification` and `namePlural` instead of a constant `open`): the
  > permit declares `dataClassification` `confidential` and `namePlural`
  > `Vergunningen`. DECISION (lane): `confidential`, not `open` or `intern`,
  > because a permit carries a plate, an address and the holder
  > (`portalSubject`), which are personal data; access stays per objecten
  > token as before. Same test file.
- [x] 15 Consumer halves of what buildiq serves (handed over 25 Nov 2026 by the
  buildiq lane; leaf ids and example answers in `buildiq-consumer-halves.md`).
  Each stays optional: with buildiq absent or answering nothing, dossiq keeps
  its manifest shape.
  - Done 5 Dec 2026: 15.1 to 15.7 are ticked, 15.4 the last of them (#8312).
  - [x] 15.1 Case page: ask `buildiq-page-layout` for the case being opened,
    as the signed-in handler with no audience filter (the desk channel); merge
    the one answered layout over the manifest config, render the manifest
    unchanged when `items` is empty (buildiq `case-page-layout-per-case-type`,
    `screen-overrides-as-a-patch-with-fall-through` 5.1).
    > Done 2 Dec 2026: `applyServedLayout` in `src/services/servedPageLayout.js`,
    > read by `ServedLayoutDetailPage.js`, lays the one served layout over the
    > CaseDetail config as a patch with fall-through: the task panel (15.2),
    > then the served `tabs` first in the served order under the served labels
    > (matched on a tab's id, widget id or label) with every tab it does not name
    > after them in the manifest's order, then the served `header.fields` first
    > (a key the manifest already shows keeps its entry, the subtitle key is not
    > repeated) with the manifest's own after. A tab or key dossiq lacks is left
    > out; no layout, `items: []` or a failed read renders the manifest as is.
    > Tests: tests/vitest/servedPageLayout.spec.js (applyServedTabs,
    > applyServedHeader, applyServedLayout and the page wrapper), mutation-checked.
  - [x] 15.1b Served `widgets[]` (`{id, component, tab}`) are not placed: they
    name a buildiq component (for example `CnMapWidget`) that dossiq's page has
    no registry entry for. Place one once buildiq and dossiq agree on how a
    served component is resolved.
    > Done 4 Dec 2026 (helper-dossiq-3). DECISION (lane, Ruben asleep): a served
    > component resolves through the case page's widget kinds (REQ-CRS-46,
    > `src/services/servedWidgetKinds.js`), the vocabulary buildiq's `widgets`
    > tabs already use: `Cn<Kind>Widget` is kind `<kind>` (`servedComponentKind`,
    > so `CnMapWidget` is the case's location map), else the entry's `id` is read
    > as a kind or a case page widget id. `applyServedWidgets`
    > (`src/services/servedPageLayout.js`, run by `applyServedLayout` before the
    > served tabs, so `tab` is matched on the manifest's tabs as the task panel's
    > are) adds each one as the last section of the tab it names, in the served
    > order, carrying `config` over the kind's template. Left out, as an unknown
    > tab is: a component and id that resolve to nothing, a tab the page lacks,
    > and a tab whose body is not a `sections` widget. Tests:
    > tests/vitest/servedPageLayout.spec.js (applyServedWidgets),
    > tests/vitest/caseTypePageWidgetKinds.spec.js (servedComponentKind, and
    > buildiq's example answer on the real CaseDetail: `permit-map` lands on
    > Overview as `case-location-map`), mutation-checked. Not run live (no
    > buildiq in the sandbox).
  - [x] 15.2 Task panel: place the case's task list where the answered
    `taskList.panel.placement` says (`side`, `tab` beside the named `tabs`, or
    `none`), collapsed when `collapsed` is true (buildiq
    `pages-task-panel-beside-case-tabs`, REQ-BQTP-003).
    > Partly done 29 Nov 2026: the case page asks the leaf on the case
    > (`src/services/servedPageLayout.js`, read by the `detail` page type
    > `src/components/case/ServedLayoutDetailPage.js` where a page declares
    > `config.servedLayout`, as CaseDetail now does) and moves the task list:
    > `none` shows none, `tab` a tab of its own after the last named tab, `side`
    > a side-column card shown beside the named tabs (matched on a tab's id,
    > widget id or label). Without buildiq or an answer the manifest stands.
    > Test: tests/vitest/servedPageLayout.spec.js. Left: `collapsed`. The card
    > carries `collapsible` and `collapsed`, but nextcloud-vue folds only
    > dashboard cards; CnDetailPage's side column renders the card open until
    > its widget host reads those two keys.
    > 1 Dec 2026: the library half is nextcloud-vue#2612 (`detail-card-folds`:
    > a card whose widget says `collapsible` folds, `collapsed` draws it folded
    > first). Left: raise nextcloud-vue to the release that carries it.
    > Done 2 Dec 2026: development runs nextcloud-vue 2.288.0, which carries #2612.
    > `tests/vitest/servedTaskPanelFolds.spec.js` mounts the library's real
    > CnDetailPage through `servedLayoutDetailPage` on the manifest's CaseDetail,
    > with the buildiq-page-layout leaf answering `side` + `collapsed`: the task
    > list is drawn in the side column on CnWidgetWrapper's chrome folded to its
    > header (content hidden, the button says "Expand Tasks"), and its button opens
    > it; served not collapsed, it is drawn open with no collapse button.
    > Mutation-checked: without dossiq's `collapsed` marking the first test is red.
  - [x] 15.3 Task list and upload dialog may read the same leaf answer
    (`taskList`, `uploadFields`) and keep their manifest shape when nothing
    answers (buildiq `case-page-layout-per-case-type` 8.5).
    > Done 1 Dec 2026: the task list reads `taskList` (15.2); the upload dialog
    > (`src/modals/DocumentMetadataDialog.vue`, upload mode only) asks the leaf on the
    > case through `fetchCaseUploadFields` (`src/services/servedPageLayout.js`
    > `uploadFieldsOf`) and applies buildiq's `uploadFields[]`
    > `{field, label, order, visibility, default}` (REQ-OBPL-009): a served label names
    > the control, `readOnly` shows the default and locks it, `hidden` draws no control
    > and still saves the default, an editable default fills only an empty control, and
    > the served fields come first in the served order, the rest after in dossiq's
    > order. The controls are rendered from that list, so the DOM and the focus order
    > follow what is drawn (WCAG 2.4.3). A default naming no option dossiq offers is
    > left out; a locked or hidden field without a default stays editable. Without
    > buildiq or an answer the dialog is as before. Tests:
    > tests/vitest/documentUploadFields.spec.js, tests/vitest/servedPageLayout.spec.js.
  - [x] 15.4 Create form: `friendly-case-create-form` asks
    `buildiq-registration-form` on the case type with `audience` and `channel`,
    renders `items[0]` (fields in the served order, grouped by `sections`) and
    offers `drafts`; hidden presets arrive only in `presets[]` and are written
    on save, never shown (buildiq `registration-form-builder` 4.4).
    > Partly done 25 Nov 2026 (with 15.5): the hidden presets are written on save,
    > filling only fields the handler left empty. Left: render `items[0]`'s fields
    > in the served order grouped by `sections`, and offer `drafts`; the create
    > dialog is nextcloud-vue's CnAdvancedFormDialog, so that needs a library prop
    > that takes a served field list first.
    > 2 Dec 2026: the served order and sections are drawn. The create dialog is
    > CnFormDialog (CnActionButtons' plain form); nextcloud-vue#2683 gives it
    > `layoutFrom` (`served-form-layout`), and every `new-case` action names
    > `layoutFrom: {key: caseType, handler: caseTypeServedLayout}`: when the handler
    > picks a case type, `servedFormLayout` (src/services/servedRegistrationForm.js)
    > turns `items[0].fields` into per-field overrides, the served fields first in the
    > served order under their section labels, the rest after in the manifest order.
    > Inert until dossiq's nextcloud-vue carries #2683 (the vendored schema
    > tests/schemas/app-manifest-v2.schema.json is 2.217.0, so check:manifest reads
    > `layoutFrom` as the library's lag). Tests: tests/vitest/servedRegistrationForm.spec.js,
    > tests/vitest/validateManifestLag.spec.js. Left: offer `drafts` (the leaf answers
    > only `{form, id, updated}`; resuming one needs buildiq's draft read and
    > CnFormDialog's draft support), and the nextcloud-vue bump. Not run live (no
    > buildiq in the sandbox).
    > 3 Dec 2026: the nextcloud-vue half is in: development runs 2.311.0, which carries #2683
    > (`layoutFrom` is in CnFormDialog and in the vendored manifest schema), so the served order and
    > sections are live wherever buildiq answers. Left: `drafts` only.
    > 2 Dec 2026: nextcloud-vue bumped to 2.292.0 (carries #2683, `layoutFrom`),
    > and the desk now asks `audience=internal`, the value buildiq's forms carry
    > (REQ-OBRF-006); `employee` matched no form. Live (NC 34 + PostgreSQL 16,
    > buildiq development aa2e1e0) the form is still not served: OpenRegister's
    > integration route needs an existing host object, so dossiq asks on the case
    > type (`dossiq/caseType/<id>`), and buildiq's leaf keeps only forms whose
    > `register`/`schema` equal the host's, so a form targeting `dossiq/case` is
    > dropped (buildiq's own contract test asks `dossiq/Zaak/<type value>`, a host
    > the route 404s). Waits on buildiq matching a form on `typeValue` when the
    > host is the type object (BLOCKED line in the coordinator queue).
    > 5 Dec 2026: unblocked. buildiq#2088 matches a form on `register` and `typeValue` when
    > the leaf is asked on the case type object. Drafts: buildiq answers the caller's own
    > drafts beside the form (`{registrationFormId, values, step, updatedAt}`); nextcloud-vue
    > `draftFrom` (schema 2.228.0) offers one on the create form with Restore and Discard,
    > and every `new-case` action names `draftFrom: {key: caseType, handler:
    > caseTypeServedDraft}`, which offers the newest draft of the served form (the picked type
    > and nested keys left out) and shares the leaf read with the layout. Tests:
    > tests/vitest/servedRegistrationForm.spec.js.
    > Two more gaps found live and fixed: buildiq serves a field and a section by `name`
    > and a preset as `{field, value}` (dossiq read `key`/`id`/`preset.key`, so the layout
    > and the hidden presets never applied), and OpenRegister's route dropped `drafts`
    > until buildiq declared it (buildiq#2093). `draftFrom` is on the `new-case` actions of
    > both manifest.json and menu-layout.simple.json.
    > Live 5 Dec 2026 (NC 34 + PostgreSQL 16, OpenRegister main, buildiq development with
    > #2093, dossiq this branch with nextcloud-vue development carrying #2873): a published
    > form for Omgevingsvergunning and a draft saved through the leaf; New case, pick
    > Omgevingsvergunning: the form draws "Het verzoek" with title then description first,
    > offers the draft, and Restore fills the title "Dakkapel Voorbeeldstraat 12".
  - [x] 15.5 Write `case.intakeChannel` from the served form's `channel` when a
    case is created from it (buildiq `forms-per-case-type` 8.4).
    > Done 25 Nov 2026: `src/services/servedRegistrationForm.js`, read in the
    > `new-case` create-override beside the requester; the desk asks with
    > `audience=internal` (corrected 2 Dec from `employee`, which no buildiq form
    > carries), `channel=balie` (dossiq's own desk value, since buildiq
    > checks a channel against the case's `intakeChannel` enum). The channel is
    > written only when it is in that enum and the handler left the field empty
    > or at its default `manual`. Test: tests/vitest/servedRegistrationForm.spec.js.
  - [x] 15.6 Field half of gap-register row B16: `order`, `group` and
    `placeholder` on `propertyDefinition`, in the CT-1 change (buildiq
    `competitor-parity-2026-09` 2.1).
    > Done 25 Nov 2026: the three fields on `propertyDefinition` (none required)
    > and on the attribute catalogue's form. NOT yet in the case form's
    > `x-openregister-extends-form` map: OpenRegister accepts only `hideOnCreate`
    > as a form role and refuses any other unknown role, which rejects the whole
    > case schema at import (ShippedDeclarationsOpenRegisterAcceptsTest). Map
    > `sort: order`, `group: group`, `placeholder: placeholder` once OpenRegister's
    > ExtendingFormDeclarationInterface::FORM_ROLES carries them (openregister#11163; nextcloud-vue
    > already orders by `sort`; group and placeholder need its dynamicProperties
    > to read them). Test: tests/vitest/propertyDefinitionFormLayout.spec.js.
    > Done 4 Dec 2026: OpenRegister's FORM_ROLES carries `sort`, `group` and
    > `placeholder` since openregister#11163 (main, 25 Nov), so the case form's
    > map names them: `sort: order`, `group: group`, `placeholder: placeholder`
    > in `lib/Settings/register.d/99-case-form-layout-roles.json` (case 1.76.0).
    > The vocabulary snapshot is re-read from a running OpenRegister main.
    > Tests: tests/vitest/propertyDefinitionFormLayout.spec.js,
    > ShippedDeclarationsOpenRegisterAcceptsTest.
  - [x] 15.7 With openregister: the portal flag on a property, on the field and
    not on the form (decision D16 in buildiq `competitor-parity-2026-09` 2.2).
    > Done 4 Dec 2026: OpenRegister's half is its change
    > `a-property-says-what-the-portal-may-do-with-it` (property key `portal`:
    > none, read, edit; PortalPropertyPolicy). A case type's question carries
    > `portal` (none by default) on `propertyDefinition` 1.12.0, set on the
    > attribute catalogue form (PropertyDefinitions includeFields), and the case
    > form's extends-form map hands it to the generated field (`portal: portal`,
    > case 1.77.0), in `lib/Settings/register.d/99-field-portal-level.json`.
    > Live NC 34.0.6 + PostgreSQL 16, OpenRegister main 246a8e23: both schemas
    > imported, a question saved with `read` keeps it, one without reads `none`,
    > `write` is refused 400. Test: tests/vitest/propertyDefinitionFormLayout.spec.js.

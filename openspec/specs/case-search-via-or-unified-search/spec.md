# case-search-via-or-unified-search Specification

## Purpose
Make cases findable in Nextcloud's unified search through OpenRegister. The schema opts in, a re-import is version-gated, and every hit links to a real page.

## Requirements

### Requirement: Searchable schema opt-in

A schema in the dossiq register is searchable unless it opts out.
OpenRegister's `Schema` entity declares `protected bool $searchable = true`,
so a definition that carries no `searchable` key imports as searchable and
`ObjectsProvider` includes it. Measured on the running instance 2026-09-08:
`brpPerson` and `kvkCompany` both report `searchable: true` with no flag
anywhere in `lib/Settings/register.d/25-brp-kvk.json`, and a search for a
seeded person returned that person.

The dossiq register definition therefore SHALL NOT be read as the allow-list
for unified search. It flags `case`, `objectionProceeding` and `beroep`
explicitly, which is a statement of intent and changes nothing at runtime; a
schema SHALL only be flagged `searchable: false` when it should be kept OUT of
search, and a schema SHALL NOT be flagged `true` merely to document that it is
searchable, because the flag only lands on an instance behind a schema version
bump and a re-import.

🔴 A task is not on that list any more, and that is a gap rather than a
tidy-up. `remove-casetask` deleted the `caseTask` schema, so there is no
object left to index and no `deepLinks` entry left to resolve. Engine tasks
have no unified-search provider at all today: the engine keeps its tasks in
its own table, outside the object index this opt-in feeds, and no `deepLinks`
shape addresses them. dossiq cannot close this, because the shape is
OpenRegister's to define. The route `/tasks/:id` is unchanged, so the task
page is ready the day a provider exists, and
`tests/vitest/searchableSchemas.spec.js` pins the list at three. The gap is
recorded in `openspec/changes/archive/2026-10-30-remove-casetask/tasks.md`.

What decides whether a result is USEFUL is the deep link, not the flag. See
the next requirement.

#### Scenario: Case findable in unified search

- **GIVEN** a case titled "Kapvergunning Dorpsstraat 12" exists and the user may read it
- **WHEN** the user types "Kapvergunning" in the Nextcloud unified search bar
- **THEN** the case appears as a result under the OpenRegister objects provider
- **AND** activating it navigates to `/apps/dossiq/cases/{uuid}`


#### Scenario: Non-flagged schema absent from search
@e2e exclude covered by tests/Unit/Settings/CaseSearchDeclarationsTest.php::testADecisionTypeIsNotIndexed (phpunit)

- **GIVEN** a `decisionType` config object exists
- **WHEN** a user searches for its title
- **THEN** it does not appear in unified search results (schema not flagged searchable)


#### Scenario: A schema flagged out stays out
@e2e exclude covered by tests/Unit/Settings/CaseSearchDeclarationsTest.php::testADecisionTypeIsNotIndexed and ::testAnAuditLogIsNotIndexed (phpunit)

- **GIVEN** a schema flagged `searchable: false` in the register definition
- **WHEN** a user searches for the title of one of its objects
- **THEN** it does not appear in unified search results


#### Scenario: RBAC-restricted case hidden

- **GIVEN** a confidential case the user has no OR RBAC read access to
- **WHEN** the user searches for its title
- **THEN** the case does not appear (OR provider delegates to `searchObjectsPaginated(_rbac: true)`)


### Requirement: Version-gated re-import

The change SHALL bump both the register `info.version` and the app version in `appinfo/info.xml`, because the OR register repair step only re-imports schema definitions when the version advances.

#### Scenario: Upgrade re-imports searchable flags
@e2e exclude covered in part by tests/Unit/Settings/CaseSearchDeclarationsTest.php::testTheReImportSourceCarriesAVersionAndKeepsTheCaseSchemasSearchable (phpunit): the register that the repair step re-imports carries a dotted version and keeps `case`, `objectionProceeding`, `appeal` and `aanvullingsverzoek` searchable. Spec drift: four schemas are flagged, not five (see the opt-in requirement above). The upgrade, the version gate of the repair step and the import into OpenRegister are not driven here

- **GIVEN** an instance running the previous dossiq version with the register already imported
- **WHEN** the app upgrades and the repair step runs
- **THEN** the register import re-runs (version gate passes) and the five schemas carry `searchable: true` in OR


### Requirement: Deep links resolve to real pages

Every dossiq schema that has a standalone detail page SHALL have a `deepLinks`
entry in `src/manifest.json` mapping `(dossiq, <schemaSlug>)` to that route,
and the entry's `urlTemplate` SHALL name a route the manifest carries.

This is the requirement that bites. `ObjectSearchResultFormatter` asks
`DeepLinkRegistryService::resolveUrl()` and, when no app has claimed the
`(register, schema)` pair, falls back to `openregister.objects.show` — the
JSON API endpoint. A search result with no deep link therefore looks correct
and opens a JSON document; a search result whose template names a route the
manifest does not carry looks correct and opens a 404. Neither failure is
visible in the search itself.

`brpPerson` maps to `/apps/dossiq/contacts/{uuid}` and `kvkCompany` to
`/apps/dossiq/organisations/{uuid}`, the pages `contacts-domain` added.

#### Scenario: A search hit on a person opens the contact page
@e2e tests/e2e/contacts-domain.spec.ts

- **GIVEN** a seeded `brpPerson` row
- **WHEN** the OpenRegister objects provider is searched for its display name
- **THEN** a result SHALL carry the resource url `/apps/dossiq/contacts/<id>` for that row

#### Scenario: A search hit on an organisation opens the organisation page
@e2e tests/e2e/contacts-domain.spec.ts

- **GIVEN** a seeded `kvkCompany` row
- **WHEN** the OpenRegister objects provider is searched for its trade name
- **THEN** a result SHALL carry the resource url `/apps/dossiq/organisations/<id>` for that row

#### Scenario: Every deep link names a real route
@e2e exclude a manifest declaration read; covered by tests/vitest/searchableSchemas.spec.js ('opens every deep link on a manifest route, filling only uuid or a property of its schema') (vitest)

- **GIVEN** the manifest at HEAD
- **WHEN** each `deepLinks[].urlTemplate` is compared against `pages[].route`
- **THEN** each SHALL correspond to a page route, with `{uuid}` standing where the route has `:id`


### Requirement: REQ-CSD-06 A boolean a register fragment adds declares its control

Every boolean property a register fragment adds to the case schema SHALL
declare `inputControl: boolean` and SHALL NOT declare a `matchType`, the
same as the booleans of the case schema itself.

#### Scenario: The DSO overdue flag is filterable
@e2e exclude covered by tests/Unit/Settings/CaseSearchDeclarationsTest.php::testTheDsoOverdueFlagIsFilterable (phpunit)

- GIVEN the DSO fragment adds the boolean `deadlineOverdue` to the case
- WHEN the case's search declarations are read
- THEN `deadlineOverdue` declares `inputControl: boolean` and no `matchType`

<!-- Folded 2026-10-10 from archive 2026-09-20-case-type-fields-filter-the-case-list, whose archive step folded nothing. -->

### Requirement: REQ-CTF-01 A case type says which of its fields are worth filtering on

A `propertyDefinition` SHALL carry a `filterable` boolean. A definition that
declares nothing SHALL NOT be offered as a filter.

The declaration SHALL live on the definition rather than on the Cases page,
because the same answer has to serve the list, the API and the portal, and a
page config gives each of them its own.

#### Scenario: A definition that declares nothing is not offered

- **GIVEN** a case type with three property definitions, one of which
  declares `filterable: true`
- **WHEN** a handler narrows the Cases page to that case type
- **THEN** the filter bar SHALL offer that one definition
- **AND** the other two SHALL NOT appear

@e2e tests/e2e/case-type-fields-filter-the-case-list.spec.ts

### Requirement: REQ-CTF-02 The case list filters on a case type's own fields

When the Cases page has narrowed to one case type, it SHALL offer that case
type's filterable definitions as filters, and SHALL compile each filled
field to one `_related[caseProperty][case][…]` block over openregister's
related-row query.

Two filled fields SHALL produce two numbered blocks. They SHALL NOT be
merged into one block, because one block asks for a single `caseProperty`
row that is two property definitions, and no row is that, so the handler
would get an empty list and no reason for it.

The number SHALL sit after the foreign key, as
`_related[caseProperty][case][0][…]`. `RelatedRowFilterParser` reads the
schema, then the foreign key, and only then counts numbered rows, so a
number one level higher names a foreign key called `0` and the whole query
is refused.

The blocks SHALL reach the fetch, and the route query alone does not carry
them. `CnIndexPage` builds its filters with `resolveQueryFilters()`, which
skips the whole underscore namespace because that namespace is the library's
own, so a `_related` key written only to the URL is dropped before the
request is built and the list answers the unfiltered register under an
address that says it is filtered. Nothing is refused, so nothing is said.

The control offered per definition SHALL follow the definition's own
`propertyType`: a number is a range, a date is a date range, an enumeration
backed by `enumValues` is a select, and everything else is text.

#### Scenario: Two fields narrow to the cases that satisfy both

- **GIVEN** a case type with filterable definitions "construction cost" and
  "district", and three cases of that type
- **AND** one case costs 150000 in Noord, one costs 90000 in Noord, and one
  costs 150000 in Zuid
- **WHEN** a handler filters on cost over 100000 and district Noord
- **THEN** only the first case SHALL be listed

@e2e tests/e2e/case-type-fields-filter-the-case-list.spec.ts

#### Scenario: Clearing the case type clears its field filters

- **GIVEN** a handler has narrowed to one case type and filled two of its
  field filters
- **WHEN** the handler clears the case type
- **THEN** the field filters SHALL be cleared with it
- **AND** the list SHALL show every case type again

@e2e tests/e2e/case-type-fields-filter-the-case-list.spec.ts

### Requirement: REQ-CTF-03 A refused field filter says which field broke

A `_related` block openregister refuses SHALL be shown to the handler under
the filter bar, naming the field, and the list SHALL NOT be rendered as
empty.

The notice SHALL be rendered by the filter bar and not by `CaseSearchRefusal`.
That component reads `_search` and its position-in-term shape, and the bar is
the one that knows which definition an id belongs to, which is what turns
"pd-7 is not a valid filter" into a sentence a handler can act on. A refused
`_search` SHALL NOT be reported as a refused field filter.

An empty list and a refused query look the same on screen, and only one of
them is an answer.

#### Scenario: A refused filter is not an empty result

- **GIVEN** a filter openregister refuses
- **WHEN** the handler applies it
- **THEN** the page SHALL show the refusal and name the field
- **AND** SHALL NOT show the empty-result state


### Requirement: REQ-CTF-04 A whole-result act carries the field filters

`readListFilters()` SHALL carry `_related` into a whole-result bulk act
alongside `_search`.

A bulk act that drops the filter acts on every case in the register while
the screen said 43, which is the surprise the selection module exists to
prevent.

#### Scenario: Select all acts on the narrowed set

- **GIVEN** a filtered list of 43 cases out of 400
- **WHEN** the handler selects the whole result and starts a bulk act
- **THEN** the job SHALL receive 43 cases


### Requirement: A hit on a record with no page opens its case

A dossiq schema that belongs to a case and has no detail page of its own SHALL
have a `deepLinks` entry whose `urlTemplate` is `/apps/dossiq/cases/{<field>}`,
where `<field>` is the schema property that holds the case uuid (`case`,
`caseId`, `caseRef` or `parentCase`). A schema whose case field does not hold a
bare uuid SHALL be flagged `searchable: false` instead. Audit and log schemas
SHALL be flagged `searchable: false` even when they name a case.

#### Scenario: A document hit opens its case
@e2e exclude covered by tests/Unit/Settings/CaseSearchDeclarationsTest.php::testADocumentHitOpensItsCase (phpunit)

- **GIVEN** a `caseDocument` titled "Situatietekening Dorpsstraat 12" on case `<case uuid>`
- **WHEN** a handler who may read the case searches "Situatietekening" in the Nextcloud search
- **THEN** the hit SHALL carry the url `/apps/dossiq/cases/<case uuid>`

#### Scenario: A contact moment hit opens its case
@e2e exclude covered by tests/Unit/Settings/CaseSearchDeclarationsTest.php::testAContactMomentHitOpensItsCase (phpunit)

- **GIVEN** a `contactmoment` with summary "Belt over de stukken" whose `case` is `<case uuid>`
- **WHEN** a handler searches "stukken"
- **THEN** the hit SHALL carry the url `/apps/dossiq/cases/<case uuid>`

#### Scenario: An audit log is not a hit
@e2e exclude covered by tests/Unit/Settings/CaseSearchDeclarationsTest.php::testAnAuditLogIsNotIndexed (phpunit)

- **GIVEN** a `sociaalDomeinAuditLog` entry that names a case and a resident
- **WHEN** a handler searches the resident's surname
- **THEN** the entry SHALL NOT be a hit

### Requirement: Every dossiq schema is linked or kept out

Every schema dossiq declares, in `lib/Settings/dossiq_register.json` and every
`lib/Settings/register.d/` fragment, SHALL either have a `deepLinks` entry in
`src/manifest.json` or carry `searchable: false`. No dossiq hit in the
Nextcloud search SHALL open `openregister.objects.show`. A schema with a
detail page SHALL link to that page, not to a case.

#### Scenario: A configuration object is not a hit
@e2e exclude covered by tests/Unit/Settings/CaseSearchDeclarationsTest.php::testADecisionTypeIsNotIndexed (phpunit)

- **GIVEN** a `decisionType` titled "Omgevingsvergunning verleend"
- **WHEN** a handler searches "Omgevingsvergunning"
- **THEN** the `decisionType` SHALL NOT be a hit

#### Scenario: A bezwaar decision opens its own page
@e2e exclude covered by tests/Unit/Settings/CaseSearchDeclarationsTest.php::testABezwaarDecisionOpensItsOwnPage (phpunit)

- **GIVEN** a `objectionDecision` the handler may read
- **WHEN** the handler searches its title
- **THEN** the hit SHALL carry the url `/apps/dossiq/bezwaar-decisions/<uuid>`

#### Scenario: A new schema that does neither fails the build
@e2e exclude A build-time guard, not a user flow.

- **GIVEN** a register fragment that adds a schema with no `deepLinks` entry and no `searchable: false`
- **WHEN** `tests/vitest/searchableSchemas.spec.js` runs
- **THEN** it SHALL fail and name the schema

#### Scenario: A deep link names a field the schema has
@e2e exclude A build-time guard, not a user flow.

- **GIVEN** a `deepLinks` entry with `urlTemplate` `/apps/dossiq/cases/{caseId}`
- **WHEN** the guard runs
- **THEN** it SHALL fail unless the entry's schema declares a `caseId` property and `/cases/:id` is a manifest route

### Requirement: REQ-CSD-01 Every case field a person searches declares how it is searched

Each `case` property a person types a term against SHALL declare a
`matchType` of `exact`, `prefix`, `range`, `fuzzy` or `fulltext`. Each
`case` property a list offers as a filter SHALL declare an `inputControl`
of `text`, `select`, `multiselect`, `range`, `date-range` or `boolean`.

The identifier SHALL be `exact`, the title and the description `fulltext`,
every date `range`, the enum and reference fields `exact` behind a
`select`, the tags `fuzzy`, and a party name `prefix`.

A boolean property SHALL declare an `inputControl` and SHALL NOT declare a
`matchType`, because on this platform a declared match type also enlists
the column in the free-text scan, and a boolean column answering to the
word "true" is a wrong answer rather than a better one.

The declaration SHALL live in the register, not in a page config, so the
list, the facet, the API and the portal read one answer.

#### Scenario: The identifier answers to the whole case number
@e2e tests/e2e/case-search-declares-its-fields.spec.ts

- **GIVEN** a case whose identifier is `2026-0042` and a second case whose
  description mentions `2026-0042`
- **WHEN** a handler searches for `2026-0042`
- **THEN** the first case SHALL be found by its identifier
- **AND** the second SHALL be found by its description and not by its identifier

#### Scenario: Every declared property is one openregister accepts
@e2e exclude covered by tests/Unit/Settings/ShippedDeclarationsOpenRegisterAcceptsTest.php::testEveryClosedListModifierCarriesAValueOpenRegisterAccepts (phpunit)

- **GIVEN** the merged register definition
- **WHEN** every `case` property that declares a match type or an input control is read
- **THEN** each value SHALL be one openregister declares
- **AND** a schema save SHALL NOT be refused for an unknown one

#### Scenario: A boolean is filterable without joining the scan
@e2e exclude covered by tests/Unit/Settings/CaseSearchDeclarationsTest.php::testEveryBooleanCasePropertyDeclaresAControlAndNoMatchType (phpunit)

- **GIVEN** the merged register definition
- **WHEN** the boolean `case` properties are read
- **THEN** each SHALL declare an `inputControl`
- **AND** none SHALL declare a `matchType`

### Requirement: REQ-CSD-02 A refused search says where it broke

`_search` takes `AND`, `OR`, `NOT`, brackets, `"phrases"` and a leading or
trailing `*`, with upper-case operators only. dossiq SHALL pass the term
through unchanged, apart from trimming an empty box.

When openregister refuses a malformed term with `400 {error, position,
term}`, a dossiq search surface SHALL show the position and the term
beside the box the term was typed into. It SHALL NOT render the refusal as
an empty result list.

When the position cannot be read, the surface SHALL show the refusal
message on its own rather than nothing.

#### Scenario: An unbalanced bracket points at itself
@e2e tests/e2e/case-search-declares-its-fields.spec.ts

- **GIVEN** the Cases page
- **WHEN** a handler searches for `(dakkapel AND NOT geweigerd`
- **THEN** a hint SHALL name the position and the term
- **AND** the list SHALL NOT report that nothing matched

#### Scenario: A plain term is unchanged
@e2e tests/e2e/case-search-declares-its-fields.spec.ts

- **GIVEN** the Cases page
- **WHEN** a handler searches for `dakkapel`
- **THEN** the term SHALL reach openregister as typed
- **AND** no hint SHALL be shown

#### Scenario: The initiator picker refuses out loud

- **GIVEN** the initiator picker on the person tab
- **WHEN** the register refuses the typed term
- **THEN** the picker SHALL show the refusal
- **AND** it SHALL NOT report that no person matched

### Requirement: REQ-CSD-03 A whole-result selection carries the search

A bulk act widened to the whole result SHALL hand the job the search term
along with the filters. A handler told that all four hundred cases
matching this search are selected SHALL NOT have every case in the
register acted on.

Paging and sorting keys SHALL still be dropped, because they describe the
page rather than the result.

#### Scenario: The term reaches the job
@e2e exclude covered by tests/vitest/selectAllScope.spec.js ('hands the job both the term and the case type, and no paging or sorting key') (vitest)

- **GIVEN** a Cases list narrowed by a search term and a case type
- **WHEN** the selection is widened to the whole result
- **THEN** the query handed to the bulk job SHALL carry both the term and the case type
- **AND** it SHALL carry no paging or sorting key

### Requirement: REQ-CSD-04 Cases with no result are one lens away

The Cases page SHALL offer a lens for a closed case that records no
result, selected through openregister's declared null grammar
`result_isnull=true`.

dossiq SHALL NOT build a not-set chip in the facet sidebar. A terms facet
carries `facet.missing.results`, and nextcloud-vue's `normalizeFacets()`
keeps only `buckets`, so the count does not reach a consumer.
ConductionNL/nextcloud-vue#1176 owns that, and reading the raw facet
payload per app is the drift the shared normaliser exists to remove.

#### Scenario: The closed cases with nothing recorded
@e2e tests/e2e/case-search-declares-its-fields.spec.ts

- **GIVEN** two closed cases, one with a result and one without
- **WHEN** a handler picks the lens for a closed case with no result
- **THEN** only the case without a result SHALL remain

### Requirement: REQ-CSD-05 An administrator reaches the search index

Admin settings SHALL show openregister's search index status, read from
`GET /apps/openregister/api/settings/search-index`, and SHALL name the
`occ openregister:tables:search-index` verbs that rebuild, snapshot,
restore and report it.

dossiq SHALL keep no copy of that state. When openregister does not
answer, the panel SHALL say so rather than show an empty table.

#### Scenario: The status is read from openregister

- **GIVEN** an administrator on the dossiq settings page
- **WHEN** the search index panel loads
- **THEN** it SHALL show the table count, the index count and the last run
- **AND** it SHALL name the occ command that rebuilds them

#### Scenario: openregister does not answer
@e2e exclude covered by tests/vitest/searchIndexFactsStatus.spec.js ('says OpenRegister does not answer when the read fails') (vitest)

- **GIVEN** openregister refuses the status request
- **WHEN** the panel loads
- **THEN** it SHALL show what went wrong
- **AND** it SHALL NOT show a table of zeroes

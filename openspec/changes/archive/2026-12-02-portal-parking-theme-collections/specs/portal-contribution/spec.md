# Delta: portal-contribution

## ADDED Requirements

### Requirement: A case and its requests carry the portal theme of their case type (REQ-PPT-001)

A case type MAY declare `portalTheme`, the slug of a portal theme. A case type
that issues a permit names its theme in `issuesPermit.theme`, which MUST count
when `portalTheme` is empty. On every create and update of a case, dossiq MUST
write the case type's theme into the case's `portalTheme`, and clear it when the
type names none. A request for completion MUST carry its case's `portalTheme`
when it is written. A case type that cannot be read MUST leave the save as it was.

#### Scenario: A parking permit request belongs to Parkeren
- GIVEN the case type `parkeervergunning-bewoners`, whose `issuesPermit.theme` is `parkeren`
- WHEN a case of that type is created
- THEN the case carries `portalTheme` `parkeren`
- @e2e exclude pre-persist hook, covered by PHPUnit `CasePortalThemeListenerTest`

### Requirement: Each theme page lists the resident's cases and requests of that domain (REQ-PPT-002)

For each theme dossiq contributes, the citizen manifest MUST declare a cases
collection `<theme>Zaken` and a requests collection `<theme>Taken`, each the
resident's matching collection narrowed by `filter: {portalTheme: <theme>}` and
tagged `theme: <theme>`.

#### Scenario: Sanne's parking request shows under Parkeren
- GIVEN Sanne's running case of type `parkeervergunning-bewoners`
- WHEN portaliq reads `parkerenZaken` for her
- THEN that case is listed, and none of her other cases
- @e2e exclude a declaration with a server-side filter; asserted in PHPUnit `PortalThemesTest`

### Requirement: A case type says whether a resident may start it from the portal (REQ-PPT-003)

A case type MAY declare `portalStart` with a `label`, a `summary`, and the
questions for the title and the description. For the current version of every
case type whose `portalStart` has a label and a summary, the citizen manifest
MUST declare a create action `start<Identifier>` that opens a case of that type
and carries the type's portal theme as `theme` when it has one. A superseded
version MUST NOT be offered. The shipped `parkeervergunning-bewoners` and
`bezoekersuren-kopen` declare "Parkeervergunning aanvragen" and
"Bezoekersuren kopen".

#### Scenario: The filings are offered on the parking page
- GIVEN an instance with the shipped parking case types
- WHEN portaliq reads the citizen manifest
- THEN "Parkeervergunning aanvragen" and "Bezoekersuren kopen" are actions tagged `theme: parkeren`
- @e2e exclude a declaration; asserted in PHPUnit `PortalStartsTest` and `IntakeCaseTypesStartableTest`

## ADDED Requirements

### Requirement: The Viewer loads with an object's page, not with every page

A dossiq page SHALL NOT dispatch the Viewer's load event. The bare files-surfaces page SHALL dispatch it beside the Files app's additional-scripts event, so the Viewer reaches the page once the bundle opens an object's page. A file opened before the Viewer has loaded SHALL open through the library's fallback (in-page preview, a new tab or the Files app).

#### Scenario: A list page carries no viewer scripts
- **GIVEN** the Cases list
- **WHEN** it loads
- **THEN** the page SHALL NOT carry the viewer, text viewer or PDF viewer scripts

#### Scenario: A case page gets the Viewer
- **GIVEN** a case's page with a files tab
- **WHEN** the bundle has fetched the files surfaces
- **THEN** the Viewer's scripts SHALL be on the page and a PDF SHALL open in the Viewer

@e2e exclude The dispatch is asserted in tests/Unit/Controller/Support/SurfaceLoadEventsTest.php; the late Viewer was checked on the sandbox reference stack.

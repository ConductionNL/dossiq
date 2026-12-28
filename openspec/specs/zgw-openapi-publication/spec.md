# zgw-openapi-publication Specification

## Purpose
Publish an OpenAPI document for every routed ZGW API, with a public, read-only discovery endpoint that lists them.
## Requirements
### Requirement: OpenAPI documents for every routed ZGW API

The repo SHALL contain `docs/openapi/zgw/<api>.yaml` (OpenAPI 3.0) for each of `zaken`, `documenten`, `catalogi`, `besluiten`, `autorisaties`, `notificaties`, describing every routed path and verb under `/api/zgw/<api>/...` with path/query parameters and the JWT bearer security scheme. Payload semantics MAY be documented at summary level with a normative reference to the VNG ZGW 1.x standard.

#### Scenario: Every route documented

- **GIVEN** the ZGW route table in `appinfo/routes.php`
- **WHEN** the conformance test compares routes against the six YAML documents
- **THEN** every `/api/zgw/...` route (path + verb) appears in exactly one document
- **AND** every documented path + verb has a backing route

@e2e exclude covered by tests/Unit/Controller/ZgwOpenApiConformanceTest.php::testEveryZgwRouteIsDocumentedExactlyOnce and tests/Unit/Controller/ZgwOpenApiConformanceTest.php::testEveryDocumentedPathHasABackingRoute and tests/Unit/Controller/ZgwOpenApiConformanceTest.php::testNoPathVerbPairIsDocumentedInMoreThanOneFile (phpunit, parsing routes.php and the YAML files); no browser surface.

### Requirement: Discovery endpoint

`GET /api/zgw/openapi` SHALL return a JSON index of implemented ZGW APIs with, per API: name, base path, standard version line (1.x), and the URL of its OpenAPI document. `GET /api/zgw/{api}/openapi.yaml` SHALL serve the YAML with content type `application/yaml`; unknown `{api}` values SHALL return 404.

#### Scenario: Index lists six APIs

- **GIVEN** a running dossiq instance
- **WHEN** a client requests `GET /apps/dossiq/api/zgw/openapi`
- **THEN** the JSON response lists the six APIs with resolvable spec URLs

@e2e exclude covered by tests/Unit/Controller/ZgwOpenApiControllerTest.php::testIndexListsSixApisWithSpecUrls (phpunit); no UI.

#### Scenario: Spec served as YAML

- **WHEN** a client requests `GET /apps/dossiq/api/zgw/zaken/openapi.yaml`
- **THEN** the response is the zaken OpenAPI document with an `application/yaml` content type

@e2e exclude covered by tests/Unit/Controller/ZgwOpenApiControllerTest.php::testSpecReturnsYamlForEveryKnownApi (phpunit); no UI.

#### Scenario: Unknown API 404s

- **WHEN** a client requests `GET /apps/dossiq/api/zgw/bogus/openapi.yaml`
- **THEN** the response status is 404

@e2e exclude covered by tests/Unit/Controller/ZgwOpenApiControllerTest.php::testSpecReturns404ForUnknownApi and tests/Unit/Controller/ZgwOpenApiControllerTest.php::testSpecReturns404ForPathTraversalAttempt (phpunit); no UI.

### Requirement: Public, read-only discovery

The discovery and spec-serving endpoints SHALL be annotated `#[PublicPage]` + `#[NoCSRFRequired]` and SHALL serve only static documentation content — never instance data.

#### Scenario: Anonymous access to specs
@e2e exclude covered by tests/Unit/Controller/ZgwOpenApiControllerTest.php::testIndexAndSpecAreAnnotatedPublicAndNoCsrf and tests/Unit/Controller/ZgwOpenApiControllerTest.php::testSpecReturnsYamlForEveryKnownApi (phpunit)

- **GIVEN** an unauthenticated client
- **WHEN** it requests the discovery endpoint or a spec document
- **THEN** the request succeeds without login (documentation is public per NLGov API Design Rules)



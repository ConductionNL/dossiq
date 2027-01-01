# catalogue Specification

## Purpose
What dossiq does for catalogue. The requirements were first written by the change `screens-round15-catalogue-schema-columns` (archived 2026-10-30 under `openspec/changes/archive/2026-10-30-screens-round15-catalogue-schema-columns/`) and cover: An object type shows the schema its link names (REQ-CAT-OT-2); The catalogue names its attributes folder Attributen; An object type says in how many case types it is used; The catalogue lists the object types cases link (from `catalogue-object-types`, archived 2026-11-24); The object type list is admin-only and does not hide a failed read; The line under an object type counts the objects of its schema.

## Requirements

### Requirement: An object type shows the schema its link names (REQ-CAT-OT-2)

For each object type, the catalogue SHALL show the title, property count and
views of the OpenRegister schema that a linking `caseObject.objectUrl` names
(`/apps/openregister/api/objects/<register>/<schema>/…`), and SHALL leave
those columns empty for a type whose links name no OpenRegister schema.

#### Scenario: A tree register and a free-text type
@e2e exclude covered by tests/Unit/Service/Catalogue/ObjectTypeCatalogueTest.php::testShowsTheSchemaAnObjectUrlNames and tests/Unit/Service/Catalogue/ObjectTypeSchemaResolverTest.php::testAGeoPropertyAddsTheMapView (phpunit)

- **GIVEN** links of type Boom, one with an OpenRegister objects URL for a schema with 9 properties including a geo property, and links of type building with no URL
- **WHEN** the catalogue lists the object types
- **THEN** Boom shows that schema's title, "9 properties" and "Map, Table", and building shows no schema

### Requirement: The catalogue names its attributes folder Attributen

The catalogue SHALL label its attributes folder "Attributen" in Dutch and "Attributes" in English, without changing
the Dutch word "Kenmerken" the case type pages use for a type's fields.

#### Scenario: A Dutch administrator opens the catalogue
@e2e exclude covered in part by tests/vitest/catalogueAttributesWord.spec.js ('reads Attributen in Dutch and Attributes in English') (vitest). Not asserted: the other three folder names, Zaaktypen, Sjablonen and Objecttypen, nor the page opened in a browser. Drift: since 23 Oct 2026 the catalogue is no navigation level (src/manifest.d/64-catalogue.json), so these are separate entries under Advanced and there is no Instellingen / Catalogus page whose folders could be asserted; that part wants rewording by whoever owns the spec

- **WHEN** they open Instellingen and read the entries under Advanced
- **THEN** the catalogue entries read Zaaktypen, Attributen, Sjablonen, Objecttypen, in that order
- **AND** `/settings/catalogue` redirects to Objecttypen, or to Zaaktypen when it carries a `category`
- **AND** `tests/vitest/specsMatchPages.spec.js` checks the entries and the redirect

### Requirement: An object type says in how many case types it is used

Each object type row SHALL carry the number of distinct case types of the cases that link an object of that type,
besides its number of cases, and the Objecttypen table SHALL show it under "Gebruikt in" as "N zaaktypen". When the
case schema is not configured the number SHALL be unknown and the cell empty.

#### Scenario: Boom linked from three cases of two case types
@e2e exclude covered by tests/Unit/Service/Catalogue/ObjectTypeCatalogueTest.php::testCountsTheCaseTypesOfTheLinkingCases (phpunit)

- **GIVEN** cases c1 and c2 of Woo-verzoek and c3 of Omgevingsvergunning link a Boom
- **THEN** the Boom row reads "Gebruikt in 2 zaaktypen" and still counts 3 cases

### Requirement: The line under an object type counts the objects of its schema

When an object type names an OpenRegister schema, its row SHALL carry the number of objects the register holds in
that schema (`objects`), and the line under the type SHALL read the schema title and that count ("Bomenregister · 5
objecten", in the reader's language). Without OpenRegister's ObjectService the line SHALL show the schema title alone;
a count OpenRegister refuses SHALL fail the catalogue read rather than show a number. A free-text type SHALL have no
line.

#### Scenario: Boom names a schema with five objects
@e2e exclude covered by tests/Unit/Service/Catalogue/ObjectTypeCatalogueTest.php::testShowsTheSchemaAnObjectUrlNames (phpunit)

- **GIVEN** a case links a Boom whose object URL names the schema "Bomenregister", which holds 5 objects
- **THEN** the Boom row carries `objects: 5` and the line under it reads "Bomenregister · 5 objecten"

#### Scenario: No count available
@e2e exclude covered by tests/Unit/Service/Catalogue/ObjectTypeSchemaResolverTest.php::testWithoutTheObjectServiceTheCountIsUnknown and tests/Unit/Service/Catalogue/ObjectTypeCatalogueTest.php::testTheSchemaLineLeavesOutACountItCannotRead (phpunit)

- **GIVEN** OpenRegister's ObjectService is not available
- **THEN** the row carries `objects: null` and the line reads "Bomenregister"

### Requirement: The Schema column names the schema and its properties

An object type's row SHALL carry the schema's title (`schemaName`) with the number of its properties under it
(`propertyLine`, "9 eigenschappen"). A free-text object type SHALL say that its links point to no register, and its
property line SHALL stay empty.

#### Scenario: Boom names a schema with nine properties
@e2e exclude covered by tests/Unit/Service/Catalogue/ObjectTypeCatalogueTest.php::testShowsTheSchemaAnObjectUrlNames (phpunit)

- **GIVEN** a case links a Boom whose object URL names a schema with 9 properties
- **THEN** the row's `schemaName` is the schema title and `propertyLine` reads "9 eigenschappen"

#### Scenario: Gebouw is free text
@e2e exclude covered by tests/Unit/Service/Catalogue/ObjectTypeCatalogueTest.php::testCountsTheCasesPerObjectType (phpunit)

- **GIVEN** links of type Gebouw with no URL
- **THEN** the Schema cell reads "Geen schema: de koppelingen verwijzen niet naar een register"

### Requirement: The catalogue MUST list the object types cases link

The catalogue page SHALL list as object types the distinct `objectType` values of the case-object links (`caseObject`) in dossiq's register, read on the server, each with the number of distinct cases that link an object of that type. Rows SHALL be ordered by that number, most first, then by name. Schemas MUST NOT be listed as object types.

#### Scenario: Cases link objects
@e2e exclude covered by tests/Unit/Service/Catalogue/ObjectTypeCatalogueTest.php::testCountsTheCasesPerObjectType (phpunit)

- **GIVEN** case 1 links two buildings, case 2 links one building and case 3 links a vehicle
- **WHEN** an administrator opens Instellingen, Catalogus
- **THEN** the Objecttypen card lists building, used in 2 zaken, then vehicle, used in 1 zaak
- **AND** it lists no schema such as case, task or nc-user

#### Scenario: No case links an object

- **GIVEN** no case links an object
- **WHEN** an administrator opens the catalogue
- **THEN** the Objecttypen card says object types appear here once cases link objects

### Requirement: The object type list MUST be admin-only and MUST NOT hide a failed read

`GET /api/catalogue/object-types` SHALL be reachable only by an administrator, enforced by Nextcloud before the method runs. When OpenRegister cannot answer, the endpoint SHALL answer 503 rather than an empty list.

#### Scenario: A user who is not an administrator asks for the list
@e2e exclude covered by tests/Unit/Controller/CatalogueControllerTest.php::testIsAdminOnly (phpunit)

- **WHEN** a user who is not an administrator requests `GET /apps/dossiq/api/catalogue/object-types`
- **THEN** Nextcloud refuses the request

#### Scenario: OpenRegister cannot answer
@e2e exclude covered by tests/Unit/Controller/CatalogueControllerTest.php::testAFailedReadIsNotAnEmptyList (phpunit)

- **GIVEN** OpenRegister is not available
- **WHEN** an administrator requests the list
- **THEN** the answer is 503

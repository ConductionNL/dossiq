## MODIFIED Requirements

### Requirement: A declaration reads nested, typed source values and answers the case type's fields (REQ-CRI-005)

A `fields` entry's `from` SHALL be read as a dot path on the source record. `as` SHALL also accept
`boolean` (true for `true`, `1`, `"true"`, `"1"`, `"yes"`), `number` and `json` (a list or object
written as JSON text; an empty list or object is no value). An entry carrying
`property: {definition, name}` SHALL be appended to the list at its `to` path as
`{propertyDefinition: definition, name, value}`, with the value as text (`true`/`false` for a
boolean, JSON for a list or object); an entry whose `property` names no definition SHALL be appended
as `{name, value}`, the answer a case type's overview sections read by name. An entry carrying
`lookup: {schema, field, register}` SHALL read its top-level `from` as a reference to an object of
that schema (in `register`, else the source register), by uuid or slug, and take that object's
`field` (default `name`) as the value; a reference to no object SHALL give no value, and an
unreadable lookup schema SHALL leave the whole run unread, so no record moves without it. A record
whose status is not declared SHALL take `statuses["*"]` when declared, and is refused otherwise.

#### Scenario: A nested, typed record lands in the case type's fields
- **GIVEN** a declaration with a `property` entry over a nested boolean, a `json` entry over a list of objects and `statuses["*"]`
- **WHEN** a record without a status is mapped
- **THEN** `case.properties` SHALL hold one entry per answered field with its definition, name and text value
- **AND** the case SHALL carry the `*` status

#### Scenario: Existing declarations map as before
- **GIVEN** the Woo declaration
- **WHEN** a record is mapped
- **THEN** every value SHALL land as it did before this change

#### Scenario: A legacy complaint carries its department and category name onto its case
@e2e exclude the carry-over runs from occ and on upgrade; covered by tests/Unit/Service/Import/RecordImportStoreBehaviourTest.php and RecordValuesTest.php
- **GIVEN** the complaint case type's `klachten` declaration and a legacy complaint with `involvedDepartment` "Burgerzaken" and a `category` referring to the complaint category "Bejegening"
- **WHEN** the complaint is imported
- **THEN** its case SHALL answer `afdeling` "Burgerzaken" and `klachtCategorie` "Bejegening", by name

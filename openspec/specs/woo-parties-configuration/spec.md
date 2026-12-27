# woo-parties-configuration Specification

## Purpose
What dossiq does for woo parties configuration. The requirements were first written by the change `woo-parties-configuration` (archived 2026-10-30 under `openspec/changes/archive/2026-10-30-woo-parties-configuration/`) and cover: A Woo case names its parties' roles and its contacts are parties.

## Requirements

### Requirement: A Woo case names its parties' roles and its contacts are parties

The Woo request case type SHALL ship the role types Verzoeker, Gemachtigde, Belanghebbende, Adviseur and Melder. The `brpPerson` schema SHALL declare itself a party of kind person, and the `kvkCompany` schema a party of kind organisation. Each SHALL carry an `indicators` list that OpenRegister's party model reads.

#### Scenario: A representative on a Woo case
@e2e exclude covered in part by tests/Unit/Settings/WooPartiesConfigurationTest.php::testTheWooCaseTypeNamesItsRoles and ::testTheContactSchemasArePartiesWithIndicators (phpunit): the Woo request ships its party roles including Gemachtigde, and the BRP person and KvK company schemas declare themselves parties with an indicators array; linking a person with a period and the Roles section showing it are OpenRegister's party model and are not tested here
- **GIVEN** the configuration is imported
- **WHEN** a handler links a BRP person to a Woo case as Gemachtigde with a period
- **THEN** the party model SHALL accept the link, and the case's Roles section SHALL show the person under that role with the period

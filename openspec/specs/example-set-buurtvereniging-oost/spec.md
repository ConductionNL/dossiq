# example-set-buurtvereniging-oost Specification

## Purpose
What dossiq does for example set buurtvereniging oost. The requirements were first written by the change `example-set-buurtvereniging-oost` (archived 2026-10-30 under `openspec/changes/archive/2026-10-30-example-set-buurtvereniging-oost/`) and cover: Buurtvereniging Oost has its cases and contact moments.

## Requirements

### Requirement: Buurtvereniging Oost has its cases and contact moments

The Zuiddrecht example set SHALL hold the company Buurtvereniging Oost and its chair Marja Verbeek, three cases with the association as requester (one in decision, two closed), and four contact moments naming the association.

#### Scenario: The organisation page
@e2e exclude covered by tests/Unit/Settings/ZuiddrechtBuurtverenigingOostTest.php::testTheAssociationHasItsCasesAndContactMoments (phpunit)
- **GIVEN** the set is installed
- **WHEN** a handler opens Buurtvereniging Oost
- **THEN** its three cases and four contact moments SHALL be listed

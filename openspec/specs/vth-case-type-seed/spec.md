---
status: done
---

## Purpose

Ready-to-use VTH case types (Vergunningen, Toezicht, Handhaving) come with a fresh install, as an idempotent seed and as a case definition package.

## Requirements

### Requirement: VTH case type seed data for Vergunningen

The system SHALL provide seed data for permit case types that are automatically imported via the repair step, creating ready-to-use VTH case types with pre-configured status types, role types, document types, and property definitions.

**Feature tier**: V1
**ZGW mapping**: ZaakType with StatusType[], RolType[], InformatieObjectType[], EigenschapType[]

#### Scenario: Import Omgevingsvergunning Bouwactiviteit case type
@e2e exclude covered by tests/Unit/Settings/VthCaseTypeSeedContentTest.php::testOmgevingsvergunningBouwactiviteitCarriesItsSeedConfiguration (phpunit)

- **WHEN** the Dossiq app is installed or upgraded
- **THEN** the repair step SHALL import a case type "Omgevingsvergunning Bouwactiviteit" with:
  - Status types: Ontvangen, Ontvankelijkheidstoets, In behandeling, Advies, Besluitvorming, Bekendmaking, Afgehandeld
  - Role types: behandelaar, aanvrager, gemachtigde, adviseur (welstand), adviseur (brandweer), teamleider
  - Document types: bouwtekening, constructieberekening, situatietekening, welstandsadvies, foto's bestaande situatie, besluit, bekendmakingstekst
  - Property definitions: bouwkosten (decimal), oppervlakte (decimal), aantalBouwlagen (integer), bagObject (string/reference), activiteiten (array), procedureType (enum: regulier/uitgebreid), dsoVerzoekId (string)
  - processingDeadline: P56D (regulier) with extension P42D

#### Scenario: Import Sloopmelding case type
@e2e exclude covered by tests/Unit/Settings/VthCaseTypeSeedContentTest.php::testSloopmeldingCarriesItsSeedConfiguration (phpunit)

- **WHEN** the Dossiq app is installed or upgraded
- **THEN** the repair step SHALL import a case type "Sloopmelding" with:
  - Status types: Ontvangen, Beoordeling, Akkoord, Afgehandeld
  - processingDeadline: P28D (4 weeks)
  - Property definitions: asbestInventarisatie (boolean), sloopOppervlakte (decimal)

### Requirement: VTH case type seed data for Toezicht

The system SHALL provide seed data for supervision case types with inspection-specific configuration.

**Feature tier**: V1
**ZGW mapping**: ZaakType with StatusType[], RolType[]

#### Scenario: Import Toezichtzaak Bouw case type
@e2e exclude covered by tests/Unit/Settings/VthCaseTypeSeedContentTest.php::testToezichtzaakBouwCarriesItsSeedConfiguration (phpunit)

- **WHEN** the Dossiq app is installed or upgraded
- **THEN** the repair step SHALL import a case type "Toezichtzaak Bouw" with:
  - Status types: Gepland, Inspectie fase 1, Inspectie fase 2, Inspectie fase 3, Rapport, Opvolging, Afgehandeld
  - Role types: inspecteur, contactpersoon, opdrachtgever
  - Document types: constateringsrapport, inspectierapport, foto's
  - Property definitions: bouwvergunningZaak (reference to permit case), inspectieFases (array: fundering/ruwbouw/oplevering), laatsteInspectieResultaat (enum: conform/niet_conform/deels_conform)

#### Scenario: Import Toezichtzaak Milieu case type
@e2e exclude covered by tests/Unit/Settings/VthCaseTypeSeedContentTest.php::testToezichtzaakMilieuCarriesItsSeedConfiguration (phpunit)

- **WHEN** the Dossiq app is installed or upgraded
- **THEN** the repair step SHALL import a case type "Toezichtzaak Milieu" with:
  - Status types: Gepland, Inspectie, Rapport, Opvolging, Afgehandeld
  - Role types: inspecteur, contactpersoon, inrichtinghouder
  - Property definitions: inspectieType (enum: periodiek/incidenteel), risicoCategorie (enum: hoog/midden/laag), voorgaandeInspecties (integer)

### Requirement: VTH case type seed data for Handhaving

The system SHALL provide seed data for enforcement case types with LHS-specific configuration.

**Feature tier**: V1
**ZGW mapping**: ZaakType with StatusType[], EigenschapType[]

#### Scenario: Import Handhavingszaak case type
@e2e exclude covered by tests/Unit/Settings/VthCaseTypeSeedContentTest.php::testHandhavingszaakCarriesItsSeedConfiguration (phpunit): interventie, dwangsomBedrag, dwangsomMaximaal and begunstigingstermijn ship under their English names intervention, penaltyPaymentAmount, penaltyPaymentMaximum and compliancePeriod

- **WHEN** the Dossiq app is installed or upgraded
- **THEN** the repair step SHALL import a case type "Handhavingszaak" with:
  - Status types: Constatering, Vooraankondiging, Zienswijze, Handhavingsbesluit, Begunstigingstermijn, Hercontrole, Afgehandeld
  - Role types: behandelaar, overtreder, gemachtigde, teamleider
  - Document types: constateringsrapport, vooraankondigingsbrief, handhavingsbesluit, dwangsombeschikking, hercontrolerapport
  - Property definitions: overtredingstype (string), ernst (enum: gering/aanzienlijk/ernstig), gedrag (enum: goedwillend/onverschillig/calculerend/crimineel), interventie (string), dwangsomBedrag (decimal), dwangsomMaximaal (decimal), begunstigingstermijn (integer/days), bronInspectie (reference to toezichtzaak)

#### Scenario: Import Invorderingszaak case type
@e2e exclude covered by tests/Unit/Settings/VthCaseTypeSeedContentTest.php::testInvorderingszaakCarriesItsSeedConfiguration (phpunit)

- **WHEN** the Dossiq app is installed or upgraded
- **THEN** the repair step SHALL import a case type "Invorderingszaak" with:
  - Status types: Verbeuring, Invordering, Betaald, Afgehandeld
  - Property definitions: bronHandhavingszaak (reference), verbeurdBedrag (decimal), verbeuringsDatum (date)

### Requirement: Seed data is idempotent

The seed data import SHALL be idempotent -- running the repair step multiple times SHALL NOT create duplicate case types or overwrite user customizations.

**Feature tier**: V1

#### Scenario: Re-import does not duplicate
@e2e exclude covered by tests/Unit/Service/CaseDefinition/PackageInstallerTest.php::testAnExistingCaseTypeIsAdoptedByIdentifierAndGainsOnlyTheFieldsItLacked, ::testAnAdoptedCaseTypeKeepsEveryFieldItHasEvenAnEmptyOne, ::testASecondInstallOfTheSameVersionWritesNothing and ::testANewerVersionKeepsARowEditedHereAndNamesIt (phpunit): the package installer that replaced the repair step adopts an existing case type instead of writing a second one, fills only the fields it lacks, and keeps a row edited here
- **WHEN** the repair step runs and the "Omgevingsvergunning Bouwactiviteit" case type already exists
- **THEN** the system SHALL skip creation of that case type
- **THEN** the system SHALL NOT modify any user-customized properties on the existing case type

#### Scenario: Upgrade adds new seed case types
@e2e exclude covered by tests/Unit/Service/CaseDefinition/PackageInstallerTest.php::testANewerVersionAddsACaseTypeAndLeavesTheInstalledOneAlone and ::testANewerVersionAddsNewRowsAndLeavesExistingOnesAlone (phpunit): a new case type in a newer package version is written once and the rows already there are left alone
- **WHEN** a Dossiq upgrade adds a new VTH case type template (e.g., "Gebruiksmelding brandveiligheid")
- **THEN** the repair step SHALL create the new case type without affecting existing ones

### Requirement: The VTH case types ship as a case definition package

The app SHALL ship the six VTH case types as the case definition package `vth`, `install: auto`, with their statuses, roles, fields and document types and the three inspection checklists of toezichtzaak bouw. Each case type SHALL carry an `identifier` equal to its former seed slug. On an instance where the former VTH seeder ran, the installer SHALL adopt the existing case types and checklists and SHALL NOT write a second one.

#### Scenario: A clean install has the six VTH case types
@e2e tests/e2e/packages/vth.spec.ts

- **GIVEN** a clean instance after install
- **WHEN** an administrator lists the case types
- **THEN** exactly one case type SHALL exist for each of `omgevingsvergunning-bouwactiviteit`, `sloopmelding`, `toezichtzaak-bouw`, `toezichtzaak-milieu`, `handhavingszaak` and `invorderingszaak`

#### Scenario: An upgraded instance keeps one case type per title
@e2e tests/e2e/packages/vth.spec.ts

- **GIVEN** an instance where the former VTH seeder wrote the six case types without an identifier
- **WHEN** the upgrade installs the `vth` package
- **THEN** each title SHALL still have exactly one case type
- **AND** that case type SHALL keep its id

#### Scenario: Toezichtzaak bouw has its three checklists
@e2e tests/e2e/packages/vth.spec.ts

- **GIVEN** an instance with the `vth` package installed
- **WHEN** an administrator reads the inspection checklists of toezichtzaak bouw
- **THEN** "Bouwtoezicht fase 1 - Fundering", "Bouwtoezicht fase 2 - Ruwbouw" and "Bouwtoezicht fase 3 - Oplevering" SHALL each exist once

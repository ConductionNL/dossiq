# Dossiq: architectuur en datamodel

## 1. Overzicht

Dossiq is een app voor zaakgericht werken in Nextcloud, gebouwd als dunne client op OpenRegister. De app beheert zaken, taken, statussen, rollen, resultaten en besluiten. Zaken vallen onder configureerbare **zaaktypen** die het gedrag bepalen: toegestane statussen, verplichte velden, behandeltermijnen, bewaarregels en meer.

### Architectuurpatroon

```
┌─────────────────────────────────────────────────┐
│  Dossiq Frontend (Vue 2 + Pinia)               │
│  - Case list/detail views                       │
│  - Task management                              │
│  - Decision tracking                            │
│  - My Work (werkvoorraad) dashboard             │
│  - Admin settings (case types, statuses, etc.)  │
└──────────────┬──────────────────────────────────┘
               │ REST API calls
┌──────────────▼──────────────────────────────────┐
│  OpenRegister API                                │
│  /api/objects/{register}/{schema}/{id}           │
│  - CRUD operations                              │
│  - Search, pagination, filtering                │
└──────────────┬──────────────────────────────────┘
               │
┌──────────────▼──────────────────────────────────┐
│  OpenRegister Storage (PostgreSQL)               │
│  - JSON object storage                          │
│  - Schema validation                            │
└─────────────────────────────────────────────────┘
```

Dossiq heeft **geen eigen databasetabellen**. Alle gegevens worden opgeslagen als OpenRegister-objecten, gedefinieerd door schema's in een eigen register.

## 2. Onderzoek naar standaarden

### 2.1 Beoordeelde standaarden

| Standaard | Soort | Dekking | Volwassenheid | Relevantie |
|----------|------|----------|----------|-----------|
| **CMMN 1.1** | Internationaal (OMG) | Zaakplannen, taken, mijlpalen, sentries, zaakdossieritems | Volwassen | **HOOG**: ontworpen voor zaakgericht werken |
| **BPMN 2.0** | Internationaal (OMG) | Processen, taken, gateways, events | Zeer volwassen, breed gebruikt | **HOOG**: modelleren van taken en workflows |
| **DMN 1.x** | Internationaal (OMG) | Beslistabellen, beslislogica | Volwassen, groeiend | **MIDDEL**: modelleren van besluiten |
| **Schema.org** | Internationaal (W3C) | Action, Project, GovernmentService, Role | Zeer volwassen | **MIDDEL**: semantisch vocabulaire |
| **Dublin Core (ISO 15836)** | Internationaal | 15 metadata-elementen voor documenten | Zeer volwassen | **LAAG**: metadata van documenten |
| **ZGW API's (VNG)** | Nederlandse overheid | Zaak, Status, Resultaat, Besluit, Rol | In productie, verplicht in NL | **HOOG**: interoperabiliteit met Nederlandse API's |
| **RGBZ** | Nederlandse overheid | Informatiemodel achter ZGW | Stabiel (v1.0) | **HOOG**: referentie op veldniveau |
| **ZGW Catalogi API** | Nederlandse overheid | ZaakType, StatusType, ResultaatType, RolType, enz. | In productie (v1.3.x) | **HOOG**: referentie voor het zaaktypesysteem |

### 2.2 Ontwerpprincipe: internationaal eerst

> **De opslag gebruikt internationale standaarden. Nederlandse overheidsstandaarden zijn een API-mappinglaag.**

Dat betekent:
- Objecten in OpenRegister zijn gemodelleerd naar concepten uit **CMMN, schema.org en BPMN**
- Als we een ZGW-compatibele API aanbieden, **mappen** we onze internationale objecten naar ZGW-veldnamen
- Zo is Dossiq ook buiten Nederland bruikbaar, terwijl het interoperabel blijft met Nederlandse systemen

### 2.3 Belangrijkste bevindingen

1. **CMMN 1.1** (Case Management Model and Notation) is de enige internationale standaard die specifiek voor zaakgericht werken is ontworpen. De standaard definieert zaken, taken, mijlpalen, zaakdossieritems en sentries (bewakers op basis van event en voorwaarde). Hij gebruikt een declaratief model: je legt vast wat is toegestaan, niet de exacte stroom.

2. **BPMN 2.0** is de dominante processtandaard. Camunda heeft native CMMN-ondersteuning uitgefaseerd ten gunste van CMMN-patronen via BPMN, met leesbaarheid als reden. Wij volgen deze pragmatische aanpak.

3. **ZGW/RGBZ** definieert het volledige zaakmodel van de Nederlandse overheid (Zaak, Status, Resultaat, Besluit, Rol). Het is klaar voor productie en verplicht voor gemeenten. We mappen erop, we bouwen er niet op.

4. **ZGW Catalogi API** definieert `ZaakType` als een uitgebreid zaaktypesysteem dat het volgende regelt: toegestane statussen, resultaattypen met archiefregels, roltypen, eigen eigenschappen, verplichte documenten, behandeltermijnen, standaard vertrouwelijkheid en publicatieregels. Dit is de meest complete referentie voor zaaktypen die er is.

5. **Schema.org** biedt `Action` (met `actionStatus`, `agent`, `result`), `Project` en `Role`: bruikbaar als semantische annotaties, maar niet domeinspecifiek genoeg voor zaakgericht werken.

6. **Nextcloud** heeft ingebouwde Agenda (CalDAV), activiteitenregistratie en bestandsbeheer, die we waar mogelijk hergebruiken. Deck is beoordeeld maar is niet geschikt (geen PHP-API, het model past niet).

## 3. Beslissingen over het datamodel

### 3.1 Hiërarchie van standaarden

| Laag | Standaard | Doel |
|-------|----------|---------|
| **Primair (opslag)** | CMMN 1.1-concepten + schema.org-vocabulaire | Internationaal datamodel |
| **Semantisch** | Schema.org JSON-LD | Typeannotaties voor linked data |
| **API-mapping** | ZGW/RGBZ-veldnamen | Interoperabiliteit met de Nederlandse overheid |
| **Referentie voor het typesysteem** | ZGW Catalogi API (ZaakType) | Gedragsregels van zaaktypen |
| **Nextcloud native** | Agenda, Contacten, Bestanden, Activiteit | Hergebruik waar mogelijk |

### 3.2 Definities van entiteiten

#### Zaaktype

Een zaaktype is een configureerbare definitie die het gedrag van zaken bepaalt: welke statussen zijn toegestaan, welke rollen je kunt toewijzen, welke eigenschappen verplicht zijn, behandeltermijnen en meer. Dit is het internationale equivalent van `ZaakType` uit ZGW.

| Aspect | Beslissing | Onderbouwing |
|--------|----------|-----------|
| **CMMN-concept** | Sjabloon `CaseDefinition` / `CasePlanModel` | CMMN scheidt de zaakdefinitie van de zaakinstantie |
| **ZGW-equivalent** | `ZaakType` (Catalogi API 1.3.x) | Volledig zaaktype met gedragsregels: onze primaire referentie |
| **Versiebeheer** | Zaaktypen hebben geldigheidsperioden en een status concept/gepubliceerd | Uit ZGW: `concept`, `validFrom`, `validUntil` |

**Kerneigenschappen**:

| Eigenschap | Type | CMMN / Schema.org | ZGW-mapping | Verplicht |
|----------|------|------------------|-------------|----------|
| `title` | string | `schema:name` | `zaaktype_omschrijving` | Ja |
| `description` | string | `schema:description` | `toelichting` | Nee |
| `identifier` | string | `schema:identifier` | `identificatie` | Automatisch |
| `purpose` | string |: | `doel` | Ja |
| `trigger` | string |: | `aanleiding` | Ja |
| `subject` | string |: | `onderwerp` | Ja |
| `initiatorAction` | string |: | `handeling_initiator` | Ja |
| `handlerAction` | string |: | `handeling_behandelaar` | Ja |
| `origin` | enum: internal, external |: | `indicatie_intern_of_extern` | Ja |
| `processingDeadline` | duur (ISO 8601) | CMMN TimerEventListener | `doorlooptijd_behandeling` | Ja |
| `serviceTarget` | duur (ISO 8601) |: | `servicenorm_behandeling` | Nee |
| `suspensionAllowed` | boolean |: | `opschorting_en_aanhouding_mogelijk` | Ja |
| `extensionAllowed` | boolean |: | `verlenging_mogelijk` | Ja |
| `extensionPeriod` | duur (ISO 8601) |: | `verlengingstermijn` | Voorwaardelijk |
| `confidentiality` | enum |: | `vertrouwelijkheidaanduiding` | Ja |
| `publicationRequired` | boolean |: | `publicatie_indicatie` | Ja |
| `publicationText` | string |: | `publicatietekst` | Nee |
| `responsibleUnit` | string |: | `verantwoordelijke` | Ja |
| `referenceProcess` | string |: | `referentieproces_naam` | Nee |
| `isDraft` | boolean |: | `concept` | Nee (standaard: true) |
| `validFrom` | datum |: | `datum_begin_geldigheid` | Ja |
| `validUntil` | datum |: | `datum_einde_geldigheid` | Nee |
| `keywords` | string[] |: | `trefwoorden` | Nee |
| `subCaseTypes` | reference[] | CMMN CaseTask | `deelzaaktypen` | Nee |

**Vertrouwelijkheidsniveaus** (uit ZGW, internationaal toepasbaar):

| Niveau | ZGW (Nederlands) | Omschrijving |
|-------|-----------|-------------|
| `public` | openbaar | Openbaar toegankelijk |
| `restricted` | beperkt_openbaar | Beperkt openbaar toegankelijk |
| `internal` | intern | Alleen voor intern gebruik |
| `case_sensitive` | zaakvertrouwelijk | Zaakvertrouwelijk |
| `confidential` | vertrouwelijk | Vertrouwelijk |
| `highly_confidential` | confidentieel | Zeer vertrouwelijk |
| `secret` | geheim | Geheim |
| `top_secret` | zeer_geheim | Zeer geheim |

#### Statustype

Een configureerbare statusdefinitie die aan een zaaktype is gekoppeld. Bepaalt door welke fasen van de levenscyclus een zaak kan gaan.

| Aspect | Beslissing | Onderbouwing |
|--------|----------|-----------|
| **CMMN-concept** | Milestone + toestanden van PlanItem | Mijlpalen markeren de voortgang van de zaak |
| **Schema.org-type** | `schema:ActionStatusType` | Standaard opsomming van statussen |
| **ZGW-equivalent** | `StatusType` (Catalogi API) | Statusdefinities per zaaktype |

**Kerneigenschappen**:

| Eigenschap | Type | Bron | ZGW-mapping | Verplicht |
|----------|------|--------|-------------|----------|
| `name` | string | `schema:name` | `statustype_omschrijving` | Ja |
| `description` | string | `schema:description` | `toelichting` | Nee |
| `caseType` | referentie | Bovenliggend zaaktype | `zaaktype` | Ja |
| `order` | integer (1–9999) | Volgorde van CMMN-mijlpalen | `statustypevolgnummer` | Ja |
| `isFinal` | boolean | Eindtoestand in CMMN | (laatste in volgorde) | Nee (standaard: false) |
| `targetDuration` | duur |: | `doorlooptijd` | Nee |
| `notifyInitiator` | boolean |: | `informeren` | Nee (standaard: false) |
| `notificationText` | string |: | `statustekst` | Nee |

#### Resultaattype

Een configureerbare resultaatdefinitie die aan een zaaktype is gekoppeld. Bepaalt welke uitkomsten mogelijk zijn en hoe ze de archivering beïnvloeden.

| Aspect | Beslissing | Onderbouwing |
|--------|----------|-----------|
| **CMMN-concept** | Uitkomst van de zaak | Type resultaat bij afronding van de zaak |
| **ZGW-equivalent** | `ResultaatType` (Catalogi API) | Resultaattype met archiefregels |

**Kerneigenschappen**:

| Eigenschap | Type | Bron | ZGW-mapping | Verplicht |
|----------|------|--------|-------------|----------|
| `name` | string | `schema:name` | `omschrijving` | Ja |
| `description` | string | `schema:description` | `toelichting` | Nee |
| `caseType` | referentie | Bovenliggend zaaktype | `zaaktype` | Ja |
| `archiveAction` | enum: retain, destroy |: | `archiefnominatie` | Nee |
| `retentionPeriod` | duur (ISO 8601) |: | `archiefactietermijn` | Nee |
| `retentionDateSource` | enum |: | `afleidingswijze` | Nee |

**Waarden voor de bron van de bewaardatum** (uit ZGW, internationaal toepasbaar):

| Waarde | ZGW (Nederlands) | Omschrijving |
|-------|-----------|-------------|
| `case_completed` | afgehandeld | Datum waarop de zaak is afgehandeld |
| `decision_effective` | ingangsdatum_besluit | Ingangsdatum van het besluit |
| `decision_expiry` | vervaldatum_besluit | Vervaldatum van het besluit |
| `fixed_period` | termijn | Afhandeling van de zaak + vaste termijn |
| `related_case` | gerelateerde_zaak | Afhandeling van een gerelateerde zaak |
| `parent_case` | hoofdzaak | Afhandeling van de hoofdzaak |
| `custom_property` | eigenschap | Waarde van een eigenschap van de zaak |
| `custom_date` | ander_datumkenmerk | Handmatig bepaalde datum |

#### Roltype

Een configureerbare roldefinitie die aan een zaaktype is gekoppeld. Bepaalt welke rollen van betrokkenen je kunt toewijzen.

| Aspect | Beslissing | Onderbouwing |
|--------|----------|-----------|
| **Schema.org-type** | `schema:Role` | Standaard kwalificatie van een rol |
| **ZGW-equivalent** | `RolType` (Catalogi API) | Roldefinities per zaaktype |

**Kerneigenschappen**:

| Eigenschap | Type | Bron | ZGW-mapping | Verplicht |
|----------|------|--------|-------------|----------|
| `name` | string | `schema:roleName` | `omschrijving` | Ja |
| `caseType` | referentie | Bovenliggend zaaktype | `zaaktype` | Ja |
| `genericRole` | enum |: | `omschrijvingGeneriek` | Ja |

**Standaard generieke rollen** (uit ZGW, internationaal toepasbaar):

| Rol | ZGW (Nederlands) | Omschrijving |
|------|-----------|-------------|
| `initiator` | Initiator | Is de zaak begonnen |
| `handler` | Behandelaar | Behandelt de zaak |
| `advisor` | Adviseur | Geeft advies |
| `decision_maker` | Beslisser | Neemt besluiten |
| `stakeholder` | Belanghebbende | Heeft belang bij de uitkomst |
| `coordinator` | Zaakcoördinator | Coördineert de zaak |
| `contact` | Klantcontacter | Contactpersoon |
| `co_initiator` | Mede-initiator | Mede-initiator |

#### Eigenschapsdefinitie

Een configureerbare definitie van een eigen veld, gekoppeld aan een zaaktype. Bepaalt welke extra gegevensvelden zaken van dit type moeten vastleggen.

| Aspect | Beslissing | Onderbouwing |
|--------|----------|-----------|
| **Schema.org-type** | `schema:PropertyValueSpecification` | Definieert verwachte waarden van eigenschappen |
| **ZGW-equivalent** | `Eigenschap` (Catalogi API) | Eigen eigenschappen per zaaktype |

**Kerneigenschappen**:

| Eigenschap | Type | Bron | ZGW-mapping | Verplicht |
|----------|------|--------|-------------|----------|
| `name` | string | `schema:name` | `eigenschapnaam` | Ja |
| `definition` | string | `schema:description` | `definitie` | Ja |
| `caseType` | referentie | Bovenliggend zaaktype | `zaaktype` | Ja |
| `format` | enum: text, number, date, datetime |: | `formaat` | Ja |
| `maxLength` | integer |: | `lengte` | Nee |
| `allowedValues` | string[] |: | `waardenverzameling` | Nee |
| `requiredAtStatus` | referentie | Status waarop dit ingevuld moet zijn | `statustype` | Nee |

#### Documenttype

Een configureerbare definitie van een documenttype, gekoppeld aan een zaaktype. Bepaalt welke documenttypen worden verwacht.

| Aspect | Beslissing | Onderbouwing |
|--------|----------|-----------|
| **Schema.org-type** | `schema:DigitalDocument` | Definitie van een documenttype |
| **ZGW-equivalent** | `InformatieObjectType` + `ZaakTypeInformatieObjectType` | Eisen aan documenttypen |

**Kerneigenschappen**:

| Eigenschap | Type | Bron | ZGW-mapping | Verplicht |
|----------|------|--------|-------------|----------|
| `name` | string | `schema:name` | `omschrijving` | Ja |
| `category` | string |: | `informatieobjectcategorie` | Ja |
| `caseType` | referentie | Bovenliggend zaaktype | `zaaktype` (via koppeltabel) | Ja |
| `direction` | enum: incoming, internal, outgoing |: | `richting` | Ja |
| `order` | integer |: | `volgnummer` | Ja |
| `confidentiality` | enum |: | `vertrouwelijkheidaanduiding` | Nee |
| `requiredAtStatus` | referentie | Status die dit document vereist | `statustype` | Nee |

#### Besluittype

Een configureerbare definitie van een besluittype, gekoppeld aan een zaaktype.

| Aspect | Beslissing | Onderbouwing |
|--------|----------|-----------|
| **Schema.org-type** | Definitie van `schema:ChooseAction` | Specificatie van een besluittype |
| **ZGW-equivalent** | `BesluitType` (Catalogi API) | Typen bestuursrechtelijke besluiten |

**Kerneigenschappen**:

| Eigenschap | Type | Bron | ZGW-mapping | Verplicht |
|----------|------|--------|-------------|----------|
| `name` | string | `schema:name` | `omschrijving` | Ja |
| `description` | string | `schema:description` | `toelichting` | Nee |
| `category` | string |: | `besluitcategorie` | Nee |
| `objectionPeriod` | duur (ISO 8601) |: | `reactietermijn` | Nee |
| `publicationRequired` | boolean |: | `publicatie_indicatie` | Ja |
| `publicationPeriod` | duur (ISO 8601) |: | `publicatietermijn` | Nee |

#### Zaak

Een zaak is een samenhangende hoeveelheid werk met een vaste levenscyclus, een aanleiding en een resultaat. Zaken vallen onder een zaaktype.

| Aspect | Beslissing | Onderbouwing |
|--------|----------|-----------|
| **CMMN-concept** | `CasePlanModel` / zaakinstantie | Kernconcept van CMMN: een zaak met een plan |
| **Schema.org-type** | `schema:Project` | "Een onderneming die is gepland om een bepaald doel te bereiken" |
| **ZGW-mapping** | `Zaak` | Directe mapping voor compatibiliteit met de Nederlandse API |

**Kerneigenschappen** (internationaal → ZGW-mapping):

| Eigenschap | Type | Bron CMMN/Schema.org | ZGW-mapping | Verplicht |
|----------|------|----------------------|-------------|----------|
| `title` | string | `schema:name` | `omschrijving` | Ja |
| `description` | string | `schema:description` | `toelichting` | Nee |
| `identifier` | string | `schema:identifier` | `identificatie` | Automatisch |
| `caseType` | referentie | CMMN CaseDefinition | `zaaktype` | Ja |
| `status` | referentie | Levenscyclus van CMMN PlanItem | `status` (URL-referentie) | Ja |
| `result` | referentie | Uitkomst van de CMMN-zaak | `resultaat` (URL-referentie) | Nee |
| `startDate` | datum | `schema:startDate` | `startdatum` | Ja |
| `endDate` | datum | `schema:endDate` | `einddatum` | Nee |
| `plannedEndDate` | datum |: | `einddatumGepland` | Nee |
| `deadline` | datum |: | `uiterlijkeEinddatumAfdoening` | Automatisch (uit caseType) |
| `confidentiality` | enum |: | `vertrouwelijkheidaanduiding` | Nee (standaard uit caseType) |
| `assignee` | string | CMMN HumanTask.assignee |: | Nee |
| `priority` | enum | `schema:priority` |: | Nee |
| `parentCase` | referentie | CMMN CaseTask (deelzaak) | `hoofdzaak` | Nee |
| `relatedCases` | array |: | `relevanteAndereZaken` | Nee |
| `geometry` | GeoJSON | `schema:geo` | `zaakgeometrie` | Nee |

**Gedragsregels van het zaaktype voor zaken**:
- `deadline` wordt automatisch berekend: `startDate` + `caseType.processingDeadline`
- `confidentiality` krijgt standaard de waarde van `caseType.confidentiality`
- Alleen statustypen die aan het zaaktype zijn gekoppeld, zijn toegestaan
- Alleen roltypen die aan het zaaktype zijn gekoppeld, zijn toegestaan
- Aan eigenschapsdefinities van het zaaktype moet zijn voldaan voordat de zaak de statussen bereikt waarvoor ze verplicht zijn
- Documenttypen van het zaaktype bepalen welke documenten worden verwacht

#### Taak

Een werkitem binnen een zaak.

| Aspect | Beslissing | Onderbouwing |
|--------|----------|-----------|
| **CMMN-concept** | `HumanTask` | Het primaire taaktype van CMMN |
| **Schema.org-type** | `schema:Action` | Met `actionStatus` voor de levenscyclus |

**Kerneigenschappen**:

| Eigenschap | Type | Bron CMMN/Schema.org | Verplicht |
|----------|------|----------------------|----------|
| `title` | string | `schema:name` | Ja |
| `description` | string | `schema:description` | Nee |
| `status` | enum | Toestanden van CMMN PlanItem: available, active, completed, terminated | Ja |
| `assignee` | string | CMMN assignee | Nee |
| `case` | referentie | Bovenliggende CMMN-zaak | Ja |
| `dueDate` | datetime | `schema:endTime` | Nee |
| `priority` | enum | `schema:priority` | Nee |
| `completedDate` | datetime | `schema:endTime` | Nee |

**Statuswaarden van taken** (uit de levenscyclus van CMMN PlanItem):

| Status | CMMN-toestand | Omschrijving |
|--------|-----------|-------------|
| `available` | Available | De taak kan worden gestart |
| `active` | Active | Er wordt aan de taak gewerkt |
| `completed` | Completed | De taak is met succes afgerond |
| `terminated` | Terminated | De taak is gestopt voordat ze klaar was |
| `disabled` | Disabled | De taak is niet van toepassing |

#### Rol

De relatie tussen een persoon of organisatie en een zaak.

**Kerneigenschappen**:

| Eigenschap | Type | Bron Schema.org | ZGW-mapping | Verplicht |
|----------|------|------------------|-------------|----------|
| `name` | string | `schema:roleName` | `omschrijving` | Ja |
| `description` | string | `schema:description` | `roltoelichting` | Nee |
| `roleType` | referentie |: | `omschrijvingGeneriek` (via RoleType) | Ja |
| `case` | referentie |: | `zaak` | Ja |
| `participant` | string (gebruikers-UID of contactreferentie) | `schema:agent` | `betrokkene` | Ja |

#### Resultaat

De uitkomst van een zaak.

**Kerneigenschappen**:

| Eigenschap | Type | Bron | Verplicht |
|----------|------|--------|----------|
| `name` | string | `schema:name` | Ja |
| `description` | string | `schema:description` | Nee |
| `case` | referentie | Bovenliggende zaak | Ja |
| `resultType` | referentie | Definitie van ResultType | Ja |

#### Besluit

Een formeel besluit dat op een zaak is genomen.

**Kerneigenschappen**:

| Eigenschap | Type | Bron Schema.org | ZGW-mapping | Verplicht |
|----------|------|------------------|-------------|----------|
| `title` | string | `schema:name` |: | Ja |
| `description` | string | `schema:description` | `toelichting` | Nee |
| `case` | referentie |: | `zaak` | Nee |
| `decisionType` | referentie |: | `besluittype` | Nee |
| `decidedBy` | string | `schema:agent` |: | Nee |
| `decidedAt` | datetime | `schema:endTime` | `datum` | Nee |
| `effectiveDate` | datum | `schema:startTime` | `ingangsdatum` | Nee |
| `expiryDate` | datum | `schema:endTime` | `vervaldatum` | Nee |

### 3.3 Overzicht van het zaaktypesysteem

Het zaaktypesysteem vormt een hiërarchie waarin CaseType de centrale configuratie-entiteit is die alle gerelateerde typedefinities aanstuurt:

```
CaseType
├── StatusType[]        : Allowed lifecycle phases (ordered)
├── ResultType[]        : Allowed outcomes (with archival rules)
├── RoleType[]          : Allowed participant roles
├── PropertyDefinition[]: Required custom data fields
├── DocumentType[]      : Required document types
├── DecisionType[]      : Allowed decision types
└── subCaseTypes[]      : Allowed sub-case types
```

**Gedragsregels**:

| Regel | Hoe | ZGW-referentie |
|---------|-----|---------------|
| **Toegestane statussen** | StatusTypes gekoppeld aan CaseType, gesorteerd op `order` | StatusType → ZaakType FK |
| **Statusovergangen** | Alleen opeenvolgende voortgang door de gesorteerde statussen | Volgorde van `statustypevolgnummer` |
| **Verplichte velden per status** | PropertyDefinition met een referentie `requiredAtStatus` | Eigenschap → StatusType FK |
| **Verplichte documenten per status** | DocumentType met een referentie `requiredAtStatus` | ZaakTypeInformatieObjectType → StatusType FK |
| **Behandeltermijn** | Automatisch berekend: `case.startDate` + `caseType.processingDeadline` | `doorlooptijd_behandeling` |
| **Opschorting/verlenging** | Geregeld door `suspensionAllowed` en `extensionAllowed` | `opschorting_en_aanhouding_mogelijk`, `verlenging_mogelijk` |
| **Standaard vertrouwelijkheid** | Zaken erven `caseType.confidentiality` | `vertrouwelijkheidaanduiding` |
| **Archivering per resultaat** | ResultType bepaalt de archiefactie en de bewaartermijn | `archiefnominatie`, `archiefactietermijn` |
| **Levenscyclus concept/gepubliceerd** | CaseType heeft `isDraft`; met een concepttype kun je geen zaken aanmaken | `concept` |
| **Geldigheidsperiode** | CaseType heeft `validFrom` / `validUntil` | `datum_begin_geldigheid`, `datum_einde_geldigheid` |

### 3.4 Mijn werk (werkvoorraad)

Een overzicht van de werklast over entiteiten heen, met alle items die aan de huidige gebruiker zijn toegewezen. Er is geen nieuwe entiteit nodig: dit is een aggregatiepatroon in de frontend.

**Hoe het werkt**:
- Vraag zaken op met `assignee == currentUser` en een status die niet de eindstatus is
- Vraag taken op met `assignee == currentUser` en status `available` of `active`
- Neem eventueel leads en verzoeken uit Pipelinq mee (`assignedTo == currentUser`)
- Voeg samen, sorteer op prioriteit en daarna op uiterste datum, en toon als één lijst met kaarten

**Verplichte velden voor Mijn werk** (al aanwezig op de entiteiten Case, Task en die van Pipelinq):

| Veld | Zaak | Taak | Pipelinq-lead | Pipelinq-verzoek |
|-------|------|------|--------------|-----------------|
| `assignee` / `assignedTo` | Ja | Ja | Ja | Ja |
| `priority` | Ja | Ja | Ja | Ja |
| `deadline` / `dueDate` | Ja | Ja | Ja |: |
| `status` | Ja | Ja | (via fase) | Ja |
| Label van het entiteittype | "Case" | "Task" | "Lead" | "Request" |

### 3.5 Relatie met Pipelinq

Dossiq ontvangt zaken uit Pipelinq via de stroom **verzoek-naar-zaak** (request-to-case):

```
Pipelinq (CRM)                    Dossiq (Case Management)
┌──────────────┐                  ┌──────────────┐
│   Client     │                  │    Case       │
│   Contact    │──── Request ────>│    Task       │
│   Lead       │   (verzoek)     │    Status     │
│   Pipeline   │                  │    Role       │
└──────────────┘                  │    Result     │
                                  │    Decision   │
                                  │    CaseType   │
                                  └──────────────┘
```

Als een Pipelinq-verzoek wordt omgezet in een zaak:
- wordt de aanvragende klant als `Role` (type: `initiator`) aan de zaak gekoppeld
- wordt de omschrijving van het verzoek de omschrijving van de zaak
- bepaalt de categorie van het verzoek mee welk zaaktype wordt gekozen
- bepaalt het zaaktype de eerste status, de termijn en de verplichte velden

### 3.6 Beheerinstellingen

Dossiq biedt een **beheerpaneel in de Nextcloud-instellingen** voor de configuratie van zaaktypen en algemene app-instellingen. Configuratieobjecten worden opgeslagen in OpenRegister.

**Instelbaar door de beheerder**:

| Instelling | Type | Omschrijving |
|---------|------|-------------|
| Beheer van zaaktypen | CRUD | Zaaktypen aanmaken, bewerken, publiceren en versioneren |
| Beheer van statustypen | CRUD | Statustypen per zaaktype aanmaken, bewerken en herordenen |
| Beheer van resultaattypen | CRUD | Resultaattypen met archiefregels per zaaktype definiëren |
| Beheer van roltypen | CRUD | Toegestane rollen per zaaktype definiëren |
| Eigenschapsdefinities | CRUD | Eigen velden per zaaktype definiëren |
| Definities van documenttypen | CRUD | Verplichte documenttypen per zaaktype definiëren |
| Beheer van besluittypen | CRUD | Besluittypen definiëren |
| Vertrouwelijkheidsniveaus | Weergave | Zichtbaarheid van de vertrouwelijkheidsopties aanpassen |
| Standaardzaaktype | Keuze | Welk zaaktype standaard wordt gebruikt |

### 3.7 Integratiestrategie voor Nextcloud

**Principe: hergebruik native Nextcloud-objecten waar mogelijk, verwijs ernaar op ID en dupliceer niets.**

OpenRegister-objecten bewaren zaakspecifieke velden plus **foreign keys** (vCard-UID, UID van een agenda-afspraak, bestands-ID, gebruikers-UID, Talk-token) die verwijzen naar native Nextcloud-entiteiten.

#### HERGEBRUIKEN uit Nextcloud

| Functie | OCP-interface | Wat we hergebruiken | Hoe |
|---------|--------------|---------------|-----|
| **Agenda** | `OCP\Calendar\IManager` | Termijnen van zaken, uiterste datums van taken, zittingsdatums | Maak een VEVENT voor termijnen en een VTODO voor taken. Verwijs op event-UID. Stel termijnen van zaken beschikbaar via `ICalendarProvider`. |
| **Contacten** | `OCP\Contacts\IManager` | Betrokkenen bij de zaak (initiator, belanghebbende) | Verwijs naar personen op vCard-UID. Zoek via `IManager::search()`. |
| **Gebruikers** | `OCP\IUserManager` | Behandelaars, coördinatoren en toegewezen medewerkers van zaken | Verwijs op gebruikers-UID. Gebruik voor authenticatie en autorisatie. |
| **Bestanden** | `OCP\Files\IRootFolder` | Documenten, bewijsstukken en bijlagen van zaken | Verwijs op Nextcloud-bestands-ID. Los op via `IRootFolder->getById()`. |
| **Activiteit** | `OCP\Activity\IManager` | Audittrail en activiteitentijdlijn van de zaak | Publiceer events ("Case opened", "Status changed", "Decision made"). Implementeer `IProvider`. |
| **Talk** | `OCP\Talk\IBroker` | Discussies per zaak | Maak per zaak een gesprek aan. Sla het token op in OpenRegister. |
| **Reacties** | `OCP\Comments\ICommentsManager` | Notities bij zaken, taken en besluiten | Koppel reacties met objectType + objectId. |
| **Systeemtags** | `OCP\SystemTag\ISystemTagObjectMapper` | Zaakdocumenten categoriseren en kruislings verwijzen | Tag bestanden met zaakreferenties. |

#### Deck NIET hergebruiken

Deck is beoordeeld, maar is **niet geschikt** voor het beheer van zaaktaken:
- Geen OCP-interfaces op PHP-niveau (alleen een REST-API)
- Het model Board/Stack/Card past slecht bij de levenscyclus van een zaak
- Zaaktaken hebben referenties naar de bovenliggende zaak nodig, CMMN-levenscyclustoestanden en toewijzing op basis van rollen
- **Besluit**: bouw zaaktaken in OpenRegister, met optionele synchronisatie naar CalDAV VTODO voor native taakintegratie

#### BOUWEN in OpenRegister (zaakspecifiek)

| Wat | Waarom niet hergebruiken |
|------|---------------|
| **Zaaktypen** | Domeinspecifieke gedragsconfiguratie zonder equivalent in Nextcloud |
| **Status-, resultaat-, rol-, besluit-, document- en eigenschapstypen** | Definities per zaaktype die het gedrag van zaken bepalen |
| **Zaken** | Domeinspecifieke levenscyclus, typesysteem, vertrouwelijkheid, archiefregels |
| **Taken** | CMMN-levenscyclustoestanden, koppeling aan de bovenliggende zaak, toewijzing op basis van rollen |
| **Rollen** | Zaakspecifieke roltoewijzingen (initiator, behandelaar, adviseur, beslisser) |
| **Resultaten** | Classificatie van de uitkomst van de zaak, archiefregime |
| **Besluiten** | Formele besluiten met ingangs- en vervaldatum, besluittype |

#### Belangrijkste OCP-interfaces

```php
// Calendar - create task deadlines
$calendarManager = \OCP\Server::get(\OCP\Calendar\IManager::class);
$builder = $calendarManager->createEventBuilder(); // NC 31+
$builder->setSummary('Deadline: Case #456')->setStartDate($deadline);

// Contacts - look up case participants
$contactsManager = \OCP\Server::get(\OCP\Contacts\IManager::class);
$results = $contactsManager->search($name, ['FN', 'EMAIL']);

// Activity - publish case events (audit trail)
$activityManager = \OCP\Server::get(\OCP\Activity\IManager::class);
$event = $activityManager->generateEvent();
$event->setApp('dossiq')->setType('case_status_change')
      ->setSubject('Case status changed to {status}', ['status' => $newStatus])
      ->setObject('case', $caseId, $caseTitle);
$activityManager->publish($event);

// Files - resolve case documents
$rootFolder = \OCP\Server::get(\OCP\Files\IRootFolder::class);
$files = $rootFolder->getById($documentId);

// Talk - per-case discussion
$broker = \OCP\Server::get(\OCP\Talk\IBroker::class);
$conversation = $broker->createConversation('Case: ' . $caseTitle, $participantIds);
```

## 4. Configuratie van OpenRegister

### Register

| Veld | Waarde |
|-------|-------|
| Naam | `dossiq` |
| Slug | `dossiq` |
| Omschrijving | Register voor zaakgericht werken |

### Schemadefinities

Schema's MOETEN worden gedefinieerd in `lib/Settings/dossiq_register.json` in het formaat OpenAPI 3.0.0, volgens het patroon van opencatalogi en softwarecatalog.

**Schema's**:
- `caseType`: definitie van een zaaktype (CMMN CaseDefinition)
- `statusType`: statustype per zaaktype (CMMN Milestone)
- `resultType`: resultaattype per zaaktype (met archiefregels)
- `roleType`: roltype per zaaktype (schema:Role)
- `propertyDefinition`: definitie van een eigen veld (schema:PropertyValueSpecification)
- `documentType`: eis voor een documenttype (schema:DigitalDocument)
- `decisionType`: definitie van een besluittype (schema:ChooseAction)
- `case`: zaakinstantie (schema:Project)
- `task`: taak binnen een zaak (schema:Action)
- `role`: roltoewijzing op een zaak (schema:Role-instantie)
- `result`: uitkomst van de zaak (schema:Action.result)
- `decision`: formeel besluit (schema:ChooseAction-instantie)

De configuratie wordt geïmporteerd via `ConfigurationService::importFromApp()` in de repair-stap.

## 5. ZGW API-mappinglaag

Als Dossiq een ZGW-compatibele API aanbiedt (toekomstig werk), is de mapping als volgt:

| Dossiq-object | ZGW-resource | ZGW API |
|----------------|-------------|---------|
| CaseType | ZaakType | Catalogi API 1.3.x |
| StatusType | StatusType | Catalogi API |
| ResultType | ResultaatType | Catalogi API |
| RoleType | RolType | Catalogi API |
| PropertyDefinition | Eigenschap | Catalogi API |
| DocumentType | InformatieObjectType | Catalogi API |
| DecisionType | BesluitType | Catalogi API |
| Case | Zaak | Zaken API 1.5.x |
| (statusinstantie) | Status | Zaken API |
| Result | Resultaat | Zaken API |
| Role | Rol | Zaken API |
| Decision | Besluit | Besluiten API 1.0.x |

De mappings op veldniveau staan per entiteit in sectie 3.2 hierboven.

## 5a. Observability (health en metrics)

De endpoints `GET /apps/dossiq/api/health` en `GET /apps/dossiq/api/metrics` van Dossiq
draaien declaratief op de **observability-engine van AppHost in OpenRegister**
(ADR-040). De handgeschreven `HealthController` en `MetricsController` zijn
verwijderd. De endpoints zijn aliassen van de controllers `GenericHealth#index` /
`GenericMetrics#index` van de engine en worden aangestuurd door het blok `observability` in
`src/manifest.json`. URL's, routenamen, namen/typen/HELP-teksten/labels van metrics
en het 200/503-contract uit ADR-006 zijn ongewijzigd.

- **Healthchecks**: `database` (kritiek), `openregister` (kritiek), `filesystem`
  (gedegradeerd), onder `statusCodePolicy: adr006`. De health-JSON bevat nu ook
  een veld `app` (toegevoegd door de engine).
- **Metrics**: `dossiq_cases_total{status,case_type}`, `dossiq_cases_overdue_total`
  en `dossiq_cases_created_today`, gedeclareerd als overdraagbare `objectCount`-descriptors
  op register `dossiq`, schema `case`. De impliciete gauges
  `dossiq_info` / `dossiq_up` komen van de engine. Een `cacheTtl` per metric
  (30s / 60s) via de gedistribueerde cache vervangt de vroegere
  APCu-cache in de controller (dezelfde TTL's, nu gedeeld tussen PHP-workers).
- **Geen taakmetrics.** `dossiq_tasks_total` en `dossiq_tasks_overdue_total`
  zijn verwijderd samen met het schema `caseTask` (remove-casetask). Een `objectCount`-descriptor
  telt objecten in het register, en taken staan nu in de taakengine van OpenRegister,
  buiten het register. Een teller over een verwijderd schema geeft voor altijd 0.
  OpenRegister exporteert zelf het aantal taken (openregister#3597). Laat een
  dashboard of alert dat de oude reeksen las daarnaar verwijzen.

**Opmerking voor beheerders**: het opzoeken van het schema is nu gekoppeld aan de schemaslug in OpenRegister
(`case`; `task` tot remove-casetask) in plaats van aan een SQL-match op de titel. De waarden van de metrics
zijn gelijk aan die van de vroegere exacte query `s.title = 'Case'` / `'Task'`. Als een
oudere installatie de eerdere variant `title LIKE '%aak%'` / `'%taak%'` draaide,
corrigeren de reeksen `dossiq_cases_*` / `dossiq_tasks_*` zich naar het werkelijke aantal
zaak- en taakobjecten. Controleer na de upgrade dashboards en alerts die op deze reeksen zijn gebaseerd.

## 6. Open onderzoeksvragen

1. ~~**Hergebruik van Nextcloud Deck**~~: **OPGELOST**: Deck is niet geschikt. Geen PHP-API, het model past niet bij de levenscyclus van een zaak.

2. ~~**Zaaktypesysteem**~~: **OPGELOST**: zaaktypen zijn een kernfunctie met volledige gedragsregels, gemodelleerd naar ZGW ZaakType maar met internationale terminologie.

3. **CMMN-runtime**: moet Dossiq de runtime-semantiek van CMMN implementeren (sentries, entry- en exitcriteria) of het eenvoudigere statusgebaseerde verloop houden? Huidige beslissing: begin met een geordende statusvoortgang en voeg CMMN-functies toe als dat nodig is.

4. **Archivering**: ZGW heeft gedetailleerde archiefregels. Het zaaktypesysteem bevat nu archiefconfiguratie per resultaat (`archiveAction`, `retentionPeriod`, `retentionDateSource`). Handhaving van archivering tijdens runtime is uitgesteld tot er nalevingseisen ontstaan.

5. **DMN voor besluiten**: moet Dossiq DMN-beslistabellen ondersteunen voor geautomatiseerde beslislogica? Dat is ambitieus, maar past bij de "Triple Crown" van OMG (BPMN + CMMN + DMN). Uitgesteld.

6. **Versiebeheer van zaaktypen**: ZGW ondersteunt versies van zaaktypen (nieuwe versies bij wijzigingen). Moet Dossiq versieketens implementeren? Huidige beslissing: `validFrom`/`validUntil` voor geldigheidsperioden, expliciet versiebeheer is uitgesteld.

7. **Mijn werk over apps heen**: moet het overzicht Mijn werk in Dossiq ook leads en verzoeken uit Pipelinq tonen? Daarvoor zijn API-aanroepen tussen apps nodig of een gedeelde dashboardwidget.

## 7. Referenties

### Primaire standaarden (internationaal)
- [CMMN 1.1 (OMG)](https://www.omg.org/spec/CMMN/1.1/About-CMMN): Case Management Model and Notation
- [BPMN 2.0 (OMG)](https://www.omg.org/spec/BPMN/2.0.2/): Business Process Model and Notation
- [DMN (OMG)](https://www.omg.org/dmn/): Decision Model and Notation
- [Schema.org](https://schema.org/): vocabulaire voor linked data

### Gebruikte Schema.org-typen
- [schema:Project](https://schema.org/Project): zaak
- [schema:Action](https://schema.org/Action): taak (met ActionStatusType)
- [schema:Role](https://schema.org/Role): rol van een betrokkene bij de zaak
- [schema:ChooseAction](https://schema.org/ChooseAction): besluit
- [schema:PropertyValueSpecification](https://schema.org/PropertyValueSpecification): definitie van een eigen veld
- [schema:DigitalDocument](https://schema.org/DigitalDocument): documenttype
- [schema:identifier](https://schema.org/identifier): unieke identificatoren

### Nederlandse standaarden (API-mappinglaag)
- [ZGW API-standaarden](https://vng-realisatie.github.io/gemma-zaken/standaard/): API's voor Zaken, Besluiten, Catalogi en Documenten
- [ZGW Catalogi API](https://vng-realisatie.github.io/gemma-zaken/standaard/catalogi/index): definities van zaaktypen (ZaakType, StatusType, enz.)
- [RGBZ](https://vng-realisatie.github.io/RGBZ/): informatiemodel voor ZGW
- [GEMMA Online](https://www.gemmaonline.nl/): Nederlandse gemeentelijke architectuur

### Referenties uit de praktijk
- [OpenZaak](https://github.com/open-zaak/open-zaak): referentie-implementatie van ZGW (bron van het ZaakType-model)
- [Valtimo](https://docs.valtimo.nl/): platform voor zaakgericht werken met ZGW-integratie
- [Flowable CMMN](https://www.flowable.com/open-source/docs/cmmn/ch06-cmmn): referentie voor een CMMN-engine
- [Camunda CMMN Patterns via BPMN](https://camunda.com/blog/2023/07/cmmn-patterns-bpmn/): pragmatische aanpak van CMMN

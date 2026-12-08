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


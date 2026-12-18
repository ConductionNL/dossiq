# Beheer

Beheerpaneel in Nextcloud voor het beheer van zaaktypen, plus de basisintegratie met OpenRegister die alle zaakgegevens opslaat.

## Specs

- `openspec/specs/admin-settings/spec.md`
- `openspec/specs/openregister-integration/spec.md`

## Functies

### Beheerpaneel in Nextcloud (MVP)

Dossiq registreert een instellingensectie in het beheerpaneel van Nextcloud voor de configuratie van zaaktypen.

### Lijstweergave van zaaktypen (MVP)

Het beheerpaneel toont alle zaaktypen in een lijst met:

- Titel, status (concept/gepubliceerd), geldigheidsperiode
- Doorklikken naar de detail- en bewerkweergave
- Actie om een nieuw zaaktype aan te maken

### Detail- en bewerkweergave van een zaaktype (MVP)

Interface met tabbladen om een zaaktype volledig te bewerken:

- **Tabblad Algemeen**: titel, beschrijving, doorlooptijd, geldigheidsdata
- **Tabblad Statussen**: beheer van statustypen (toevoegen, herordenen, bewerken, verwijderen)

### Standaardzaaktype kiezen (MVP)

Eén zaaktype kun je als standaard markeren. Het is dan vooraf geselecteerd als je een nieuwe zaak aanmaakt.

### Zaaktype publiceren (MVP)

Zet een zaaktype van concept naar gepubliceerd, zodat je er zaken mee kunt aanmaken. Voor het publiceren wordt gecontroleerd of het zaaktype volledig is.

### Gepland (V1): extra beheertabbladen

Extra tabbladen voor de configuratie van een zaaktype:

- **Tabblad Resultaten**: beheer van resultaattypen (met archiefregels)
- **Tabblad Rollen**: beheer van roltypen (met koppeling naar generieke rollen)
- **Tabblad Eigenschappen**: definities van eigen velden (met type en validatie)
- **Tabblad Documenten**: beheer van documenttypen (met richting)

### Integratie met OpenRegister (MVP)

Dossiq heeft geen eigen databasetabellen: alle gegevens staan als OpenRegister-objecten in het register `dossiq`, met 12 schema's:

**Configuratieschema's (beheerd door de beheerder):**
- `caseType`: configuratie van het gedrag van een zaak
- `statusType`: toegestane statussen per zaaktype
- `resultType`: resultaattypen met archiefregels
- `roleType`: definities van deelnemersrollen
- `propertyDefinition`: definities van eigen velden
- `documentType`: verplichte documenttypen
- `decisionType`: definities van besluittypen

**Instantieschema's (aangemaakt door gebruikers):**
- `case`: zaakrecords
- `task`: taken
- `role`: toewijzingen van deelnemers
- `result`: resultaten van zaken
- `decision`: formele besluiten

### Automatische configuratie bij installatie (MVP)

De repair-stap importeert automatisch de registerconfiguratie, controleert of OpenRegister beschikbaar is (en slaat netjes over als het niet is geïnstalleerd) en richt standaardzaaktypen in.

### Pinia-storepatroon (MVP)

Eigen Pinia-stores voor elk van de 12 entiteittypen, met getypeerde CRUD-bewerkingen, foutafhandeling, paginering en caching.

### Foutafhandeling (MVP)

Uitgebreide foutafhandeling:

- Gestructureerde fouten met onderscheid naar HTTP-status (404, 403, 422, 500)
- Validatiefouten uitlezen, met terugkoppeling per veld
- Netwerkfouten herkennen, met ondersteuning voor opnieuw proberen
- Foutmeldingen als toast en in de pagina zelf

### Verwijzingen tussen entiteiten (MVP)

Verwijzingen op basis van UUID tussen entiteiten (bijvoorbeeld zaak → zaaktype, taak → zaak, rol → zaak), met resolutie en detectie van verweesde verwijzingen.

### Integratie met RBAC (MVP)

Alle toegang tot gegevens volgt het rolgebaseerde toegangsbeheer van OpenRegister.

### Audittrail (MVP)

OpenRegister houdt automatisch alle wijzigingen aan objecten bij.

### Gepland (V1)

- Cascadegedrag (bijvoorbeeld: een zaaktype verwijderen raakt zijn subtypen)
- Ondersteuning voor thema's van NL Design System
- Gerelateerde entiteiten direct mee laden (eager loading)

### Gepland (Enterprise)

- Toegangsbeheer per veld
- Archiefbeheer (Archiefwet)
- Bewaarbeleid voor gegevens

# GIS-integratie

Geografische functionaliteit in Dossiq: locaties op zaken, kaartlagen, een geo-viewer en een externe WFS-bron voor zaaklocaties. Deze pagina beschrijft het gebruik vanuit het perspectief van behandelaar, beheerder en manager, en sluit af met een paragraaf over externe integratie en probleemoplossing.

> **Specs:** `openspec/changes/gis-integration/proposal.md`, `openspec/changes/gis-integration/design.md`
> **Schema's:** `case.geometry`, `mapLayer` (zie [ADR-000](https://github.com/ConductionNL/dossiq/blob/development/openspec/architecture/adr-000-data-model.md))
> **Status:** in opbouw. Frontendcomponenten en het WFS-endpoint worden geleverd in opvolgende iteraties van `gis-integration`.

## Overzicht

Dossiq biedt vier GIS-bouwstenen:

1. **Locatie op een zaak**: koppel een punt of polygoon aan elke zaak via adres, perceel of kaartklik.
2. **Geo-viewer**: ingebouwde kaart in het zaakdetail met configureerbare achtergrondlagen (luchtfoto, kadaster, bestemmingsplan).
3. **Zaken op de kaart**: overzichtskaart met alle zaken, filterbaar op zaaktype en status.
4. **Zaken als WFS-bron**: `/wfs/cases` endpoint, zodat externe GIS-applicaties (QGIS, ArcGIS) zaaklocaties als laag kunnen tonen.

Alle achtergrondlagen worden via de standaard PDOK-services (Locatieserver, BAG, BRK, WMS/WFS) opgehaald. Dossiq hoeft daarvoor geen externe credentials te beheren.

## Gebruikersgids: een locatie zetten op een zaak

Op het zaakdetail vind je het paneel **Locatie**. Daar zijn vier manieren om een locatie vast te leggen.

### Adres zoeken

1. Typ in het zoekveld een (deel van een) adres, bijvoorbeeld `Marktplein 12, Utrecht`.
2. De autocomplete laat suggesties zien uit de PDOK Locatieserver (BAG).
3. Klik een suggestie aan. De kaart centreert op het adres; de zaak krijgt een puntgeometrie (lon/lat) met `addressId` uit BAG.

### Perceel selecteren

1. Klik op de tab **Perceel** in het locatiepaneel.
2. Voer een kadastraal perceelnummer in (bijvoorbeeld `UTR00A12345`) of klik op een perceel in de kaart. Dossiq haalt de perceelgrens op via PDOK/BRK en slaat de polygoon op in `case.geometry`.

### Op de kaart prikken

1. Klik op **Prikken op de kaart**.
2. Sleep en zoom de kaart naar de juiste positie en klik. Dossiq slaat de coördinaten (EPSG:4326) op en voert, indien beschikbaar, een reverse geocode uit om het dichtstbijzijnde adres erbij te zetten.

### Vrije locatie

Voor locaties zonder BAG-adres (veldwegen, sloten, evenemententerreinen) is er **Vrije locatie**: vul een tekstuele omschrijving en optioneel GPS-coördinaten in. De vrije tekst wordt gebruikt voor zoeken, de coördinaten voor weergave op de overzichtskaart.

### Locatie wijzigen of verwijderen

- Gebruik **Aanpassen** om de selectiemethode opnieuw te kiezen.
- Gebruik **Locatie verwijderen** om `case.geometry` leeg te maken. Dit wordt in de audit trail vastgelegd.

## Beheerdersgids: kaartlagen configureren

Dossiq kan willekeurige WMS-, WFS-, tile- en GeoJSON-lagen tonen. Beheerders configureren deze lagen onder **Instellingen → Dossiq → Kaartlagen**.

### Een laag toevoegen

1. Open **Instellingen → Dossiq → Kaartlagen**.
2. Klik op **Laag toevoegen** en kies een type:
    - **Tile**: XYZ-tegels (bijvoorbeeld OpenStreetMap, PDOK-luchtfoto).
    - **WMS**: Web Map Service (kadasterkaarten, bestemmingsplan).
    - **WFS**: Web Feature Service (vectorlagen).
    - **GeoJSON**: statisch GeoJSON-bestand of remote URL.
3. Vul in:
    - **Naam** (verplicht): getoond in de laagselectie van de geo-viewer.
    - **URL** (verplicht): het tile- of service-endpoint.
    - **Layer / typeName**: alleen voor WMS/WFS.
    - **Attributie**: bronvermelding die in de kaartrand wordt getoond (bijvoorbeeld `© Kadaster / PDOK`).
    - **Standaard aan**: staat de laag standaard aan voor nieuwe gebruikers?
    - **Zichtbaar in lijst**: verbergt de laag in de gebruikersselector zonder hem te verwijderen.
4. Klik op **Opslaan**. De laag verschijnt direct in de geo-viewer.

### Aanbevolen PDOK-lagen

| Naam | Type | URL | Layer |
|------|------|-----|-------|
| BRT achtergrond | tile | `https://service.pdok.nl/brt/achtergrondkaart/wmts/v2_0/standaard/EPSG:28992/{z}/{x}/{y}.png` | — |
| Luchtfoto actueel | wms | `https://service.pdok.nl/hwh/luchtfotorgb/wms/v1_0` | `Actueel_orthoHR` |
| Kadastrale kaart | wms | `https://service.pdok.nl/kadaster/kadastralekaart/wms/v5_0` | `Perceel` |
| Bestemmingsplan (RO Online) | wms | `https://service.pdok.nl/ruimtelijkeplannen/ro-online/wms/v2_0` | `Bestemmingsplan` |

### Laag verwijderen of uitschakelen

- **Uitschakelen** (zichtbaar = uit): de laag verdwijnt uit de selector, maar bestaande verwijzingen blijven werken.
- **Verwijderen**: de laag wordt definitief uit de configuratie gehaald. Gebruikers die deze laag aan hadden staan, vallen terug op de standaardlagen.

## Managersgids: zaken op de kaart

Het overzicht **Zaken op de kaart** (`/cases/map`) toont alle zaken met geometrie als markers.

- **Filter op zaaktype**: toon alleen `omgevingsvergunning`, `handhavingszaak`, enzovoort.
- **Filter op status**: bijvoorbeeld alleen `in behandeling` en `openstaand`.
- **Clustering**: bij een hoog zoomniveau worden nabijgelegen zaken gegroepeerd. Klik op een cluster om in te zoomen.
- **Klik op marker**: opent een pop-up met zaaknummer, titel, status, behandelaar en een link naar het zaakdetail.
- **Export**: exporteer de zichtbare zaken als CSV (inclusief lat/lon) of GeoJSON voor verdere analyse.

De filters zijn deelbaar via URL-parameters (`?type=omgevingsvergunning&status=in_behandeling`), zodat dashboards en signaleringen naar een specifieke kaartweergave kunnen linken.

## Externe integratie: WFS-endpoint

Externe GIS-applicaties kunnen zaken ophalen via `https://<dossiq-host>/index.php/apps/dossiq/wfs/cases`.

- **Protocol:** OGC WFS 2.0 (`GetCapabilities`, `DescribeFeatureType`, `GetFeature`).
- **Authenticatie:** Bearer-token (Dossiq-gebruiker of app-wachtwoord) of `Basic` auth. Anonieme toegang is uitgeschakeld om lekken van persoonsgegevens (PII) te voorkomen.
- **Velden in `GetFeature`:** `id`, `caseNumber`, `title`, `caseType`, `status`, `geometry`, `createdAt`.
- **CORS:** standaard alleen same-origin. Voor extern gebruik moet de beheerder de toegestane origin toevoegen in **Instellingen → Dossiq → WFS toegang**.

Voorbeeld van een toevoeging in QGIS:

1. Layer → Add Layer → Add WFS Layer → New connection.
2. URL: `https://<dossiq-host>/index.php/apps/dossiq/wfs/cases`.
3. Authentication: Basic, met een Dossiq-gebruiker en app-wachtwoord.
4. Connect, kies feature type `dossiq:cases` en klik op Add.

## Probleemoplossing

| Symptoom | Oorzaak | Oplossing |
|----------|---------|-----------|
| Adres zoeken geeft geen suggesties | PDOK Locatieserver onbereikbaar | Controleer netwerk-egress naar `https://geodata.nationaalgeoregister.nl`. Bij langdurige uitval: meld het zaakteam dat de locatie tijdelijk handmatig met coördinaten moet worden ingevuld. |
| Kaartlaag laadt grijs/leeg | Verkeerde URL of `layer`-naam | Test het endpoint in een browser (`?REQUEST=GetCapabilities`) en vergelijk de `Layer`-namen met de configuratie. |
| Perceel verschijnt niet | BRK-laag toont perceelgrenzen pas vanaf een bepaald zoomniveau | Zoom verder in (≥ niveau 15) of zoek het perceel via het nummer. |
| WFS-export werkt niet vanuit QGIS | CORS of authenticatie | Controleer of de origin in **WFS toegang** staat en of de bearer-token niet verlopen is. |
| Geo-viewer toont oude locatie | Browsercache | Doe een harde refresh (Ctrl-F5). Dossiq stuurt `Cache-Control: no-store` op zaakdetails, maar bundlecaches kunnen blijven hangen. |

## Privacy en BIO

- Zaaklocaties zijn vaak herleidbaar tot personen (een omgevingsvergunning op een woonadres). De WFS-bron is daarom **niet** anoniem benaderbaar.
- Verwijderde zaken verdwijnen direct uit de `GetFeature`-respons; bij zachte verwijdering blijft de geometrie verborgen.
- Logging van WFS-toegang bevat het user-id en het gefilterde feature-id, maar **geen** zaaktitel of -inhoud (BIO 8.3.1).

## Specs

- `openspec/specs/gis-integration/spec.md` (concept, wordt geseed bij merge van change `gis-integration`)
- `openspec/specs/pdok-integration/spec.md`
- `openspec/specs/wms-wfs-layers/spec.md`
- `openspec/specs/case-location/spec.md`
- `openspec/specs/case-map-overview/spec.md`

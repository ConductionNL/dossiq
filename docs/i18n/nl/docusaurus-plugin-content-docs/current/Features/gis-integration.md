# GIS-integratie

**Issue:** #91
**Branch:** `feature/91/gis-integration`
**PR:** #96

> **Gebruikershandleiding:** zie [`docs/gis-integration.md`](../gis-integration.md) voor de Nederlandstalige documentatie voor eindgebruikers, beheerders en managers.

## Overzicht

Voegt functies voor geografische informatiesystemen (GIS) toe aan Dossiq. Behandelaars kunnen zaken op een kaart bekijken, locaties kiezen voor nieuwe zaken en gemeentelijke WMS/WFS-kaartlagen eroverheen leggen. Werkt samen met PDOK (de nationale geodata-infrastructuur van Nederland) en ondersteunt eigen WMS/WFS-lagen.

## Architectuur

### Backend

Twee nieuwe PHP-klassen zorgen voor het veilig doorsturen van GIS-gegevens:

**`lib/Service/GisProxyService`**
- Stuurt WMS/WFS-verzoeken van de frontend door naar externe GIS-diensten
- Toegestane URL's: `pdok.nl` en `kadaster.nl` zijn altijd toegestaan. Andere URL's worden gecontroleerd tegen de ingestelde MapLayer-objecten in OpenRegister
- Caching: gedistribueerde APCu-cache met een TTL van 5 minuten
- Rate limiting: 100 verzoeken per minuut per gebruiker
- GetCapabilities uitlezen: haalt WMS Layer- en WFS FeatureType-elementen uit de XML
- Omzetten van XML naar JSON via SimpleXML

**`lib/Controller/GisProxyController`**
- Endpoint `proxy()`: stuurt WMS/WFS-verzoeken door en geeft een `JSONResponse` terug
- Endpoint `capabilities()`: haalt GetCapabilities op bij een dienst-URL en leest die uit
- Foutcodes: 400 (URL ontbreekt), 403 (URL geblokkeerd), 429 (rate limit bereikt), 502 (fout bij de bron)

**`lib/Service/SettingsService`**: nieuwe configuratiesleutels: `map_layer_schema`

### Frontend

- **Pinia-store:** `src/store/modules/gis.js`
- **Vue-componenten:** CaseMap, LocationPicker, AddressSearch, MapLayerSwitcher, MapLegend, SpatialFilter, CasePopup
- **Services:** `coordinateService.js`, `gisProxyService.js`, `pdokService.js`
- **Weergaven:** CaseMapView, CaseMapWidget (dashboard), MapLayerSettings (beheer), LocationTab (zaakdetail)
- **Kaartbibliotheek:** Leaflet (via npm)

## Beveiliging

Alle externe GIS-verzoeken lopen via Nextcloud. Zo voorkom je CORS-problemen en wordt de lijst met toegestane URL's afgedwongen. Gebruikers kunnen geen GIS-diensten bereiken die niet als MapLayer-object in OpenRegister zijn ingesteld.

## Testen

De unittests staan in:
- `tests/Unit/Service/GisProxyServiceTest.php`: controle van toegestane URL's, antwoorden uit de cache, rate limiting
- `tests/Unit/Controller/GisProxyControllerTest.php`: HTTP-statuscodes voor succes/403/429/502, ontbrekende URL → 400

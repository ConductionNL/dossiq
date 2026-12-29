---
status: done
retrofit_extensions:
  - REQ-PDOK-04
  - REQ-PDOK-05
---

# PDOK Integration Specification

## Purpose

@e2e exclude Backend geodata service integration; tile/geocoder calls are covered by service-level tests, not browser E2E.

Integrate with PDOK (Publieke Dienstverlening Op de Kaart), the Dutch government's geodata platform, for base maps, address search (Locatieserver), and standard reference layers. PDOK services are free, require no API key, and are the standard geodata source for Dutch government applications.

**Standards**: PDOK API guidelines, BAG (Basisregistratie Adressen en Gebouwen), BRT (Basisregistratie Topografie)
**Feature tier**: V1

## Requirements

---

### Requirement: PDOK Tile Services (Base Maps)

The system MUST use PDOK tile services as default base map layers.

**Feature tier**: V1

#### Scenario PDOK-01a: BRT Achtergrondkaart

- GIVEN the map component is rendered
- WHEN no custom base layer is selected
- THEN the PDOK BRT Achtergrondkaart MUST be displayed
- AND tiles MUST be fetched from `https://service.pdok.nl/brt/achtergrondkaart/wmts/v2_0`
- AND the WMTS protocol MUST be used with the `EPSG:3857` tile matrix set

#### Scenario PDOK-01b: Luchtfoto base layer

- GIVEN the user switches to the "Luchtfoto" base layer
- WHEN the layer is selected
- THEN aerial imagery MUST be loaded from `https://service.pdok.nl/hwh/luchtfotorgb/wmts/v1_0`
- AND the imagery MUST be the most recent available vintage

#### Scenario PDOK-01c: Tile loading failure

- GIVEN PDOK tiles fail to load (network error, service maintenance)
- WHEN tiles return errors
- THEN the map MUST show a grey placeholder for failed tiles
- AND a subtle warning MUST appear: "Achtergrondkaart tijdelijk niet beschikbaar"
- AND the map MUST remain interactive (zoom, pan, markers still work)

---

### Requirement: Locatieserver Address Search

The system MUST use the PDOK Locatieserver for address search and geocoding.

**Feature tier**: V1

#### Scenario PDOK-02a: Suggest API for autocomplete
@e2e exclude partly covered by tests/Unit/Service/Pdok/PdokRequestShapesTest.php::testASuggestAsksForTenRowsUnlessToldOtherwise (phpunit: a suggest is sent to the endpoint's `/suggest` with `q` and `rows=10`) and tests/Unit/Service/PdokServiceTest.php::testSearchAddressShortCircuitsBelowMinLength (phpunit: a query below the minimum length makes no call). Not asserted: the 3 character limit itself, the 200ms debounce, the 300ms bound and the icon, name and municipality of each result

- GIVEN the user types in the location search field
- WHEN at least 3 characters are entered
- THEN the system MUST query `https://api.pdok.nl/bzk/locatieserver/search/v3_1/suggest`
- AND results MUST appear within 300ms (debounced at 200ms)
- AND each result MUST show: type icon (address/street/place), display name, and municipality

#### Scenario PDOK-02b: Lookup API for selected result
@e2e exclude partly covered by tests/Unit/Service/Pdok/PdokRequestShapesTest.php::testALookupAsksForTheIdAndAReverseForTheCoordinates (phpunit: a lookup is sent to `/lookup?id=` with the result id) and tests/Unit/Service/PdokServiceTest.php::testLookupAddressReturnsFirstDoc (phpunit: the first document of the answer is returned). Not asserted: the WGS84 centroid, centring the map and placing the marker

- GIVEN the user selects a suggestion "Keizersgracht 100, 1015 AA Amsterdam"
- WHEN the suggestion is selected
- THEN the system MUST call the Locatieserver lookup endpoint with the result ID
- AND extract the centroid geometry (WGS84)
- AND center the map on the location and place a marker

#### Scenario PDOK-02c: Free text search
@e2e exclude partly covered by tests/Unit/Service/Pdok/PdokLocatieserverServiceTest.php::testFreeTextFilterQueriesAreSent (phpunit: a free text read is sent to `/free` with `q` and its filter queries). Not asserted: the Enter key trigger, the limit of 10 results, their ranking and navigating to a result

- GIVEN the user types "gemeentehuis Tilburg" and presses Enter
- WHEN the free text search is triggered
- THEN the system MUST query the Locatieserver free endpoint
- AND display up to 10 results ranked by relevance
- AND each result MUST be clickable to navigate to the location

#### Scenario PDOK-02d: Reverse geocode
@e2e exclude partly covered by tests/Unit/Service/Pdok/PdokLocatieserverServiceTest.php::testReverseAsksForLatAndLon (phpunit: a reverse read is sent to `/reverse?lat=&lon=` and its answer is returned and cached). Not asserted: that the answer is the nearest BAG address with street, house number, postcode and city, which is the Locatieserver's own answer

- GIVEN coordinates `[5.1214, 52.0907]`
- WHEN reverse geocoding is requested
- THEN the system MUST call the Locatieserver reverse endpoint
- AND return the nearest BAG address with street, house number, postcode, and city

---

### Requirement: BAG Data Display

The system MUST support displaying relevant BAG (building registry) information when viewing a case location; this display SHOULD be shown when BAG data is available.

**Feature tier**: V1

#### Scenario PDOK-03a: Show BAG data for address

- GIVEN a case at "Keizersgracht 100, Amsterdam"
- WHEN the user views the case location
- THEN the system MAY query the PDOK BAG WFS for the verblijfsobject
- AND display: bouwjaar (construction year), oppervlakte (area m2), gebruiksdoel (usage type), status

#### Scenario PDOK-03b: BAG building footprint

- GIVEN a case location near a building
- WHEN the BAG pand (building) layer is enabled
- THEN the building footprint polygon MUST be highlighted on the map
- AND clicking the footprint MUST show BAG pand properties

---

### Requirement: PdokLocatieserverService SHALL expose suggest/free/lookup/reverse/health for PDOK address search

`OCA\Dossiq\Service\Pdok\PdokLocatieserverService` SHALL expose five public methods backing the Locatieserver API:
- `suggest(string $query, array $fq = [], int $rows = 10)` — type-ahead suggestions
- `free(string $query, array $fq = [])` — free-text address search
- `lookup(string $id)` — full record lookup by Locatieserver identifier
- `reverse(float $lat, float $lng)` — reverse geocoding from WGS84
- `health()` — endpoint health probe returning a status string

The service SHALL respect optional OpenConnector routing (analogous to `PdokBagService` — IAppConfig source key `pdok_locatieserver_source` when non-empty) and SHALL cache results per `(method, query/id/coords, fq, rows)` tuple.

#### Scenario: suggest forwards rows + fq
@e2e exclude covered by tests/Unit/Service/Pdok/PdokRequestShapesTest.php::testEveryFilterQueryIsSentAsItsOwnFq (phpunit)
- **GIVEN** a caller invokes `suggest('Damrak', ['type:adres'], 5)`
- **WHEN** the request reaches the Locatieserver
- **THEN** the query SHALL include `rows=5` and the filter query `fq=type:adres`

#### Scenario: reverse returns nearest address for WGS84 coords
@e2e exclude covered by tests/Unit/Service/Pdok/PdokLocatieserverServiceTest.php::testReverseAsksForLatAndLon (phpunit)
- **GIVEN** coordinates `(52.3676, 4.9041)` (Amsterdam centrum)
- **WHEN** `reverse(52.3676, 4.9041)` is called
- **THEN** the response SHALL contain at least one address with `weergavenaam` set

#### Scenario: health returns a status string
@e2e exclude covered by tests/Unit/Service/Pdok/PdokRequestShapesTest.php::testAHealthyServiceReportsOk and tests/Unit/Service/Pdok/PdokOutageBreakerTest.php::testThreeServerErrorsInAMinuteDegradeTheService (phpunit)
- **WHEN** `health()` is called
- **THEN** the response SHALL be a non-empty string describing the endpoint status (`"ok"`, `"degraded"`, etc.)

#### Scenario: Sustained 5xx flips into 5-minute degraded mode
@e2e exclude covered by tests/Unit/Service/Pdok/PdokOutageBreakerTest.php::testThreeServerErrorsInAMinuteDegradeTheService and tests/Unit/Service/Pdok/PdokOutageBreakerTest.php::testADegradedServiceSuggestsNothingWithoutCalling (phpunit)
- **GIVEN** 3 consecutive 5xx responses from Locatieserver within 60 seconds
- **WHEN** `suggest()` is invoked during the next 5 minutes
- **THEN** the service SHALL short-circuit and return an empty array
- **AND** `LocationService` SHALL be free to fall back to free-text search (REQ-CL-3)

#### Notes
- The five methods deliberately mirror Locatieserver's documented endpoints — call signatures are not Dossiq-domain shapes.
- Cache TTL: 24h for `lookup`/`reverse`, 5 min for `suggest` (rationale: address autocomplete invalidates faster than full-record lookups).
- Outage handling: 3 consecutive 5xx responses within 60 s flip the service into a 5 min "degraded" state during which `suggest()` short-circuits to an empty array.

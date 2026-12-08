# Kennisbank ZGW-implementatie

Gedeeld kennisbestand voor subagents die werken aan de ZGW API-implementatie van Dossiq.
**Lees dit bestand voordat je begint. Voeg nieuwe inzichten onderaan toe.**

## Architectuur

### Verdeling van controllers (per ZGW-register)

| Controller | Register | Waarde zgwApi | Resources |
|---|---|---|---|
| `ZrcController` | Zaken | `zaken` | zaken, statussen, resultaten, rollen, zaakeigenschappen, zaakinformatieobjecten, zaakobjecten, klantcontacten |
| `ZtcController` | Catalogi | `catalogi` | catalogussen, zaaktypen, statustypen, resultaattypen, roltypen, eigenschappen, informatieobjecttypen, besluittypen, zaaktype-informatieobjecttypen |
| `BrcController` | Besluiten | `besluiten` | besluiten, besluitinformatieobjecten |
| `DrcController` | Documenten | `documenten` | enkelvoudiginformatieobjecten, objectinformatieobjecten, gebruiksrechten, verzendingen |
| `NrcController` | Notificaties | `notificaties` | kanaal, abonnement |
| `AcController` | Autorisaties | `autorisaties` | applicaties (gebruikt ConsumerMapper, NIET OpenRegister-objecten) |

### Gedeelde service: `ZgwService`

Alle controllers zijn afhankelijk van `ZgwService` (`lib/Service/ZgwService.php`). Belangrijkste methoden:

**CRUD-orkestratie** (regelt authenticatie, mapping, validatie, opslaan en notificatie):
- `handleIndex(IRequest, zgwApi, resource)`: gepagineerde lijst
- `handleCreate(IRequest, zgwApi, resource, ?zaakClosed, hasForceer)`: aanmaken met bedrijfsregels
- `handleShow(IRequest, zgwApi, resource, uuid)`: één item ophalen
- `handleUpdate(IRequest, zgwApi, resource, uuid, partial, ?parentZtDraft, ?zaakClosed, hasForceer)`: PUT/PATCH
- `handleDestroy(IRequest, zgwApi, resource, uuid, ?parentZtDraft, ?zaakClosed, hasForceer)`: DELETE

**Hulpmethoden:**
- `validateJwtAuth(IRequest)`: geeft bij een fout een JSONResponse terug, bij succes null
- `loadMappingConfig(zgwApi, resource)`: laadt de Twig-mapping uit IAppConfig
- `getRequestBody(IRequest)`: parseert de JSON-body (met een terugval voor misvormde JSON)
- `buildBaseUrl(IRequest, zgwApi, resource)`: bouwt een URL in ZGW-stijl
- `createOutboundMapping/createInboundMapping(mappingConfig)`: bouwt Mapping-objecten
- `applyOutboundMapping/applyInboundMapping(...)`: voert de veldvertaling op basis van Twig uit
- `translateQueryParams(params, mappingConfig)`: zet ZGW-queryparameters om naar OpenRegister-filters
- `consumerHasScope(IRequest, component, scope)`: controleert de scopes van de JWT-consumer
- `publishNotification(zgwApi, resource, resourceUrl, actie)`: verstuurt naar NRC-abonnees
- `buildValidationError(ruleResult)`: maakt de foutrespons voor een validatiefout op
- `unavailableResponse()` / `mappingNotFoundResponse(zgwApi, resource)`: standaard foutresponses

**Toegang tot OpenRegister:** de ZGW-service geeft zijn ruwe afhankelijkheden niet meer door. Controllers en helpers halen ze uit de container:
- De ObjectService van OpenRegister: `Service/Settings/OpenRegisterBridge::objectService()` (null zonder OpenRegister)
- De consumer-opslag: `callerAuth()->consumers()`
- `ZgwMappingServiceInterface`, `ZgwDocumentServiceInterface` en `LoggerInterface`: constructor-injectie
- De bedrijfsregels: `resources()->rules()`

**Resolvers over registers heen:**
- `resolveZaakClosed(resource, existingData)`: controleert of de zaak een einddatum heeft (voor zrc-007)
- `resolveZaakClosedFromBody(resource, body)`: hetzelfde, maar vanuit de request-body (bij het aanmaken van subresources)
- `resolveParentZaaktypeDraft(resource, existingData)`: controleert of het bovenliggende zaaktype een concept is (voor ztc-010)

### Overige services

- `ZgwBusinessRulesService`: valideert de VNG-bedrijfsregels vóór het opslaan. Aanroepen via `zgwService->resources()->rules()->validate(...)`
- `ZgwMappingService`: slaat Twig-mappingconfiguraties op in en haalt ze op uit IAppConfig
- `ZgwPaginationHelper`: verpakt resultaten in de HAL-stijl van ZGW `{count, next, previous, results}`
- `ZgwDocumentService`: slaat binaire bestanden op in het Nextcloud-bestandssysteem onder `/admin/files/dossiq/documenten/{uuid}/{filename}`
- `NotificatieService`: levert notificaties af bij NRC-abonnees via HTTP POST

## Bedrijfsregels per register

### ZRC (Zaken)
- **zrc-007**: Bescherming van afgesloten zaken: subresources van een zaak kun je niet wijzigen als de bovenliggende zaak een `einddatum` heeft, tenzij de consumer de scope `zaken.geforceerd-bijwerken` heeft
- **zrc-007a**: Maak je een status aan waarvan het statustype `isEindstatus=true` heeft, dan wordt de `einddatum` van de bovenliggende zaak automatisch gezet op de datum `datumStatusGezet`
- Zaakeigenschappen zijn geneste subresources (`/zaken/{zaakUuid}/zaakeigenschappen`)
- Het endpoint `_zoek` delegeert naar index en geeft HTTP 201 terug (niet 200)

### ZTC (Catalogi)
- **ztc-010**: Subresources van een gepubliceerd zaaktype (geen concept) kun je niet wijzigen of verwijderen
- **ztc-004**: Resultaattype `afleidingswijze` in [eigenschap, zaakobject, ander_datumkenmerk] vereist `datumkenmerk`
- **ztc-005**: `afleidingswijze` in [afgehandeld, termijn] verbiedt `einddatumBekend=true`
- **ztc-006**: `afleidingswijze` in [zaakobject, ander_datumkenmerk] vereist `objecttype`
- Publicatie-endpoints zetten `isDraft=false` op zaaktypen, besluittypen en informatieobjecttypen

### DRC (Documenten)
- **drc-009**: Een document moet vergrendeld zijn voordat je het bijwerkt. Het lock-ID moet worden meegegeven en moet overeenkomen.
- Binaire inhoud (`inhoud`) komt als base64 in het request binnen, wordt gedecodeerd en op het bestandssysteem opgeslagen
- `inhoud` wordt NIET in OpenRegister opgeslagen, alleen als Nextcloud-bestand
- Vergrendelen en ontgrendelen gebruikt de velden `locked` (bool) en `lockId` (string) op het OpenRegister-object
- Bij verwijderen moeten opgeslagen bestanden worden opgeruimd via `documentService->deleteFiles(uuid)`

### BRC (Besluiten)
- **brc-001**: Standaard CRUD voor besluiten (aanmaken, bijwerken, patchen) met validatie van het besluittype
- **brc-002**: Identificatie is uniek binnen verantwoordelijke_organisatie en onveranderlijk bij bijwerken
- **brc-003a**: Validatie van de informatieobject-URL van een BIO: die moet verwijzen naar een geldig EIO
- **brc-004a/b**: BesluitInformatieObject is onveranderlijk: PUT/PATCH geeft 405 terug
- **brc-005a**: OIO-synchronisatie over registers heen: het aanmaken van een BIO maakt ook een OIO aan in DRC met objectType=besluit
- **brc-005b**: Het verwijderen van een BIO verwijdert ook het bijbehorende OIO in DRC
- **brc-006a**: Relatie zaak-besluit: controleert beide richtingen (BT.caseTypes -> ZT UUID, en ZT.decisionTypes -> BT omschrijving/UUID)
- **brc-007**: BesluitInformatieObject valideert dat het informatieobjecttype in besluittype.informatieobjecttypen staat
- **brc-008a**: Bij het aanmaken van een BIO wordt gevalideerd dat het IOT in BT.informatieobjecttypen staat
- **brc-009**: Trapsgewijs verwijderen: het verwijderen van een besluit verwijdert ook de gerelateerde BIO's en hun OIO's in DRC. De audittrail geeft 404 terug voor verwijderde besluiten

### NRC (Notificaties)
- Het endpoint `notificatieCreate` stuurt de body gewoon terug met HTTP 201
- Standaard CRUD voor de resources kanaal en abonnement

### AC (Autorisaties)
- Volledig maatwerk: zet OpenRegister-Consumers om naar het ZGW-formaat Applicatie
- Gebruikt NIET de standaard CRUD-flow (geen Twig-mapping, geen ObjectService)
- `show('consumer')` met `?clientId=...` is een speciaal opzoekpatroon

## Eigenaardigheden en workarounds in de ZGW-standaard

### Misvormde JSON in de VNG-testcollecties
De Postman-testcollecties van VNG sturen soms Postman-variabelen zonder aanhalingstekens in JSON-bodies (bijvoorbeeld `"field": {{var}}` in plaats van `"field": "{{var}}"`). De methode `getRequestBody()` in ZgwService vangt dit op met een terugval op basis van een reguliere expressie, die waarden zonder aanhalingstekens alsnog tussen aanhalingstekens zet.

### Normalisatie van booleans
OpenRegister kan booleans opslaan als strings (`"true"`, `"1"`) of als integers (`1`, `0`). Normaliseer altijd voordat je vergelijkt:
```php
if ($val === 'true' || $val === '1' || $val === 1) { $val = true; }
```

### Typeconversie van identifiers
De OpenRegister-database kan `identifier` als integer teruggeven, ook als het als string is opgeslagen. Converteer altijd voordat je het terug opslaat:
```php
if (isset($data['identifier']) && is_int($data['identifier'])) {
    $data['identifier'] = (string) $data['identifier'];
}
```

### Samenvoegstrategie bij PATCH
Bij gedeeltelijke updates voeg je alleen de Engelse velden samen waarvan de bijbehorende ZGW-velden in de request-body stonden. Aan de hand van de omgekeerde mapping wordt bepaald welke Engelse sleutels bij welke ZGW-velden horen. Bestaande arraywaarden moeten vóór het samenvoegen opnieuw als JSON-strings worden gecodeerd (OpenRegister deserialiseert ze).

### UUID's uit URL's halen
ZGW-resources verwijzen naar elkaar met een volledige URL (`http://host/api/zgw/zaken/v1/zaken/{uuid}`). Haal UUID's eruit met:
```php
preg_match('/([0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})/i', $url, $matches);
```

### ObjectService API van OpenRegister
- `find($uuid, register: $reg, schema: $schema)`: kan een object of een array teruggeven
- `saveObject(register: $reg, schema: $schema, object: $data, uuid: $uuid)`: uuid is optioneel bij aanmaken
- `deleteObject(uuid: $uuid)`: verwijderen op UUID
- `buildSearchQuery(requestParams: [...], register: $reg, schema: $schema)`: bouwt een query
- `searchObjectsPaginated(query: $query)`: geeft `['results' => [...], 'total' => N]` terug
- Vang altijd zowel een array als een object als resultaat op: `is_array($obj) ? $obj : $obj->jsonSerialize()`

## Testen

### Testcommando's per register
```bash
# Run inside container or let the script delegate
bash dossiq/tests/zgw/run-zgw-tests.sh --oas-only --folder setUp   # Initialize test data
bash dossiq/tests/zgw/run-zgw-tests.sh --oas-only --folder ZRC
bash dossiq/tests/zgw/run-zgw-tests.sh --oas-only --folder ZTC
bash dossiq/tests/zgw/run-zgw-tests.sh --oas-only --folder DRC
bash dossiq/tests/zgw/run-zgw-tests.sh --oas-only --folder BRC
bash dossiq/tests/zgw/run-zgw-tests.sh --oas-only --folder NRC
bash dossiq/tests/zgw/run-zgw-tests.sh --oas-only --folder AC
bash dossiq/tests/zgw/run-zgw-tests.sh --business-only --folder ztc  # Business rules
```

### Na het maken van wijzigingen
1. Leeg OPcache: `docker exec nextcloud apache2ctl graceful`
2. Draai de tests van het betreffende register
3. Vergelijk de fouten met de baseline: nieuwe fouten zijn een regressie

### Bekende bestaande testfouten (baseline 2026-03-08)
Deze fouten bestonden al vóór de verdeling van de controllers en zijn GEEN regressies:
- **ZRC**: CRUD van zaakobjecten faalt door de niet-opgeloste Postman-variabele `{{zaakobject_url}}`
- **ZTC**: zaaktype-informatieobjecttypen en PATCH/DELETE van zaaktypen hebben problemen met vergelijkingen en statuscodes
- **DRC**: objectinformatieobjecten falen door de niet-opgeloste `{{objectinformatieobject_url}}`
- **BRC**: besluitinformatieobjecten falen door de niet-opgeloste `{{bio_url}}`
- **AC**: het verwijderen van een applicatie faalt door de niet-opgeloste `{{created_applicatie_url}}`
- **NRC**: alle tests slagen

---

## Logboek met inzichten

_Subagents: voeg nieuwe ontdekkingen onder deze regel toe. Vermeld de datum, het register en wat je hebt geleerd._

### 2026-03-08: DRC: responsformaat voor het afdwingen van de vergrendeling in drc-009

De VNG-tests voor de bedrijfsregels van drc-009 verwachten foutresponses in een specifiek `invalidParams`-formaat:
```json
{
  "detail": "...",
  "invalidParams": [
    { "name": "...", "code": "...", "reason": "..." }
  ]
}
```

Belangrijke verschillen:
- **drc-009a/b** (bijwerken terwijl het document niet vergrendeld is): `name: 'nonFieldErrors'`, `code: 'unlocked'`
- **drc-009d** (PUT zonder lock): `name: 'lock'`, `code: 'required'` (validatie op veldniveau)
- **drc-009e** (PATCH zonder lock): `name: 'nonFieldErrors'`, `code: 'missing-lock-id'` (fout die niet bij een veld hoort)
- **drc-009h/i** (verkeerd lock-ID): `name: 'nonFieldErrors'`, `code: 'incorrect-lock-id'`

Het verschil tussen PUT en PATCH doet ertoe: PUT behandelt `lock` als verplicht veld, PATCH behandelt het als een fout bij het afdwingen van een ontbrekende vergrendeling.

### 2026-03-08: DRC: scopecontrole bij geforceerd ontgrendelen

Geforceerd ontgrendelen (drc-009k) vereist een controle op de scope `documenten.geforceerd-bijwerken` via `consumerHasScope()`. Komt het lock-ID niet overeen of ontbreekt het, dan controleert het ontgrendel-endpoint of de consumer deze scope heeft. Zo ja, dan slaagt het geforceerd ontgrendelen (204). Zo nee, dan komt er 400 terug.

De methode `consumerHasScope()` geeft `true` terug (omzeiling) als:
- `consumerMapper` null is (OpenRegister niet geladen)
- er geen client_id in de JWT staat
- de consumer niet in de database staat
- de consumer `superuser: true` heeft

### 2026-03-08: DRC: statuscode voor vergrendelen in de OAS-test

De OAS-testcollectie verwacht dat vergrendelen HTTP 201 teruggeeft, terwijl de test voor de bedrijfsregels (drc-009c) HTTP 200 verwacht. De ZGW-standaard schrijft 200 voor bij vergrendelen. Het vergrendel-endpoint geeft 200 terug.

De OAS-test voor ontgrendelen verwacht 201, maar de ZGW-standaard en de bedrijfsregels (drc-009k) verwachten 204. Het ontgrendel-endpoint geeft 204 terug.

### 2026-03-08: DRC: normalisatie van booleans voor het veld locked

OpenRegister kan booleanvelden opslaan als strings (`"true"`, `"1"`) of als integers (`1`, `0`). De methoden lock/unlock/checkDocumentLock moeten de waarde van het veld `locked` normaliseren voordat ze vergelijken.

### 2026-03-08: Implementatie van de ZRC-bedrijfsregels

**zrc-002a**: Afdwingen van een unieke identificatie. `checkIdentificatieUnique()` toegevoegd in `ZgwBusinessRulesService`, die in OpenRegister zoekt naar bestaande zaken met dezelfde `identifier` (en `sourceOrganisation`). Geeft 400 terug met de foutcode `identificatie-niet-uniek`.

**zrc-003d**: Validatie van een ongeldige informatieobject-URL. `validateInformatieobjectUrl()` toegevoegd, die zowel het URL-formaat valideert ALS controleert dat de UUID verwijst naar een bestaand document in OpenRegister (`document_schema`).

**zrc-004a/b/c**: Verrijking van ZaakInformatieObject. De bedrijfsregels zetten bij aanmaken nu `aardRelatieWeergave = "Hoort bij, omgekeerd: kent"` en `registratiedatum = date("Y-m-d")`. Deze waarden zijn bij update/patch verplicht onveranderlijk. Omdat het schema `caseDocument` GEEN veld `relationshipType` heeft, worden deze waarden op controllerniveau direct in de uitgaande respons gezet via `enrichZioResponse()` en `enrichZioJsonResponse()`.

**zrc-005a/b**: OIO-synchronisatie over registers heen. `ZrcController::create()` roept nu na het aanmaken van een ZaakInformatieObject `syncCreateObjectInformatieObject()` aan, die een bijbehorend ObjectInformatieObject in het DRC-register aanmaakt. `ZrcController::destroy()` legt de ZIO-gegevens vast vóór het verwijderen en roept bij succes `syncDeleteObjectInformatieObject()` aan. Het zoeken naar OIO's gebruikt de velden `relatedObject` en `document` uit de mappingconfiguratie `objectinformatieobject`.

**zrc-006a/b/c**: Filteren op basis van autorisatie. `getConsumerAuthorisaties()` toegevoegd aan `ZgwService`, die de autorisatie-items per component van de consumer teruggeeft. `ZrcController::index()` roept nu `filterZakenByAuthorisation()` aan, die resultaten filtert op `maxVertrouwelijkheidaanduiding`. `show()` roept `checkZaakReadAccess()` aan voor dezelfde controle op afzonderlijke zaken. `create()` controleert de scope `zaken.aanmaken`. Alle geven 403 terug met `{"code": "permission_denied"}`.

**zrc-007**: Bescherming van afgesloten zaken. De validatiefout bevat nu een veld `code: "permission_denied"` op het hoogste niveau van de respons, zoals de VNG-test verwacht (`pm.response.json().code`). Daarvoor waren wijzigingen nodig in zowel `ZgwBusinessRulesService` (`'code' => 'permission_denied'` toevoegen aan het resultaat van de regel) als `ZgwService::buildValidationError()` (het veld `code` doorgeven aan de responsgegevens).

**Belangrijke bevinding**: De volgorde van `VERTROUWELIJKHEID_LEVELS` voor het filteren op autorisatie is: openbaar(1) < beperkt_openbaar(2) < intern(3) < zaakvertrouwelijk(4) < vertrouwelijk(5) < confidentieel(6) < geheim(7) < zeer_geheim(8). De `maxVertrouwelijkheidaanduiding` van de consumer is het plafond: zaken met een hoger niveau worden eruit gefilterd.

### 2026-03-08: Implementatie van de AC-bedrijfsregels

**ac-001**: Uniciteit van clientId. `validateClientIdUniqueness()` loopt alle bestaande consumers langs en controleert zowel het primaire veld `name` als eventuele extra clientIds die in `authorizationConfiguration.clientIds` zijn opgeslagen. Geeft 400 terug met de foutcode `clientId-exists`.

**ac-002a/b**: Consistentie van heeftAlleAutorisaties. `validateAutorisatieConsistency()` controleert: als `heeftAlleAutorisaties=true` en `autorisaties` niet leeg is, komt er 400 terug met `ambiguous-authorizations-specified`. Als `heeftAlleAutorisaties=false` en `autorisaties` leeg is (en expliciet is meegegeven), komt er 400 terug met `missing-authorizations`.

**ac-003a-f**: Veldvalidatie op basis van scope. `validateAutorisatieScopes()` controleert elk autorisatie-item: voor component `zrc` met een scope die "zaken" bevat, zijn `zaaktype` en `maxVertrouwelijkheidaanduiding` verplicht. Voor `drc` met "documenten" zijn `informatieobjecttype` en `maxVertrouwelijkheidaanduiding` verplicht. Voor `brc` met "besluiten" is `besluittype` verplicht.

**Ondersteuning voor meerdere clientIds**: De entiteit Consumer slaat maar één `name` op, dus extra clientIds na de eerste worden opgeslagen in `authorizationConfiguration.clientIds`. De methode `consumerToApplicatie()` bouwt de volledige lijst weer op.

**Volgorde van validatie**: Bedrijfsregels (ac-002, ac-003) moeten VÓÓR de uniciteitscontroles (ac-001) draaien. Gaat de uniciteitscontrole eerst af op testgegevens met al bestaande clientIds, dan worden de echte fouten in de bedrijfsregels verborgen.

**Bugfix**: De parameter van `ConsumerMapper::createFromArray()` heet `$object`, niet `$data`. Het gebruik van de benoemde parameter `data:` gaf fouten "Unknown named parameter $data". Opgelost door `object:` te gebruiken.

**Indexfilter**: Ondersteuning toegevoegd voor zowel de queryparameter `clientId` (enkelvoud) als `clientIds` (meervoud), omdat de OAS-opruimtest `clientIds` (meervoud) gebruikt.

**Bestaand probleem in setUp**: De stap "Create Zaaktype" in de setUp van de AC-bedrijfsregels heeft een TypeError in het testscript (`Cannot read properties of undefined (reading '0')`). Dit is een bestaand probleem in de Postman-collectie, geen AC-regressie.

## Verrijking van ZTC-kruisverwijzingen naar URL's (ztc-0xx)

### Architectuur

ZTC-typen (zaaktypen, besluittypen) bevatten arrays met kruisverwijzingen (informatieobjecttypen, besluittypen, deelzaaktypen, gerelateerdeZaaktypen) die geldige URL's moeten teruggeven naar gepubliceerde objecten die op de datum geldig zijn. Dit is in twee fasen geïmplementeerd:

**Schrijfpad (bedrijfsregels)**: `ZgwZtcRulesService` zet bij het aanmaken strings met een omschrijving of identificatie om naar object-UUID's en slaat ze op via `_directFields`, om de beperkingen van de Twig-mapping met arrays te omzeilen.

**Leespad (verrijking)**: `ZtcController::enrichZaaktype()` en `enrichBesluittype()` breiden opgeslagen UUID's uit tot volledige URL's. Ze breiden uit op identifier, zodat alle versies van hetzelfde logische type worden meegenomen. `filterValidUrls()` haalt daarna concepten en items die op de datum ongeldig zijn eruit.

### Belangrijke patronen

**Het mechanisme `_directFields`**: Arrayvelden die Twig niet aankan (die worden lege strings) worden opgeslagen via een speciale sleutel `_directFields` in de verrijkte body. `ZgwService::handleCreate()` en `handleUpdate()` halen deze eruit en voegen ze direct samen met de Engelse gegevens, buiten de Twig-mapping om.

**Uitbreiden op identifier bij het lezen**: Voor deelzaaktypen en gerelateerdeZaaktypen zoekt de verrijkingscode bij elke opgeslagen UUID de identifier op en vindt daarna ALLE objecten met die identifier. Zo verschijnt ZT2 (aangemaakt na ZT1, maar met dezelfde identifier) in de deelzaaktypen van ZT1, ook al bestond ZT2 nog niet toen ZT1 werd aangemaakt.

**IOT-verrijking op basis van ZIOT**: informatieobjecttypen op zaaktypen worden NIET direct opgeslagen. In plaats daarvan koppelen ZIOT-records (zaaktype-informatieobjecttype) ZT's aan IOT's. De verrijking vraagt de ZIOT's van het zaaktype op, zoekt de naam van elk IOT op, vindt ALLE IOT's met die naam en laat filterValidUrls de geldige kiezen.

### Aandachtspunten voor het schema

**`relatedCaseTypes` moet in het OR-schema type `array` hebben (niet `string`)**: OpenRegister parseert JSON-strings automatisch terug naar arrays. Zegt het schema `string`, dan faalt de PATCH-flow omdat: (1) bestaande gegevens als array worden gelezen (OR heeft ze automatisch geparseerd), (2) json_encode voor Twig, (3) na het samenvoegen json_decode terug naar array, (4) OR weigert met "expected string, got array". Het schema veranderen naar `array` met items van type `object` lost dit op.

**`$arrayKeys` bijhouden in de PATCH-flow**: `ZgwService::handleUpdate()` houdt bij welke bestaande velden oorspronkelijk arrays waren, voordat ze voor Twig met json_encode worden gecodeerd. Na het samenvoegen worden alleen die velden terug gedecodeerd naar arrays. Zo worden velden van type string die JSON bevatten niet ten onrechte gedecodeerd.

### Omschrijving van ZIOT omzetten

VNG-tests kunnen het `informatieobjecttype` van een ZIOT meesturen als omschrijvingsstring die toevallig de vorm van een UUID heeft. `rulesZaaktypeinformatieobjecttypenCreate` gaat hier zo mee om: (1) is het een URL, dan blijft die zoals hij is; (2) is het een losse UUID, dan wordt gecontroleerd of die in OR bestaat, en zo niet, dan valt het terug op opzoeken op naam; (3) is het geen UUID, dan wordt op naam opgezocht. Zo worden geen niet-bestaande UUID's opgeslagen als de waarde eigenlijk een omschrijving is die op een UUID lijkt.

### 2026-03-08: Implementatie van de BRC-bedrijfsregels

**Fix voor brc-003a**: `validateInformatieobjectUrl()` in `ZgwRulesBase` had een bug waardoor de validatie stilletjes slaagde als `extractUuid()` null teruggaf (de voorwaarde `if ($ioUuid !== null && $this->objectService !== null)` werd overgeslagen). Opgelost met een expliciete null-controle die 400 teruggeeft als het uitlezen van de UUID mislukt.

**Fix voor brc-005a/b (OpenRegister)**: `MetadataHydrationHandler::hydrateObjectMetadata()` ging op regel 100 ervan uit dat `$objectData['object']` altijd een geneste array was, maar bij ObjectInformatieObject is `object` een URL-string. Als de OIO-gegevens `['document' => url, 'object' => url, 'objectType' => 'besluit']` waren, gebruikte de code de URL-string als array met bedrijfsgegevens, wat een TypeError gaf. Opgelost met een controle `is_array()`.

**brc-006a**: De ZGW-relatie zaak-besluit vereist een controle in BEIDE richtingen: (1) BesluitType.caseTypes bevat de UUID van het zaaktype, en (2) ZaakType.decisionTypes bevat de omschrijving of UUID van het BesluitType. Het arrayveld `decisionTypes` is toegevoegd aan het schema caseType en de zaaktype-mapping is bijgewerkt om `besluittypen` op te slaan als `decisionTypes`.

**brc-009c/d/e (trapsgewijs verwijderen)**: Het verwijderen van een besluit moet trapsgewijs de BIO's en OIO's verwijderen. De grootste uitdaging was dat `ObjectService::deleteObject()` van OpenRegister een soft delete uitvoert via `ObjectEntityMapper::update()`, maar de methode update controleert `shouldUseMagicMapper`, die de JSON in `configuration` van het register leest. Heeft het register geen magic-mappingconfiguratie, dan valt de update terug op het pad van de blobtabel en blijft de rij in de magic-tabel ongewijzigd.

**Fix**: Register 7 (Dossiq) had een expliciete magic-mappingconfiguratie nodig (`{"schemas": {"<slug>": {"magicMapping": true}}}`) in de kolom `configuration`. Zonder die configuratie geeft `isMagicMappingEnabledForSchema()` false terug en mislukken soft deletes in magic-tabellen stilletjes.

**Belangrijk**: Roep je `deleteObject()` aan tijdens trapsgewijze bewerkingen (waarbij je gerelateerde objecten verwijdert, niet de primaire resource), geef dan `_rbac: false, _multitenancy: false` mee om problemen met rechten op gerelateerde objecten in andere schema's te voorkomen.

**Audittrail voor verwijderde resources**: `BrcController::audittrailIndex()` controleert of de bovenliggende resource bestaat voordat de audittrailgegevens worden teruggegeven. Is de resource soft-deleted, dan gooit `find()` een `DoesNotExistException` en geeft de controller 404 terug. Dat voldoet aan brc-009d.

### 2026-03-08: Valkuil bij soft delete in de Magic Mapper van OpenRegister

**KRITIEK**: `ObjectService::deleteObject()` van OpenRegister voert een soft delete uit door `ObjectEntityMapper::update()` aan te roepen. Maar `update()` controleert `shouldUseMagicMapperForRegisterSchema()`, die `Register::isMagicMappingEnabledForSchema()` leest. Is de kolom `configuration` van het register NULL, of staat het schema er niet in met `magicMapping: true`, dan valt de update terug op de aanroep `parent::update()` voor de blobtabel, die werkt op `oc_openregister_objects` (de blobtabel). Omdat het object alleen in de magic-tabel bestaat (`oc_openregister_table_{register}_{schema}`), lijkt de soft delete te slagen (geeft true terug), maar wordt de rij in de magic-tabel NIET bijgewerkt.

**Workaround**: Zorg dat het register een correcte JSON in `configuration` heeft met alle schema's erin. Voorbeeld:
```json
{"schemas": {"decisionDocument": {"magicMapping": true}, "decision": {"magicMapping": true}}}
```

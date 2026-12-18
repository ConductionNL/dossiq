# Zaakbeheer

Het kernobject en de levenscyclus voor het volgen van gestructureerd werk. Een zaak is een samenhangend geheel van werk met vaste statusfasen, termijnen en uitkomsten, volgens de begrippen van CMMN 1.1.

## Specs

- `openspec/specs/case-management/spec.md`

## Functies

### Zaken aanmaken, lezen, bijwerken en verwijderen (MVP)

Volledig aanmaken, lezen, bijwerken en verwijderen van zaken. Zaken worden opgeslagen als `schema:Project` in OpenRegister.

- Zakenlijst met zoeken, sorteren, filteren en pagineren
- Detailweergave van een zaak met panelen voor status, termijn, deelnemers, eigenschappen, documenten, taken, besluiten en activiteit
- Velden: title, description, status, deadline, handler, caseType, result, confidentiality, parentCase
- Controle op het zaaktype bij aanmaken (neemt toegestane statussen, termijnregels enzovoort over)

### Zakenlijst (MVP)

Een compacte tabel om zaken te bekijken en te beheren:

- Zoeken in titel en omschrijving
- Filteren op status, zaaktype en behandelaar
- Sorteren op termijn, status en aanmaakdatum
- Status direct vanuit een rij in de lijst wijzigen

### Detailweergave van een zaak (MVP)

Een uitgebreide detailweergave met meerdere informatiepanelen:

- Statustijdlijn met doorlopen, huidige en toekomstige statussen
- Aftelling tot de termijn (resterende dagen of dagen te laat)
- Deelnemerspaneel met de toegewezen rollen
- Paneel met eigen eigenschappen (uit de definities van het zaaktype)
- Checklist met verplichte documenten
- Takensectie met gekoppelde takenlijst
- Sectie met besluiten
- Activiteitentijdlijn

### Statuslevenscyclus (MVP)

Zaken doorlopen de statussen die hun zaaktype bepaalt. Statuswijzigingen zijn beperkt door de configuratie van het zaaktype en worden vastgelegd in de audittrail.

- Statustijdlijn in de detailweergave
- Status snel wijzigen vanuit de lijst
- Statusgeschiedenis bijhouden

### Resultaat van een zaak vastleggen (MVP)

Als een zaak een eindstatus bereikt, wordt een resultaat vastgelegd dat de uitkomst beschrijft. Resultaten verwijzen naar resultaattypen die in het zaaktype zijn gedefinieerd.

### Termijn van een zaak (MVP)

Behandeltermijnen worden automatisch berekend uit de duur die in het zaaktype is ingesteld (ISO 8601). De detailweergave toont een aftelling met de resterende dagen of hoeveel dagen de zaak te laat is.

### Validatieregels voor zaken (MVP)

- Titel is verplicht
- Zaaktype moet geldig en gepubliceerd zijn
- Status moet een toegestane status van het zaaktype zijn
- Termijn wordt automatisch berekend uit de duur van het zaaktype

### Audittrail (MVP)

Een volledige audittrail die bijhoudt wie wat wanneer heeft gewijzigd, inclusief statusovergangen, veldwijzigingen en wijzigingen in deelnemers.

### Deelzaken (V1)

Hiërarchische zaken met een relatie tussen hoofdzaak en deelzaak. Vanuit een hoofdzaak kun je deelzaken starten, zodat afdelingen parallel kunnen werken.

- Deelzaak aanmaken vanuit de detailweergave van de hoofdzaak, met controle op de beperkingen van het zaaktype
- Sectie met deelzaken op de hoofdzaak, met titel, status, behandelaar en termijn
- Voortgangsindicator voor deelzaken ("X/Y afgerond") in de kop van de sectie
- Kruimelpad naar de hoofdzaak in de detailweergave van een deelzaak
- Badge met het aantal deelzaken in de zakenlijst bij hoofdzaken
- Geen nesting: deelzaken kunnen zelf geen deelzaken hebben (één niveau)
- Bescherming bij verwijderen: waarschuwt dat deelzaken worden losgekoppeld en maakt parentCase leeg op de deelzaken voordat de hoofdzaak wordt verwijderd
- ZGW-compatibel: komt overeen met de velden `hoofdzaak` / `deelzaken`

### Gepland (V1)

- Checklist voor documenten (verplicht tegenover aanwezig)
- Indicator voor ingevulde eigenschappen (% verplichte velden ingevuld)
- Indicator voor het aantal dagen in de huidige status
- Zaak opschorten en verlengen
- Vertrouwelijkheidsniveaus
- Zaaksjablonen en zaken klonen

### Gepland (Enterprise)

- CMMN-runtime (sentries, in- en uitgangscriteria)
- Bulkbewerkingen op zaken
- Instelbare statusworkflows per zaaktype

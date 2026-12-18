# Archief en e-Depot

> **Handleiding voor beheerders:** zie [`docs/admin/archief-edepot.md`](../admin/archief-edepot.md) voor het Nederlandstalige draaiboek voor beheerders.
> **Handleiding voor ontwikkelaars:** zie [`docs/Technical/archief-edepot-architecture.md`](../Technical/archief-edepot-architecture.md).

Geautomatiseerde overdracht van gesloten zaken naar een gemeentelijk of regionaal e-Depot, volgens GiHandover (Generieke Handover Specificatie) en MDTO 1.2 (Metadata Toepassingsprofiel voor Overheidsinformatie).

## Specs

- `openspec/changes/archief-edepot-handover-01-schema-config/specs/archief-edepot-handover/spec.md` (onderdelen 01-08 van de keten)

## Functies

### Beheer van bewaartermijnregels (V1)
- DIV-beheerders onderhouden `BewaarTermijnRegel`-objecten per combinatie van zaaktype en trigger.
- Standaardregels van VNG (omgevingsvergunning 5 jaar, Wmo 10 jaar, subsidie permanent) worden bij de eerste installatie geladen.
- Ingangsdatum: regels gelden voor nieuwe triggers. Bestaande gesloten zaken worden niet met terugwerkende kracht opnieuw getriggerd.

### Dagelijkse daemon voor bewaartriggers (V1)
- `OverdrachtTriggerDaemon` (BackgroundJob) draait dagelijks. Hij toetst elke `BewaarTermijnRegel` aan de zaken die in aanmerking komen, en maakt `OverdrachtTrigger`-objecten aan voor de berekende overdrachtsdatum.
- Idempotent: een paar (zaakId, regelId) levert nooit een dubbele trigger op.

### SIP-bundel samenstellen (V1)
- `MetadataBundlerService` maakt MDTO-XML die wordt gevalideerd tegen XSD 1.2.
- `DocumentExportService` zet Nextcloud-bestanden in een tijdelijke exportmap.
- `SipBundleBuilderService` verpakt MDTO en documenten in een GiHandover-BagIt-bundel met SHA-256-controlesommen.

### Indienen bij het e-Depot (V1)
- `EDepotSubmitterService` verstuurt SIP's via een instelbare `EDepotAdapter` (standaard: op basis van openconnector).
- Opnieuw proberen met exponentiële backoff (standaard 5 pogingen, eerste wachttijd 60 s).
- Maximum aan gelijktijdigheid (standaard 5 SIP's tegelijk).

### Bewijs van overdracht (V1)
- Bij acceptatie legt `ArchiefBewijs` het ontvangstbewijs-id van het e-Depot vast, met de controlesom en het tijdstip van acceptatie.
- Het bewijs is onveranderlijk (eenmalig te schrijven). Bij verificatie wordt de SHA-256 opnieuw berekend tegen de gearchiveerde bundel.

### Terugdraaien en correctieoverdracht (V1)
- `RollbackManagerService` vraagt om terugdraaien als de adapter dat ondersteunt.
- Anders maakt hij een `correctieVan`-SIP die verwijst naar de oorspronkelijke transactie.

### Batchverwerking en monitoring (V1)
- Dashboard met statistiekkaarten (gereed, in behandeling, mislukt, afgerond, totaal overgedragen), een tabel met triggers en een tabel met batchtaken.
- Snelle acties: batch starten, mislukte opnieuw proberen, bewijs bekijken.

### Audit (V1)
- `OverdrachtAuditLog` is een log waaraan alleen kan worden toegevoegd. Het legt elke gebeurtenis vast (regelwijziging, trigger, opbouw, indienen, accepteren, afwijzen, opnieuw proberen, terugdraaien, verifiëren), volgens BIO 8.3.1.

## Objecten

- `BewaarTermijnRegel`
- `OverdrachtTrigger`
- `SipBundel`
- `OverdrachtTransactie`
- `ArchiefBewijs`
- `OverdrachtAuditLog`

Zie [ADR-000](https://github.com/ConductionNL/dossiq/blob/development/openspec/architecture/adr-000-data-model.md) voor de definities van de velden.

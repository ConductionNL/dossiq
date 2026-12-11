# Leges-heffingen (berekening van gemeentelijke leges)

Automatisch berekenen, factureren en terugbetalen van gemeentelijke leges op
zaken, gebaseerd op Gemeentewet art. 229 en de VNG Modelverordening leges.

## Entiteitenmodel

Alle legesgegevens worden opgeslagen als OpenRegister-objecten in het Dossiq-register. De
schema's staan in het modulaire fragment `lib/Settings/register.d/30-leges.json`
(ADR-037: de monoliet `dossiq_register.json` wordt nooit bewerkt).

```
legesTariefTabel  (verordening version per fiscal year)
  └─ legesTarief        (tariff line, coupled to a zaaktype)
       ├─ legesVariant  (sub-tariff selected on case attributes)
       └─ legesKorting   (discount/exemption, condition-driven)
legesBerekening   (concrete calculation per case, with audit trail)
  └─ legesRestitutie (refund decision)
```

Bedragen worden overal opgeslagen in **eurocenten** (gehele getallen).

## Verloop van de berekening

1. **Importeren**: een beheerder importeert een verordening uit een raadsbesluit in decidesk
   (`LegesVerordingImportService`). CSV- en XLSX-bijlagen worden direct geparsed
   (XLSX als gezipte set XML-bestanden, veilig tegen XXE). Er wordt een `legesTariefTabel` met status `concept` en de bijbehorende
   `legesTarief`-regels aangemaakt, met een vergelijking met de huidige tabel.
2. **Goedkeuren**: `LegesVerordeningService::approve()` zet `concept → vastgesteld`
   en sluit de vorige overlappende tabel af (`geldigTotEnMet`).
3. **Berekenen**: bij het aanmaken van een zaak (`LegesCaseCreatedListener`) of op verzoek
   doet `LegesCaseCalculationService::calculateForCase()` het volgende:
   - zoekt de `vastgesteld` tabel die geldig is op de peildatum van de zaak (peildatum
     = `startDate`, nooit een latere verordening),
   - kiest het `legesTarief` dat aan het `caseType` van de zaak is gekoppeld,
   - evalueert de voorwaarden van `legesVariant` (`LegesConditionEvaluator`),
   - berekent het basisbedrag (vast / percentage / staffel / overschrijving door variant),
   - past `legesKorting`-records toe (leeftijd / inkomen / herhaalde aanvraag), en markeert
     `pending_minima_check` als een inkomensafhankelijke vrijstelling gecontroleerd moet worden,
   - splitst de btw en slaat een `legesBerekening` op met een leesbare
     `berekeningsToelichting`.
4. **Factureren**: `LegesShillinqService::createInvoice()` stuurt de factuur naar de debiteuren-API
   van shillinq (alleen als de config `leges_shillinq_enabled` aan staat).
5. **Terugbetalen**: bij intrekking (`LegesCaseWithdrawnListener`) of op verzoek
   past `LegesRestitutieService::createRestitutie()` de fasestaffel toe
   (100 % binnen de termijn / 75 % tijdens behandeling / 0 % na het besluit) en vraagt een
   creditfactuur aan.

## API

| Methode | Pad | Autorisatie |
|--------|------|------|
| POST | `/api/leges/import-verordening` | admin |
| GET  | `/api/admin/leges/verordeningen` | admin |
| PATCH | `/api/admin/leges/verordeningen/{id}` | admin |
| POST | `/api/admin/leges/verordeningen/{id}/approve` | admin |
| GET  | `/api/cases/{caseId}/leges` | gebruiker (per zaak) |
| POST | `/api/cases/{caseId}/leges/calculate` | gebruiker (per zaak) |
| GET  | `/api/cases/{caseId}/leges/audit-trail` | gebruiker (per zaak) |
| POST | `/api/cases/{caseId}/leges/refund` | gebruiker (per zaak) |

Endpoints per zaak zijn `#[NoAdminRequired]` en controleren eerst of de aanroeper toegang heeft tot
de zaak (via `CaseSharingService::canUserAccessCase`) voordat ze iets doen.
Zo zijn ze veilig tegen IDOR (ADR-005). Het BSN wordt nooit letterlijk gelogd en er wordt geen geheim teruggegeven.

## Frontend

- `LegesBerekeningPanel`: tabblad in de zijbalk van de zaakdetails (registry-sleutel, manifest-v2).
- `LegesVerordeningenAdmin`: beheerpagina (manifestfragment `src/manifest.d/30-leges.json`).
- Dialogen: `LegesRefundDialog`, `LegesVerordeningImportDialog`.

## Configuratiesleutels

`leges_*_schema` (automatisch ingesteld bij import via `SettingsService`),
`leges_shillinq_enabled`, `leges_shillinq_source`, `leges_betalingstermijn_dagen`.

## Seeddata

De repair-stap `SeedLegesData` vult een voorbeeld "Legesverordening 2026 Gemeente
Amsterdam" met tarieven voor paspoort, rijbewijs (+ spoedvariant + vrijstelling voor 65-plussers),
omgevingsvergunning (staffel op bouwsom) en APV-evenement.

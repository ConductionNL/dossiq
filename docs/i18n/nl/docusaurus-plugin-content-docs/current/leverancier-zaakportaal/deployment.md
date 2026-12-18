# Dossiq Leverancier Zaakportaal: uitrolhandleiding

Deze handleiding behandelt de keten van het leveranciersportaal (`leverancier-zaakportaal-*`)
die in de Dossiq-app wordt meegeleverd. Het portaal ligt bovenop de bestaande
zaakbeheeromgeving van Dossiq en hergebruikt de OpenRegister-schema's
die in ketenonderdeel 01 zijn vastgelegd.

## Vereisten

- Nextcloud ≥ 30
- `openregister`-app geïnstalleerd en ingeschakeld
- PostgreSQL-backend (de bouwstenen voor een schema per tenant in
  ketenonderdeel 03 zijn specifiek voor Postgres)
- OpenConnector-app voor de eHerkenning-makelaar
- (Optioneel) Shillinq-backend voor facturatie. Alleen nodig voor de
  bovenliggende keten `tenant-zaaksysteem-saas`

## Bootstrap via de repairstap

De 7 leveranciersschema's en 4 leverancierszaaktypen worden meegeleverd als seedobjecten in
`lib/Settings/dossiq_register.json`. Ze worden geladen via de bestaande
repairstap `Dossiq\Repair\InitializeSettings` bij het inschakelen of
upgraden van de app. Een aparte migratie is niet nodig.

```bash
# Re-import register seed (idempotent).
occ maintenance:repair
```

## App-configuratiesleutels

Stel deze in via `occ config:app:set dossiq <key> --value '<value>'`:

| Sleutel                        | Standaard | Beschrijving                                                                                 |
|--------------------------------|---------|----------------------------------------------------------------------------------------------|
| `jwt_signing_secret`           | NC system secret | HMAC HS256-ondertekeningsgeheim voor de sessie-JWT van het leveranciersportaal (`TenantJwtService`) |
| `eherkenning_broker_url`       | _niet ingesteld_ | Basis-URL van de eHerkenning-makelaar in OpenConnector                               |
| `eherkenning_client_id`        | _niet ingesteld_ | OAuth-client-ID voor de eHerkenning-makelaar                                         |
| `eherkenning_client_secret`    | _niet ingesteld_ | OAuth-clientgeheim (gebruik de geheimenkluis van NC, nooit committen)                |
| `kvk_api_url`                  | _niet ingesteld_ | Basis-URL van de KvK-API (gebruikt bij de validatie van leveranciers)                |

Facturen voor tenants hebben geen instelling nodig. Dossiq vraagt shillinq op dezelfde server om elke maand de factuur op te stellen, voor de shillinq-klant waarvan de externe referentie de tenant-id is. De instellingen `shillinq_base_url` en `shillinq_api_key` worden niet meer gelezen.

## Routes

De endpoints van het leveranciersportaal staan in
`docs/openapi/leverancier-zaakportaal.yaml`. De bedrading ziet er zo uit:

- Alle endpoints zijn adminroutes onder `/index.php/apps/dossiq/...`
- `SupplierAuthMiddleware` (ketenonderdeel 04) bewaakt elke leverancierscontroller.
  Die vereist een bearer-JWT die is uitgegeven door
  `SupplierAuthService::issueSessionToken()` en dwingt een limiet af van 100
  verzoeken per minuut per IP
- De generieke manifest-renderer van OpenRegister op `/settings/<schema>`
  verzorgt CRUD op de `supplier*`-schema's voor beheerders (volgens
  ADR-022 apps-consume-or-abstractions)

## Achtergrondtaken

| Taak                                 | Frequentie     | Beschrijving                                                                                 |
|--------------------------------------|----------------|----------------------------------------------------------------------------------------------|
| `ResetMonthlyQuotasJob`              | Dagelijks      | Zet maandelijkse en uurlijkse tenantquota terug nadat hun periode is verstreken (bovenliggende SaaS-keten) |
| `ScanExpiringContractsJob` (gepland) | Elke nacht 03:00 | Markeert leverancierscontracten die binnen 90 dagen verlopen (`ContractRenewalService::scanExpiring`) |
| `ExportBillingToShillinqJob` (gepland)| Dagelijks 02:00 UTC | Exporteert niet-verrekende facturatie-events van tenants naar Shillinq-facturen         |
| `AggregateSupplierKpisJob` (gepland) | Elke nacht 02:00 | Berekent per leverancier een KPI-snapshot per maand                                         |
| `RouteSupplierMessageJob` (gepland)  | Realtime       | Stuurt nieuwe leveranciersberichten door naar de inboxen van behandelaars en verstuurt e-mailnotificaties |

`ResetMonthlyQuotasJob` is geregistreerd in `appinfo/info.xml`; de
overige taken worden als geplande bedrading meegeleverd in ketenonderdeel 16 zodra
hun afhankelijkheden (Shillinq-URL, mailtemplate, URL van de OpenConnector-makelaar)
zijn geconfigureerd.

## Beveiligingschecklist

- Alle endpoints achter `SupplierAuthMiddleware` (bearer-JWT + limiet van 100
  verzoeken per minuut per IP + foutteller per IP-bucket bij 5 of meer mislukte pogingen)
- `SupplierScopeService` maskeert IBAN, e-mailadres en telefoonnummer in auditlogs
- Het schema `supplierMessage` is write-once (`x-insert-only:true`)
- IBAN-wijzigingen lopen via een Dossiq-zaak met vier-ogenprincipe
  (`leverancier-iban-wijziging`). De leveranciersrij wordt nooit direct
  door de leveranciersgebruiker gewijzigd
- `TenantAuditTrailService::emit()` wordt aangeroepen in elk muterend
  servicepad (uitnodiging, rolwijziging, intrekking, bericht versturen, mutatie-
  verzoek, verzoek tot IBAN-wijziging, accreditatie indienen)

## Probleemoplossing

- **"Onbekende leverancier" bij inloggen**: het KvK-nummer uit eHerkenning
  komt niet overeen met een `supplier`-rij. Seed de leverancier of controleer het
  formaat van het KvK-nummer (6-12 cijfers).
- **HTTP 429**: de limiet is bereikt (100 verzoeken per minuut per IP). Wacht even of
  verdeel het verkeer.
- **HTTP 401 op het dashboard**: de bearer-JWT is verlopen (geldigheid 2 uur).
  Roep `POST /auth/refresh` aan of log opnieuw in.
- **Een tenancy beëindigen** is een statuswijziging, geen verwijdering. Een tenant is
  een OpenRegister-organisatie, dus je beëindigt hem in OpenRegister. Die zet hem
  op `retained` (toegang stopt, gegevens blijven bewaard) of `deprovisioning`.
  De gegevens blijven staan. Elke statuswijziging schrijft één auditregel in OpenRegister
  met de actie `procest.tenant.tenant.status_changed`. De resource daarvan luidt
  `tenant:<id> <old>-><new>`, gevolgd door het aantal facturatie-events
  dat nog niet gefactureerd is op het moment dat de tenancy eindigt. Dezelfde regel
  verschijnt in het Nextcloud-log als een `Dossiq AUDIT`-regel. Geen enkele logregel
  meldt dat tenantgegevens zijn verwijderd, want niets verwijdert ze.

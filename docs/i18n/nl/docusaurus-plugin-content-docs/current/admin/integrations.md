---
id: integrations
title: Externe koppelingen (testomgevingen)
sidebar_position: 4
description: Hoe de externe koppelingen van Dossiq (BRP, KvK, DSO, DigiD/eHerkenning, e-Depot) zijn aangesloten op echte TESTomgevingen, achter een configuratieniveau per koppeling. Elk koppelpunt staat standaard op log, zodat er nooit ongemerkt een externe aanroep gebeurt.
---

# Externe koppelingen en testomgevingen

De externe koppelpunten van Dossiq zijn aangesloten op **echte testomgevingen**, achter een uniform
configuratieniveau per koppeling (`external-integrations-test-environments`). De ontwerpregel is
fail-closed: **elk koppelpunt staat standaard op `log`** (slapend, geen externe aanroep). Zo maakt een verse installatie of
een ontwikkelinstantie nooit ongemerkt contact met een externe dienst. Een beheerder zet een koppelpunt bewust
op een live niveau.

## Model van configuratieniveaus

Eén app-configuratiesleutel kiest het adapterniveau per koppeling, plus de inloggegevens voor dat niveau:

| Sleutel | Waarden | Standaard |
|---------|---------|-----------|
| `integration.dso.baseUrl` | `https://service.pre.omgevingswet.overheid.nl` | niet ingesteld |

Stel een niveau in met bijvoorbeeld:

```bash
occ config:app:set dossiq integration.dso.baseUrl --value https://service.pre.omgevingswet.overheid.nl
```

Een onbekende of niet ingestelde modus valt altijd terug op `log`.

## Status per koppeling

### BRP (familierelaties voor de controle op belangenverstrengeling)

Dossiq levert geen BRP-client mee. Integriq beheert de BRP-bron. Dossiq stelt die één vraag: wie zijn de partner, ouders en kinderen van deze behandelaar? De controle op belangenverstrengeling gebruikt het antwoord om te voorkomen dat een behandelaar beslist over een zaak van de eigen familie.

Het opvragen staat standaard uit. Zet het in drie stappen aan:

1. Controleer je BRP-autorisatie (autorisatiebesluit) van RvIG. Die moet voor deze taak het burgerservicenummer van ouders, partner en kinderen dekken.
2. Open de bron `brp-haalcentraal` in Integriq en zet `relationFields` op `true` in de configuratie.
3. Beslis op een testzaak als behandelaar van wie de partner de aanvrager is. Dossiq weigert, met de reden `partner`.

Wat je ziet zolang het uit staat: de controle vergelijkt de behandelaar nog steeds met de aanvrager, en het antwoord bevat `relationCheck: not-available` met de reden. Er wordt niets aan de BRP gevraagd.

Wat je ziet als het aan staat en de BRP niet antwoordt: de beslissing wordt geweigerd met `relatie_onbepaald`. Dossiq ziet geen antwoord niet als "geen relatie".

De sleutels `integration.brp.mode`, `integration.brp.baseUrl` en `integration.brp.apiKey` zijn afgeschaft. Ze instellen verandert niets. Verwijder ze met `occ config:app:delete dossiq integration.brp.mode`, en op dezelfde manier de andere twee.

### KvK (Handelsregister)

Dossiq levert geen KvK-client mee. Integriq beheert de KvK-bron en houdt de registergegevens van een bedrijf actueel. Stel het daar in.

### DSO / Omgevingswet: bèta (koppelpunt klaar voor configuratie)

- **Testomgeving**: pre-productie / oefenomgeving `https://service.pre.omgevingswet.overheid.nl`.
- **Koppelpunt**: `integration.dso.baseUrl`, gelezen op dezelfde manier als elke andere koppeling haar
  instellingen leest, via `IntegrationMode::setting(integration: 'dso', key: 'baseUrl')`.
- **Er is nog geen DSO-client, en de sleutel voor het bearer-token is weg.** `DsoLvAuthService` bewaarde
  `dso_lv_auth_token` en bouwde een `Authorization: Bearer`-header, maar niets in de app vroeg er ooit
  om: geen enkel bestand onder `lib/` dat met DSO werkt gebruikt `IClientService`, dus dossiq doet
  helemaal geen uitgaande DSO-aanroep. DSO is vandaag INKOMEND, en het bereikt dossiq niet rechtstreeks: integriq
  ontvangt het STAM-verzoek en zet het om, en `VergunningaanvraagCreatedListener` maakt de ene
  zaak. De vroegere openbare webhook (`/api/vth/dso/intake`, `dso_webhook_secret`) is weg. De
  tokensleutel komt terug met de client die hem nodig heeft, genoemd naar wat die echt verstuurt.
- **Intakeschakelaar**: de listener leest `dso_vergunningaanvraag_schema`. Als integriq geïnstalleerd is,
  vullen installatie en upgrade deze met het id van het schema `dso_verzoek` van integriq, als hij nog nooit is ingesteld.
  Zet hem leeg om DSO-intake uit te zetten (`occ config:app:set dossiq dso_vergunningaanvraag_schema --value=`).
  Een lege waarde blijft bewaard. Verwijder je de sleutel, dan vult de volgende upgrade hem weer. Zolang hij leeg is,
  waarschuwt het beheeroverzicht met "Dossiq DSO-intake".
- **Toegangsaanvraag**: het DSO-pre-productie-endpoint is **gebonden aan een certificaat**. Het vereist het
  DSO-aansluittraject (serviceaanvraag via het Ontwikkelaarsportaal, met als resultaat een client_id en test-API-sleutel,
  ongeveer 5 werkdagen per stap) plus een PKIoverheid-certificaat met OIN/HRN. **Dit is een formeel
  aansluittraject en valt BUITEN DE SCOPE VAN DEZE SESSIE.** De configuratiesleutels zijn klaar, zodat een beheerder
  ze na toekenning op pre-productie zet, zonder codewijziging.

### DigiD / eHerkenning (Logius)

dossiq heeft geen eigen DigiD- of eHerkenning-adapter. Inloggen via DigiD,
eHerkenning en eIDAS loopt via de identity broker van integriq
(`OCA\Integriq\Auth\Idp`, routes `/apps/integriq/api/idp/{provider}/start` en
`/callback`). Tot een beheerder daar een live broker koppelt, weigert de slapende
adapter van integriq elke inlogpoging en doet hij geen externe aanroep. De vroegere
sleutel `integration.digid.mode` is weg en heeft geen effect.

### e-Depot (Nationaal Archief): bèta (aansluittraject aan klantzijde)

- Het **transport voor het aanleveren** aan het e-Depot is van OpenRegister (`Edepot/Transport/*`) nadat
  `migrate-archival-to-or` de `EDepotSubmissionAdapterInterface` van dossiq afschaft. Deze change
  draagt alleen bij: (i) offline **MDTO-XSD-validatie** van gegenereerde SIP's (komt mee met de
  archiefpipeline van OR, `NationaalArchief/MDTO-XSD`), en (ii) een handmatige oefenroute in een sandbox van **Preservica Starter**
  (`https://starter.preservica.com`, gratis niveau van 5 GB).
- **Toegangsaanvraag**: het **aansluittraject** voor het e-Depot van het NA (impactanalyse en intake) staat alleen open voor
  zorgdragers en overheden en duurt **maanden**. Het is een **traject aan klantzijde dat dossiq ondersteunt maar
  niet kan starten**, en valt BUITEN DE SCOPE VAN DEZE SESSIE. Let op: MDTO vervangt de oude TMLO-naamgeving.

## Register van toegangsaanvragen

| Koppeling | Toekenning | Status (deze sessie) |
|-----------|------------|----------------------|
| DSO pre-productie (client_id + testsleutel + PKIoverheid-certificaat) | aansluittraject | geblokkeerd: formeel aansluittraject, aan klantzijde, buiten scope |
| Logius DigiD preproductie + PKIoverheid-certificaat | aanvraag als leverancier | geblokkeerd: formele aansluiting, buiten scope (simulator meegeleverd) |
| Preservica Starter | direct aanmelden | niet uitgevoerd (hoort bij migrate-archival-to-or) |

## Wat in deze sessie niet kon worden gecontroleerd

- Er zijn geen live externe aanroepen gedaan naar DSO pre-productie, Logius preproductie of een
  echt e-Depot. Daarvoor zijn inloggegevens en certificaten nodig uit formele aansluittrajecten, die
  aan klantzijde liggen en buiten de scope van deze sessie vallen. De adapters, configuratieniveaus en offline of opgenomen contractroutes
  zijn meegeleverd en groen. De BRP- en KvK-bronnen staan in Integriq, en de live controle daarvan hoort bij
  Integriq.

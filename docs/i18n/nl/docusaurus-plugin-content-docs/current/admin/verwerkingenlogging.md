---
id: verwerkingenlogging
title: AVG-verwerkingenlogging (via OpenRegister)
sidebar_position: 3
description: Hoe Dossiq voldoet aan AVG art. 30 en de VNG-standaard Logging Verwerkingen als dunne afnemer van het verwerkingsregister van OpenRegister. Waar de FG werkt, en waar externe audittooling aansluit.
---

# AVG-verwerkingenlogging

Dossiq is verantwoordbare zaakbehandeling. Onder de AVG (art. 5 lid 2, art. 30) moet elke verwerking van
persoonsgegevens aantoonbaar zijn, **ook puur raadplegen (lezen)**. Dossiq voldoet hieraan
als **dunne afnemer** van de platformbrede verwerkingenlogging van OpenRegister (het abstractiebesluit
van 11 juni 2026). Alle opslag, append-only logging, bewaartermijnen, export per betrokkene en API-mechaniek
liggen bij OpenRegister. Dossiq levert alleen de domeinkennis van zaakgericht werken.

## Wat Dossiq bijdraagt

1. **Activiteitencatalogus**: `lib/Settings/verwerkingsactiviteiten.json` beschrijft de
   verwerkingsactiviteiten van Dossiq (behandelen omgevingsvergunning / bezwaarschrift / Woo-verzoek /
   klacht, zaakafhandeling, klantcontact-registratie, zaak-archivering) met doel, rechtsgrond volgens AVG art. 6,
   categorieën betrokkenen, ontvangers en bewaartermijn. De
   repair-stap `SeedVerwerkingsactiviteiten` zet ze in het verwerkingsregister van OpenRegister
   als **concepten** (status `concept`), met upsert op code. De FG beoordeelt en publiceert ze in
   OpenRegister. Lifecycle-besluiten van de FG blijven staan bij upgrades van Dossiq: de seed raakt de status nooit aan.
2. **Opt-in voor leeslogging**: de schema's met persoonsgegevens `case`, `role`, `customerContact`
   (`lib/Settings/dossiq_register.json`) en `contactmoment`
   (`lib/Settings/register.d/40-kcc-werkplek.json`) dragen de annotatie `x-openregister-processing`
   met `logReads: true` en een standaard toewijzing aan een activiteit
   (`zaakafhandeling` / `klantcontact-registratie`). Schema's zonder persoonsgegevens blijven
   bewust buiten het omvangrijke leeslog.
3. **Inzicht voor de FG**: de pagina **Verwerkingsactiviteiten (AVG)** (sectie instellingen) is een afgebakend
   venster op het register van OpenRegister. Je ziet er de beoordelingsstatus van de catalogus, de teller voor niet-geclassificeerde
   verwerkingen (de gemarkeerde terugvalcategorie `niet-geclassificeerde-verwerking` van OR) en het startpunt voor de export
   van een inzageverzoek per betrokkene. OpenRegister weigert aanroepers die geen FG of beheerder zijn (fail-closed).

## Wat Dossiq NIET doet

Dossiq levert **geen** endpoints, opslag, bewaartermijnjobs, exportengines of
stewardweergaven voor het verwerkingslog. `appinfo/routes.php` bevat met opzet geen route voor verwerkingen.

## Externe audittooling (VNG Logging Verwerkingen)

Richt audittooling op de API van **OpenRegister**, afgebakend tot het register van Dossiq:

| Endpoint | Doel |
|----------|---------|
| `GET /apps/openregister/api/avg/verwerkingen?register={dossiq-register-id}` | Gefilterde bevraging van het verwerkingslog (ook: `schema`, `activity`, `actor`, `action`, `from`, `to`) |
| `GET /apps/openregister/api/avg/verwerkingen/betrokkene?subjectIdType=BSN&subjectIdValue=…` | Inzage-extract per betrokkene (art. 15) |
| `GET /apps/openregister/api/avg/verwerkingsactiviteiten` | De activiteitencatalogus (register volgens art. 30) |
| `GET /apps/openregister/api/avg/verantwoording` | Verantwoordingsdocument |

Toegang vereist Nextcloud-beheerrechten of lidmaatschap van de gedelegeerde FG-groep van OpenRegister. Aanroepers die alleen FG zijn,
worden aan de serverkant tot hun tenant beperkt. Vereist OpenRegister >= 0.2.16.

## Bekende beperkingen (eerlijk vastgelegd)

- **Toewijzing per zaaktype**: het dialect `x-openregister-processing` van OR bepaalt de toewijzing
  per schema en per operatie (`read`/`export`/`default`), niet per zaaktype. Alle leesacties op zaken
  worden nu toegewezen aan `zaakafhandeling`. De specifieke activiteiten per zaaktype staan in de catalogus en
  zijn door de FG te beoordelen. Ze worden per zaaktype toewijsbaar zodra het dialect van OR toewijzing op basis van waarden ondersteunt.
- **Identiteit van ZGW-machineclients**: OR haalt de actor in het log uit de Nextcloud-gebruikerssessie.
  De identiteit van een ZGW-bearerclient bereikt de logcontext van OR nog niet. Dit is een gat aan de kant van OR in
  de change `processing-activity-register`, niet iets wat Dossiq zelf opnieuw bouwt.

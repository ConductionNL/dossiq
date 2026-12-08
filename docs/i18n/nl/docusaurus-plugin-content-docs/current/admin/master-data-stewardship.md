---
id: master-data-stewardship
title: Beheer van stamgegevens (MDM via OpenRegister)
sidebar_position: 2
description: Hoe databeheerders de gegevens van Dossiq die snel dubbel voorkomen (zaken, leveranciers, partnerorganisaties) beheren via de MDM-omgeving van OpenRegister. Dossiq heeft zelf geen MDM-scherm.
---

# Beheer van stamgegevens

Dossiq gebruikt de engine voor master data management (MDM) van OpenRegister (ADR-045: OpenRegister is eigenaar van de
MDM-omgeving; ADR-022: apps gebruiken de abstracties van OR). Dossiq **declareert** regels voor datakwaliteit en
het opsporen van dubbelen op zijn schema's. OpenRegister **voert ze uit** en toont de omgeving voor de
databeheerder. Dossiq bevat zelf geen matching, samenvoegen, scoring of beheerweergaven voor dubbelen,
en voegt geen MDM-pagina's of menu-items toe.

## Geannoteerde schema's

De regels staan in de schemadefinities in `lib/Settings/dossiq_register.json` en gaan mee met
de normale registerimport (reparatiestap). Vereist OpenRegister >= 0.2.16.

| Schema | Kwaliteitsregels | Opsporen van dubbelen |
|--------|------------------|-----------------------|
| `case` (zaak) | verplicht `title`, `caseType`, `identifier`; actualiteit op `startDate` (halfwaardetijd 365 d) | blocking op `caseType`; exact `identifier` (0.4), exact `vergunningaanvraagRef` (0.3, bescherming tegen dubbele DSO-intake), genormaliseerd + levenshtein `title` |
| `supplier` | verplicht `legalName`, `kvkNumber`; formaat van `kvkNumber` `^[0-9]{8}$` | exact `kvkNumber` (0.4), exact `iban` (0.3), genormaliseerd + levenshtein `legalName` |
| `partnerOrganization` | verplicht `name`, `oin`; e-mailformaat voor `contactEmail` | exact `oin` (0.5), genormaliseerd + levenshtein `name` |

Alle regelsets voor dubbelen gebruiken de standaard kandidaatdrempel `0.7` en de kwaliteitsdrempels
`good >= 0.8` / `fair >= 0.5` (daarna door de databeheerder aan te passen in OpenRegister). Bij elke opslag
zet OpenRegister `qualityScore` (0–1) en `qualityStatus` (`good`/`fair`/`poor`) op het
object. Op beide velden kun je in lijstweergaven filteren met facetten.

## Werkwijze voor de databeheerder

1. Open **OpenRegister** en ga naar de governanceweergaven (Data Quality, Duplicate
   Candidates, Master entities). Zie de documentatie van OpenRegister zelf voor de precieze navigatie.
2. Beperk de weergave tot het register **dossiq**.
3. Beoordeel paren van mogelijke dubbelen (bijvoorbeeld twee zaken met dezelfde `vergunningaanvraagRef`, twee
   leveranciers met hetzelfde `kvkNumber`). Dossiq blokkeert nooit en voegt nooit automatisch samen. Kandidaten worden
   getoond zodat een mens ze beoordeelt.
4. Voeg waar nodig samen in OpenRegister. Samenvoegen in OR is terug te draaien en houdt de UUID stabiel: de
   weergaven van dossiq tonen het overgebleven object zonder aanpassing aan de kant van dossiq, omdat dossiq alle
   objecten via de API van OR leest.
5. Kwaliteitsscores worden opnieuw berekend bij de volgende opslag van elk object. Een databeheerder kan de
   herberekening starten vanuit de weergaven van OR. Dossiq levert geen backfill-taak mee.

## Bewust niet gebruikt: survivorship

Dossiq declareert **geen** `x-openregister-survivorship`. Survivorship bepaalt een golden record uit
*bronrecords* met verschillende vertrouwensniveaus die aan een master entity gekoppeld zijn. Elke geannoteerde entiteit van dossiq
heeft vandaag maar één bron (het register van dossiq is het enige bronsysteem), dus een
survivorship-declaratie zou de materialiser van OR niets laten doen.

**Moment om dit opnieuw te bekijken:** zodra live BRP/KvK-koppelingen (zie de change `external-integrations-test-environments`)
gegevens over de initiatiefnemer gaan leveren naast handmatige invoer, ontstaat een master voor de initiatiefnemer met
bronrecords. Dan wordt survivorship gedeclareerd.

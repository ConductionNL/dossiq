# Vergunningen in het inwonersportaal

Een inwoner ziet in het portaal de parkeervergunningen die hij heeft, op de themapagina parkeren. Hij kan ook een nieuw kenteken op een vergunning aanvragen. Dossiq bewaart de vergunningen. Portaliq toont ze.

## Wat een inwoner ziet

Elke vergunning toont de titel, of ze geldig is, het kenteken, het adres en de eerste dag waarop ze geldig is. De pagina telt ze: "2 vergunningen". Een ingetrokken vergunning wordt niet getoond.

Dossiq geeft het portaal de collectie `mijnVergunningen` op het schema `permit`. Die is beperkt tot het portaalsubject van de inwoner, dus een inwoner leest alleen zijn eigen vergunningen. Portaliq bepaalt "Geldig" aan de hand van de twee datums.

## Het kenteken wijzigen

"Kenteken wijzigen" vraagt om het nieuwe kenteken. Het portaal wijzigt de vergunning niet. Dossiq opent een zaak van het type "Kenteken wijzigen parkeervergunning" met de vergunning en het nieuwe kenteken. Een behandelaar controleert de aanvraag en besluit. Tot die tijd houdt de vergunning het oude kenteken, omdat de parkeerhandhaving dat leest.

Het portaal stuurt de aanvraag naar `POST /apps/dossiq/api/portal/vergunning/kenteken`. Dossiq controleert de ondertekende portaalverklaring en of de vergunning van die inwoner is. Een vergunning die niet van hem is, krijgt hetzelfde antwoord als een vergunning die niet bestaat.

## Inrichten

Een zaaktype geeft een vergunning af als het `issuesPermit` opgeeft:

| Sleutel | Wat het doet |
| --- | --- |
| `kind` | Het soort vergunning, bijvoorbeeld `parkeren-bewoner` |
| `theme` | Het portaalthema waaronder de vergunning verschijnt, bijvoorbeeld `parkeren` |
| `titleTemplate` | De titel van de vergunning, met zaakeigenschappen tussen dubbele accolades |
| `detailsFromCase` | Welke zaakeigenschap `kenteken` en `adres` vult |
| `changeCaseType` | Het zaaktype dat een kentekenwijziging opent |

Dossiq levert hiervoor twee zaaktypen: "Parkeervergunning bewoners" en "Kenteken wijzigen parkeervergunning".

Welk besluit een vergunning afgeeft, is nog een open vraag voor de product owner (Q-dossiq-L2-4). Tot dat is besloten, maakt niemand automatisch vergunningen aan.

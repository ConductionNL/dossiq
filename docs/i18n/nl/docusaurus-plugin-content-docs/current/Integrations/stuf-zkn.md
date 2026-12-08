---
title: StUF-ZKN
sidebar_position: 7
---

# StUF-ZKN

Sommige gemeentelijke systemen wisselen zaken nog uit via StUF-ZKN, de oudere SOAP-standaard voor zaakgegevens (Standaard Uitwisseling Formaat, Zaken). Dossiq blijft met ze werken terwijl je overstapt op de [ZGW API's](zgw-apis.md).

## Wat het je oplevert

### Zaken naar een ander zaaksysteem sturen

Dossiq kan zaakgegevens via een gemeentelijke makelaar naar een ander zaaksysteem sturen. Elk eindpunt heeft zijn eigen instellingen en zijn eigen gezondheidsstatus.

Integriq bouwt en verstuurt de StUF-berichten zelf. Dossiq vraagt Integriq om te versturen, en bewaart hoe zijn velden op het andere systeem aansluiten. Mislukt een bericht definitief, dan laat Dossiq het de beheerders weten.

### Vragen van oudere systemen beantwoorden

Een ouder backofficesysteem kan om een zaak vragen op zaaknummer, of om een persoon op BSN. Integriq ontvangt de vraag en controleert de afzender. Dossiq antwoordt vanuit zijn zaken. Elke zaak draagt de zaaktypecode waarop het eindpunt hem afbeeldt.

Een gekoppeld systeem kan ook een zaak of document schrijven. Die schrijfactie komt ook via Integriq binnen. Dossiq voert hem uit als zijn serviceaccount op de achtergrond.

Dossiq antwoordt alleen voor een bron in Integriq die een van zijn StUF-eindpunten noemt. Een vraag van een andere bron blijft onbeantwoord.

## Wat het nodig heeft

**In Integriq:** een StUF-bron voor elke makelaar of elk systeem. Integriq bewaart de inloggegevens van de makelaar, versleuteld. Het regelt ook het beveiligde transport, de herhaalpogingen en de stroomonderbreker.

**In Dossiq:** de StUF-eindpunten. Open de beheerinstellingen, tabblad **Geavanceerd**, onderdeel **StUF-ZKN-eindpunten**. Elk eindpunt noemt zijn bron in Integriq en de koppelingen van zaaktypen. Het onderdeel toont de gezondheid van elk eindpunt.

De beheerder van het platform beheert de eindpunten, inloggegevens en certificaten.

## Als het ontbreekt

- **Geen eindpunt voor een bron.** Vragen van die bron blijven onbeantwoord.
- **Geen Integriq.** Er gaat geen StUF-bericht in of uit. Dossiq biedt zelf geen StUF-route.
- **De zaakopslag is niet te lezen.** Dossiq laat de vraag onbeantwoord. Het antwoordt nooit met een leeg resultaat dat eruitziet als "geen zaken".

## Lees verder

- [ZGW API's](zgw-apis.md)
- [Integriq en de pagina Koppelingen](integriq.md)

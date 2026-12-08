---
title: DSO-verzoeken
sidebar_position: 9
---

# DSO-verzoeken

Een vergunningaanvraag uit het Omgevingsloket wordt een zaak in Dossiq, zonder overtypen. Het Omgevingsloket is het landelijke loket van het Digitaal Stelsel Omgevingswet (DSO). Je begint aan het verzoek op de dag dat het binnenkomt.

## Wat het je oplevert

### Een verzoek wordt een zaak

Integriq ontvangt het verzoek uit het DSO en zet het om. Het noemt de zaaktypen die passen. Dossiq opent daarna de zaak:

- op het eerste van die zaaktypen dat in je omgeving bestaat,
- in de eerste status van dat zaaktype,
- met de referentie van het verzoek op de zaak.

Dossiq zoekt de aanvrager op in de Basisregistratie Personen (BRP). Mislukt dat, dan opent de zaak toch. Ze krijgt de markering "Wacht op handmatig koppelen van de initiatiefnemer", zodat een behandelaar de juiste persoon koppelt.

### De termijn wordt bewaakt

Een dagelijkse taak controleert de uiterste datum van elke DSO-zaak. Je krijgt zes weken en twee weken voor de uiterste datum een melding. Op de uiterste datum krijgt de zaak de markering "Te laat". De status kan dan pas verder als de zaak is geëscaleerd.

### Statuswijzigingen worden gemeld

Elke statuswijziging van een DSO-zaak geeft een gebeurtenis. Die bevat de referentie van het verzoek, de oude en de nieuwe status, het tijdstip en de gebruiker. Bij een verleende of geweigerde vergunning bevat ze ook de link naar het besluit. Een app die met het DSO is gekoppeld, kan die status terugmelden bij het verzoek van de aanvrager.

### Doorzenden

Een verzoek kan bij een ander bevoegd gezag horen. Een behandelaar kan de zaak naar dat bevoegd gezag doorzenden, en Dossiq meldt het doorzenden als gebeurtenis.

### Zaaktypen voor het werk

De app installeert zes zaaktypen voor vergunningverlening, toezicht en handhaving (VTH). Daarmee heeft een DSO-verzoek een zaaktype om op te landen.

## Wat het nodig heeft

**In Integriq:** de DSO-bron en het schema `dso_verzoek`. Integriq ontvangt de verzoeken en zet ze om.

**In Dossiq:** meestal niets met de hand. Het pakket `dso-intake` installeert zichzelf met Dossiq. Het zet de instelling `dso_vergunningaanvraag_schema` op het schema `dso_verzoek` van Integriq. Een eigen waarde van een beheerder blijft staan, ook een lege.

## Als het ontbreekt

- **Geen Integriq, of geen schema `dso_verzoek`.** Het pakket `dso-intake` wordt geweigerd en noemt Integriq. Dossiq probeert het opnieuw bij de volgende upgrade.
- **De instelling is leeg.** Geen enkel DSO-verzoek wordt een zaak. Het beheeroverzicht van Nextcloud waarschuwt onder "Dossiq DSO intake".
- **Een beheerder heeft de instelling leeggemaakt.** Die keuze zet de DSO-intake uit. Een upgrade zet hem niet weer aan.

## Lees verder

- [BRP en KvK](brp-and-kvk.md)
- [Integriq en de pagina Koppelingen](integriq.md)
- [Inrichting van het VTH-proces](../Features/vth-workflow-configuration.md)

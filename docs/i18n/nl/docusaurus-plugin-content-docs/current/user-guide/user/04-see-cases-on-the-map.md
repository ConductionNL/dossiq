---
sidebar_position: 4
title: Je zaken op de kaart zien
description: Zet de lijst Zaken in de weergave Kaart om zaken met een locatie als punten en vlakken op een basiskaart te tonen.
---

# Je zaken op de kaart zien

Zaken met een locatie kun je op een kaart tonen. De weergave **Kaart** maakt van de lijst Zaken een interactieve kaart. Handig voor vergunningen, inspecties en alles wat aan een adres of perceel vastzit.

## Doel

Aan het eind heb je de lijst Zaken in de weergave **Kaart** gezet, zaken als **punten** en als **vlakken** op een OpenStreetMap-basiskaart gezien, en een zaak geopend via de markering.

## Wat je nodig hebt

- [Een zaak van begin tot eind behandelen](./03-handle-a-case.md) doorlopen.
- Minstens één zaak met **geometrie**. Een zaak bewaart haar locatie als GeoJSON in een veld `geometry`. De demozaken hebben al een geometrie: de meeste zijn een enkel **punt** (Point), en een paar percelen van een **bouwvergunning** zijn getekend als **polygoon** (Polygon, een vlak).

## Stappen

1. Open **Zaken** en klik op **Kaart** in de weergavekiezer (rechtsboven).

2. De kaart laadt een OpenStreetMap-basiskaart en zoomt in op de zaken met een locatie. Elke zaak met een locatie verschijnt als markering. Zaken met een polygoon als geometrie verschijnen als gekleurd **vlak** in plaats van als enkel punt.

   ![Zaken als punten en vlakken op de kaart](/screenshots/tutorials/user/04-see-cases-on-the-map-02.png)

3. **Klik op een markering of vlak** om een pop-up met de titel van de zaak te zien. Ga van daaruit naar de detailpagina van de zaak, net als wanneer je op een regel in de lijst klikt.

4. Verschuif de kaart en zoom in of uit. De filterzijbalk en de mappenzijbalk werken nog steeds. Filter je op zaaktype of status, dan zie je ook minder zaken op de kaart.

## Zo krijgt een zaak een locatie

Een zaak staat op de kaart zodra haar veld `geometry` een geldige GeoJSON-geometrie bevat:

- **Punt** (Point): `{"type":"Point","coordinates":[lng, lat]}` verschijnt als markering.
- **Polygoon** (Polygon): `{"type":"Polygon","coordinates":[[[lng, lat], …]]}` verschijnt als gekleurd vlak (bijvoorbeeld het perceel van een bouwvergunning).

Coördinaten staan als `[longitude, latitude]` (lengtegraad, breedtegraad, de volgorde van GeoJSON). Een zaak zonder `geometry` staat gewoon niet op de kaart.

## Controle

- De kaart toont een basiskaart met je zaken met een locatie als markeringen, en zaken met een polygoon als gekleurde vlakken.
- Een klik op een markering opent de bijbehorende zaak.
- Zaken zonder geometrie staan niet op de kaart, maar wel in de weergaven Lijst, Tabel en Kaarten.

## Verder

- [Een besluit vastleggen](./05-record-decision.md) op een zaak.
- [Termijnen volgen](./06-track-deadlines.md) over al je werk.

---
sidebar_position: 3
title: Een zaak van begin tot eind behandelen
description: Open een zaak, lees de detailpagina en zet de zaak op het werkbord door het proces tot ze is afgerond.
---

# Een zaak van begin tot eind behandelen

Dit is de kern van Dossiq: een zaak vinden, openen, behandelen en door de statussen leiden. Alles wat een behandelaar dagelijks doet, begint hier.

## Doel

Aan het eind heb je de lijst **Zaken** geopend, gefilterd op zaaktype, een detailpagina van een zaak geopend en de widgets gelezen, en een zaak op het **Werkbord** van de ene naar de volgende status gezet.

## Wat je nodig hebt

- [Dossiq voor het eerst openen](./01-first-launch.md) doorlopen.
- Minstens één zaak. De demo levert voorbeeldzaken mee voor vier zaaktypen: **Omgevingsvergunning**, **Subsidieaanvraag**, **Klacht van een inwoner** en **Woo-verzoek**, elk met een eigen statusverloop (Ontvangen, In behandeling, en zo verder tot Afgerond).

## Stappen

1. Klik in de navigatie links op **Zaken**. De lijst opent in de weergave **Lijst**. Wissel met de schakelaar rechtsboven tussen **Lijst**, **Tabel**, **Kaarten** en **Kaart**. Gebruik het zoekveld en de filterzijbalk om de lijst te beperken op status, zaaktype of prioriteit.

   ![Zakenlijst](/screenshots/tutorials/user/03-handle-a-case-01.png)

2. Links van de lijst staat de **mappenbalk met zaaktypen**. Klik op een map, bijvoorbeeld **Omgevingsvergunning**, om alleen zaken van dat type te zien. Klik op **Alle zaken** om het filter te wissen.

   ![Filteren op zaaktype](/screenshots/tutorials/user/03-handle-a-case-02.png)

3. Klik op een zaak om de **detailpagina** te openen. De pagina is een raster van widgets: **Kerngegevens** (titel, zaaknummer, zaaktype, behandelaar, termijn), **Proces** (status, procedure, workflow), tegels met kerncijfers (open taken, documenten, besluiten, deelzaken) en een paneel **Gerelateerd**. Daaronder staan de verzamelingen van de zaak, zoals **Taken**, **Documenten** en **Besluiten**, elk in een eigen vak.

   ![Detailpagina van een zaak](/screenshots/tutorials/user/03-handle-a-case-03.png)

4. Open het tabblad **Geschiedenis** in de zijbalk. Je ziet de volledige audittrail van elk lezen, aanmaken en wijzigen van deze zaak, het nieuwste bovenaan.

   ![Geschiedenis en audittrail](/screenshots/tutorials/user/03-handle-a-case-04.png)

5. Wil je de zaak verder zetten? Ga naar **Werkvoorraad → Werkbord**. Elke kolom is een status die nog geen eindstatus is (bijvoorbeeld *Ontvangen*, *In behandeling*, *Beoordeling*, *Besluit*). Omdat statusnamen over zaaktypen heen gedeeld worden, toont het bord één kolom per statusnaam, niet één per zaaktype.

   ![Werkbord](/screenshots/tutorials/user/03-handle-a-case-05.png)

6. **Sleep een zaakkaart** van de huidige kolom naar de volgende statuskolom. De verplaatsing wordt meteen opgeslagen (de server controleert of je dat mag). Hoort de nieuwe status niet bij het proces van die zaak, dan gaat de kaart terug en zegt een korte melding waarom.

## Controle

- De zaak toont de nieuwe status in de lijst **Zaken** en in de widget **Proces** op de detailpagina.
- Het tabblad **Geschiedenis** legt de statuswijziging vast met jouw gebruiker en een tijdstip.
- De grafiek **Zaken per status** op het dashboard toont de nieuwe verdeling.

## Verder

- [Je zaken op de kaart zien](./04-see-cases-on-the-map.md): zaken met een locatie als punten en vlakken op de kaart.
- [Een besluit vastleggen](./05-record-decision.md) op een zaak.
- [Termijnen volgen](./06-track-deadlines.md) over al je werk.

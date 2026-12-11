---
sidebar_position: 7
title: Een bezwaar behandelen
description: Open een bezwaar, stuur het naar de adviescommissie, leg het advies van de BAC vast en neem de beslissing op bezwaar.
---

# Een bezwaar behandelen

Dossiq ondersteunt het Nederlandse proces van bezwaar en beroep als volwaardige stroom. Een bezwaar is een reactie tegen een eerder besluit. Het gaat naar een *bezwaaradviescommissie* (BAC), die een *advies* uitbrengt. Daarna legt het bestuursorgaan een *beslissing op bezwaar* vast. Elke stap heeft een eigen lijst in de navigatie.

## Doel

Aan het eind heb je een bezwaar geopend vanuit de lijst Bezwaren, het tot de stap BAC-advies gebracht, en de bijbehorende *beslissing op bezwaar* in haar lijst zien verschijnen.

## Wat je nodig hebt

- [Een zaak door het proces leiden](./04-advance-case.md) doorlopen.
- Een bezwaar in het register (je kunt er een registreren vanuit de lijst Bezwaren met **Item toevoegen**, of er is er een ingediend tegen een bestaand besluit).
- Een *bezwaaradviescommissie* ingericht onder **Bezwaaradviescommissies** (zie [Bezwaar en beroep](../../Features/bezwaar-beroep-workflow.md)).

## Stappen

1. Klik in de navigatie van Dossiq op **Bezwaren**. De lijst opent met dezelfde schakelaar tussen Kaarten en Tabel als de gewone zakenlijst. Klik op een bezwaar om het te openen.

   ![Lijst Bezwaren](/screenshots/tutorials/user/07-handle-objection-01.png)

2. Klik op de detailpagina van het bezwaar op **Naar BAC sturen** (of zet de status via het statuslabel in de kop op *Naar BAC*). Er komt een regel bij in **BAC-adviezen**, met dit bezwaar als bovenliggend object.

   ![Doorsturen naar de BAC](/screenshots/tutorials/user/07-handle-objection-02.png)

3. Klik in de navigatie op **BAC-adviezen**. De nieuwe aanvraag staat er als *Open*. Klik erop om het advies van de commissie vast te leggen: *Uitkomst*, *Motivering*, *Datum hoorzitting*. Sla op.

   ![Formulier voor het BAC-advies](/screenshots/tutorials/user/07-handle-objection-03.png)

4. Klik terug op het bezwaar op **Beslissing op bezwaar vastleggen**. Er opent een dialoog, met de uitkomst van het BAC-advies al ingevuld. Pas die aan als het bestuursorgaan van het advies afwijkt, voeg een motivering toe en sla op.

   ![Dialoog Beslissing op bezwaar](/screenshots/tutorials/user/07-handle-objection-04.png)

5. De kop van het bezwaar toont de nieuwe uitkomst. **Beslissingen op bezwaar** in de navigatie toont de nieuwe regel. Het besluit is definitief, tenzij er *beroep* volgt (zie de lijst Beroepen).

   ![Lijst Beslissingen op bezwaar](/screenshots/tutorials/user/07-handle-objection-05.png)

## Controle

Je hebt het bezwaar goed behandeld als er een regel in **BAC-adviezen** staat die naar het bezwaar verwijst, er een regel in **Beslissingen op bezwaar** staat met de vastgelegde uitkomst, en de kop van het bezwaar de afsluitende status toont (bijvoorbeeld *Afgewezen*, *Toegewezen* of *Gegrond*).

## Veelvoorkomende problemen

| Wat je ziet | Oplossing |
|---|---|
| **Naar BAC sturen** ontbreekt | De huidige status van het bezwaar staat het niet toe. Zet het bezwaar in een status met *Naar BAC* als toegestane volgende stap. |
| De velden van het BAC-advies zijn leeg | Het schema Advies is niet gekoppeld aan het bezwaarregister. Zie [Dossiq-instellingen beheren](../admin/03-admin-settings.md). |
| De beslissing op bezwaar opent, maar neemt het BAC-advies niet over | Het BAC-advies is niet opgeslagen als *Afgerond*. Open het opnieuw en rond het af voordat je de beslissing vastlegt. |

## Meer informatie

- [Bezwaar en beroep](../../Features/bezwaar-beroep-workflow.md): het hele proces van bezwaar en beroep.
- [Besluitvorming](../../Features/besluitvorming-workflow.md): het onderliggende patroon van advies naar besluit.

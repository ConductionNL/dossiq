---
sidebar_position: 4
title: Een zaak door het proces leiden
description: Zet een zaak in de volgende status, rond verplichte taken af en zie de termijn opnieuw berekend worden.
---

# Een zaak door het proces leiden

Zaken in Dossiq volgen een instelbaar proces: elk zaaktype bepaalt de toegestane statussen en de overgangen daartussen. Deze handleiding neemt één zaak mee van intake tot afsluiting.

## Doel

Aan het eind heb je een zaak geopend, minstens één keer naar een volgende status gezet en gecontroleerd dat het tabblad Geschiedenis die overgang vastlegt.

## Wat je nodig hebt

- [Een zaak openen en lezen](./03-view-case.md) doorlopen.
- Een zaaktype met minstens twee toegestane statussen (zie [Zaaktypen en processen inrichten](../admin/01-configure-case-types.md)).
- Een zaak die aan jou is toegewezen (of die je verder mag zetten).

## Stappen

1. Open de detailweergave van de zaak. De kop toont het huidige statuslabel. Bij een nieuwe zaak is dat meestal *Open* of *In behandeling*.

   ![Kop van de zaak, huidige status](/screenshots/tutorials/user/04-advance-case-01.png)

2. Klik op het statuslabel (of op de knop **Status wijzigen** in de kop). Er opent een venster met de toegestane volgende statussen voor dit zaaktype. Alleen geldige overgangen staan erin.

   ![Venster voor de statusovergang](/screenshots/tutorials/user/04-advance-case-02.png)

3. Kies de nieuwe status, vul als je wilt een toelichting in bij *Reden* en klik op **Bevestigen**. Het venster sluit en het statuslabel in de kop verandert direct.

   ![Statuswijziging bevestigen](/screenshots/tutorials/user/04-advance-case-03.png)

4. Open het tabblad **Taken** in de zijbalk. Automatische acties bij de nieuwe status kunnen nieuwe taken hebben aangemaakt (bijvoorbeeld "Beoordeling door manager" of "Bevestiging versturen"). Verplichte taken moeten af zijn voordat de volgende overgang wordt aangeboden.

   ![Taken uit de overgang](/screenshots/tutorials/user/04-advance-case-04.png)

5. Open het tabblad **Geschiedenis**. De overgang staat erin met wie, wanneer, van welke status, naar welke status en de reden. Deze tijdlijn is de audittrail.

   ![Tijdlijn in Geschiedenis](/screenshots/tutorials/user/04-advance-case-05.png)

## Controle

De overgang is gelukt als het statuslabel in de kop de nieuwe status toont, de aftelling (als het zaaktype de termijn per status opnieuw berekent) de nieuwe uiterste datum laat zien, en het tabblad Geschiedenis de overgang als laatste regel toont.

## Veelvoorkomende problemen

| Wat je ziet | Oplossing |
|---|---|
| Het statuslabel is grijs of niet aan te klikken | Je hebt geen rol die deze zaak verder mag zetten. Vraag een beheerder om je als behandelaar toe te voegen. |
| Het venster zegt "Geen overgangen beschikbaar" | De zaak staat in een eindstatus, of het zaaktype heeft geen uitgaande overgangen. Zie [Zaaktypen en processen inrichten](../admin/01-configure-case-types.md). |
| Verplichte taken houden de volgende overgang tegen | Rond de openstaande taken in de zijbalk af, of laat een collega de taken afronden die aan hem of haar zijn toegewezen. |
| De termijn wordt niet opnieuw berekend | Het zaaktype heeft geen termijn per status. Dat is inrichting, geen fout. |

## Meer informatie

- [Zaakbeheer](../../Features/case-management.md): model en levenscyclus.
- [Zaaktypen en processen inrichten](../admin/01-configure-case-types.md): de toegestane overgangen vastleggen.
- [Automatische acties](../admin/02-automatic-actions.md): regels die taken aanmaken.
